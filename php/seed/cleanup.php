<?php
// Removing a seed. cleanup::remove() deletes only what the seed's saved state records
// (seeder::$created) and still carries the seed's markers: categories whose idnumber starts
// with "tdseed", courses in those categories, users whose email ends in "@seed.tigerduck.test".
// A seed category that holds anything else afterwards is kept, with a warning. Site settings
// the seed changed go back to their earlier values while they still have the seed's value.
// With no record (no seed, an interrupted one, or one from before the record existed) it falls
// back to the markers alone, and lists what it removes first. Custom roles and profile fields
// stay for reuse.

namespace tdseed;

defined('MOODLE_INTERNAL') || die();

final class cleanup {
    /** @return string what was removed, or '' when there was no seed */
    public static function remove(): string {
        global $DB, $CFG;
        // Delete for good: no recycle bin backups of seed courses and activities (in this run only).
        $CFG->forced_plugin_settings['tool_recyclebin'] = ['categorybinenable' => 0, 'coursebinenable' => 0];

        $state = seeder::state();
        if ($state !== null && isset($state['created'])) {
            [$categories, $courses, $users] = self::recorded($state['created']);
            $configs = $state['created']['config'] ?? [];
        } else {
            [$categories, $courses, $users] = self::by_markers();
            $configs = [];
            self::announce($courses, $users);
        }
        $done = [];

        if ($courses) {
            [$in, $params] = $DB->get_in_or_equal(array_keys($courses));
            // Extension events are user events (courseid 0), which deleting the course leaves behind.
            $DB->delete_records_select('event', "modulename = 'assign' AND courseid = 0
                AND instance IN (SELECT id FROM {assign} WHERE course $in)", $params);
            foreach ($courses as $course) {
                delete_course($course, false);
            }
            $done[] = count($courses) . ' courses';
        }
        self::delete_categories($categories);

        if ($users) {
            // Moodle keeps notifications to deleted users; the seed users' go with them.
            [$in, $params] = $DB->get_in_or_equal(array_keys($users));
            $DB->delete_records_select('notifications', "useridto $in", $params);
            foreach ($users as $user) {
                delete_user($user);
            }
            $done[] = count($users) . ' users';
        }

        foreach ($configs as $config) {
            $done[] = self::restore_config($config);
        }

        // Main's interests (tags), unless something else uses them.
        foreach (users::INTERESTS as $name) {
            $tag = \core_tag_tag::get_by_name(\core_tag_collection::get_default(), $name);
            if ($tag && !$tag->isstandard && !$DB->record_exists('tag_instance', ['tagid' => $tag->id])) {
                \core_tag_tag::delete_tags([$tag->id]);
            }
        }
        files::clear_drafts(); // Draft files with the seed's author, e.g. from an interrupted seed.
        $events = $DB->count_records('event', ['uuid' => marker::EVENT_UUID]);
        if ($events) {
            $DB->delete_records('event', ['uuid' => marker::EVENT_UUID]);
            $done[] = $events . ' events';
        }
        if ($state !== null) {
            unset_all_config_for_plugin(marker::CONFIG);
        }
        $done = array_filter($done);
        if ($done) {
            purge_all_caches();
        }
        return implode(', ', $done);
    }

    /** The ids of the users remove() would remove (the seed's preflight allows only these to exist). */
    public static function user_ids(): array {
        $state = seeder::state();
        [, , $users] = $state !== null && isset($state['created']) ? self::recorded($state['created']) : self::by_markers();
        return array_map('intval', array_keys($users));
    }

    /** The recorded categories, courses and users that still carry the markers, by id. */
    private static function recorded(array $created): array {
        global $DB;
        $categories = $courses = $users = [];
        if ($created['category']) {
            [$in, $params] = $DB->get_in_or_equal($created['category']);
            $categories = $DB->get_records_select('course_categories',
                "id $in AND " . $DB->sql_like('idnumber', '?'), array_merge($params, [marker::CATEGORY . '%']));
        }
        if ($created['course'] && $categories) {
            [$in, $params] = $DB->get_in_or_equal($created['course']);
            [$incat, $catparams] = $DB->get_in_or_equal(array_keys($categories));
            $courses = $DB->get_records_select('course', "id $in AND category $incat",
                array_merge($params, $catparams), 'id');
        }
        if ($created['user']) {
            [$in, $params] = $DB->get_in_or_equal($created['user']);
            $users = $DB->get_records_select('user', "id $in AND deleted = 0 AND " . $DB->sql_like('email', '?', false),
                array_merge($params, ['%@' . marker::EMAIL_DOMAIN]));
        }
        return [$categories, $courses, $users];
    }

    /** Without a record: the category tree "tdseed" with its courses, and users by email. */
    private static function by_markers(): array {
        global $DB;
        $categories = $courses = [];
        $root = $DB->get_record('course_categories', ['idnumber' => marker::CATEGORY]);
        if ($root) {
            $categories = $DB->get_records_select('course_categories', 'id = ? OR ' . $DB->sql_like('path', '?'),
                [$root->id, $root->path . '/%']);
            [$in, $params] = $DB->get_in_or_equal(array_keys($categories));
            $courses = $DB->get_records_select('course', "category $in", $params, 'id');
        }
        $users = $DB->get_records_select('user', 'deleted = 0 AND ' . $DB->sql_like('email', '?', false),
            ['%@' . marker::EMAIL_DOMAIN]);
        return [$categories, $courses, $users];
    }

    private static function announce(array $courses, array $users): void {
        if (!$courses && !$users) {
            return;
        }
        $list = fn(array $names) => implode(' ', array_slice($names, 0, 12)) . (count($names) > 12 ? ' ...' : '');
        echo "No record of what an earlier seed made (none, an interrupted one, or one from before the record);\n"
            . "removing what carries the seed's markers:\n"
            . '  ' . count($courses) . " courses under the category with idnumber tdseed: "
            . $list(array_map(fn($c) => $c->idnumber === '' ? "\"{$c->shortname}\"" : $c->idnumber, $courses)) . "\n"
            . '  ' . count($users) . ' users with an @' . marker::EMAIL_DOMAIN . ' email: '
            . $list(array_column($users, 'username')) . "\n";
    }

    /** Deletes the seed's categories that are empty now, deepest first; keeps and names the others. */
    private static function delete_categories(array $categories): void {
        global $DB;
        usort($categories, fn($a, $b) => $b->depth <=> $a->depth);
        foreach ($categories as $category) {
            $courses = $DB->count_records('course', ['category' => $category->id]);
            $children = $DB->count_records('course_categories', ['parent' => $category->id]);
            if ($courses || $children) {
                echo "Kept the category \"{$category->name}\" ({$category->idnumber}): it isn't empty ($courses courses, "
                    . "$children subcategories) after removing what the seed made.\n";
                continue;
            }
            \core_course_category::get($category->id, MUST_EXIST, true)->delete_full(false);
        }
    }

    /** Puts back a site setting the seed changed, if it still has the seed's value. */
    private static function restore_config(array $config): string {
        ['plugin' => $plugin, 'name' => $name, 'value' => $value, 'previous' => $previous] = $config;
        $now = get_config($plugin, $name);
        if ((string) $now !== (string) $value) {
            echo "Left $plugin/$name as it is: it changed after the seed set it.\n";
            return '';
        }
        if ($previous === null) {
            unset_config($name, $plugin);
        } else {
            set_config($name, $previous, $plugin);
        }
        return "$plugin/$name back to " . ($previous === null ? 'unset' : "'$previous'");
    }
}
