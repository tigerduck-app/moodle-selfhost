<?php
// Removing a seed, and the checks a new seed makes before it removes anything.
//
// cleanup::plan() works out what a removal would delete; cleanup::remove() deletes it. With the
// seed's record (seeder::$created) that is only recorded ids that still carry the seed's
// markers: categories whose idnumber starts with "tdseed", courses in those categories, users
// whose email ends in "@seed.tigerduck.test". A seed category that holds anything else
// afterwards is kept, with a warning. Site settings the seed changed go back to their earlier
// values while they still have the seed's value. By markers (--by-markers, needed when there's
// no record) it is the category tree "tdseed", the courses in it with the seed's shortnames and
// the users with the seed's email domain; without the flag, plan() only lists that and the
// caller stops. Custom roles and profile fields always stay for reuse.

namespace tdseed;

defined('MOODLE_INTERNAL') || die();

final class cleanup {
    /**
     * What a removal would delete, read only.
     *
     * @return array 'mode' ('record' or 'markers'), 'categories', 'courses', 'users' (records by
     *      id), 'configs' (settings to put back), 'legacylock' (an old seed's unrecorded email
     *      lock), 'state' (whether a record exists at all)
     */
    public static function plan(bool $bymarkers): array {
        $state = seeder::state();
        $recorded = $state !== null && isset($state['created']);
        $mode = $recorded && !$bymarkers ? 'record' : 'markers';
        [$categories, $courses, $users] = $mode === 'record' ? self::recorded($state['created']) : self::by_markers($state);
        // A seed user someone made a site admin (or the guest) stays, whatever its auth method.
        $users = array_filter($users, fn($user) => !is_siteadmin($user) && !isguestuser($user));
        return [
            'mode' => $mode,
            'categories' => $categories,
            'courses' => $courses,
            'users' => $users,
            'configs' => $recorded ? ($state['created']['config'] ?? []) : [],
            'legacylock' => !$recorded && !empty($state['facts']['locked']),
            'state' => $state !== null,
        ];
    }

    /** Whether a plan by markers found something it may only remove with --by-markers. */
    public static function needs_flag(array $plan, bool $bymarkers): bool {
        return $plan['mode'] === 'markers' && !$bymarkers && ($plan['categories'] || $plan['courses'] || $plan['users']);
    }

    /** Lists what the markers match (before a --by-markers removal, or instead of one). */
    public static function announce(array $plan, bool $removing): void {
        $list = fn(array $names) => implode(' ', array_slice($names, 0, 12)) . (count($names) > 12 ? ' ...' : '');
        echo ($removing ? 'Removing by the seed\'s markers (--by-markers):'
                : 'No record of what an earlier seed made. What carries the seed\'s markers:') . "\n"
            . '  ' . count($plan['courses']) . ' courses with the seed\'s shortnames under the category with idnumber tdseed: '
            . $list(array_map(fn($c) => $c->idnumber === '' ? "\"{$c->shortname}\"" : $c->idnumber, $plan['courses']))
            . "\n  " . count($plan['categories']) . ' categories in the tree tdseed (only empty ones are deleted): '
            . $list(array_map(fn($c) => $c->idnumber === '' ? "\"{$c->name}\"" : $c->idnumber, $plan['categories']))
            . "\n  " . count($plan['users']) . ' users with an @' . marker::EMAIL_DOMAIN . ' email (not site admins): '
            . $list(array_column($plan['users'], 'username')) . "\n";
    }

    /** Deletes what $plan lists. @return string what was removed, or '' when there was nothing */
    public static function remove(array $plan): string {
        global $DB, $CFG;
        // Delete for good: no recycle bin backups of seed courses and activities (in this run only).
        $CFG->forced_plugin_settings['tool_recyclebin'] = ['categorybinenable' => 0, 'coursebinenable' => 0];
        $done = [];

        if ($plan['courses']) {
            [$in, $params] = $DB->get_in_or_equal(array_keys($plan['courses']));
            // Extension events are user events (courseid 0), which deleting the course leaves behind.
            $DB->delete_records_select('event', "modulename = 'assign' AND courseid = 0
                AND instance IN (SELECT id FROM {assign} WHERE course $in)", $params);
            foreach ($plan['courses'] as $course) {
                delete_course($course, false);
            }
            $done[] = count($plan['courses']) . ' courses';
        }
        self::delete_categories($plan['categories']);

        $deleted = $kept = [];
        foreach ($plan['users'] as $user) {
            if (delete_user($user)) {
                $deleted[] = (int) $user->id;
            } else {
                $kept[] = $user->username;
            }
        }
        if ($deleted) {
            // Moodle keeps notifications to deleted users; the seed users' go with them.
            [$in, $params] = $DB->get_in_or_equal($deleted);
            $DB->delete_records_select('notifications', "useridto $in", $params);
            $done[] = count($deleted) . ' users';
        }
        if ($kept) {
            echo 'Kept users Moodle refused to delete (a site admin or the guest): ' . implode(', ', $kept) . "\n";
        }

        foreach ($plan['configs'] as $config) {
            $done[] = self::restore_config($config);
        }
        if ($plan['legacylock'] && $plan['mode'] === 'markers') {
            // An old seed locked it without recording the earlier value: Moodle's default is 0.
            $done[] = self::restore_config(['plugin' => 'message', 'name' => prefs::LOCKED, 'value' => '1',
                'previous' => '0']);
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
        if ($plan['state']) {
            unset_all_config_for_plugin(marker::CONFIG);
        }
        $done = array_filter($done);
        if ($done) {
            purge_all_caches();
        }
        return implode(', ', $done);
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

    /**
     * By markers alone: the category tree "tdseed"; the courses in it whose shortname the seed
     * uses (for the recorded term and each term category's term, volume included), so a course
     * someone added there stays; users with the seed's email domain.
     */
    private static function by_markers(?array $state): array {
        global $DB;
        $categories = $courses = [];
        $root = $DB->get_record('course_categories', ['idnumber' => marker::CATEGORY]);
        if ($root) {
            $categories = $DB->get_records_select('course_categories', 'id = ? OR ' . $DB->sql_like('path', '?'),
                [$root->id, $root->path . '/%']);
            $terms = !empty($state['term']) ? [$state['term']] : [];
            foreach ($categories as $category) {
                if (preg_match('/^' . marker::CATEGORY . '-([0-9]{3}[12h])$/i', $category->idnumber, $m)) {
                    $terms[] = strtoupper($m[1]);
                }
            }
            $shortnames = [];
            foreach (array_unique($terms) as $term) {
                foreach (courses::identities($term, true) as [$shortname]) {
                    $shortnames[$shortname] = true;
                }
            }
            [$in, $params] = $DB->get_in_or_equal(array_keys($categories));
            $courses = array_filter($DB->get_records_select('course', "category $in", $params, 'id'),
                fn($course) => isset($shortnames[$course->shortname]));
        }
        $users = $DB->get_records_select('user', 'deleted = 0 AND ' . $DB->sql_like('email', '?', false),
            ['%@' . marker::EMAIL_DOMAIN]);
        return [$categories, $courses, $users];
    }

    /**
     * Deletes the seed's categories that are empty now, deepest first; keeps and names the others.
     * Empty means what delete_full() would take with it: no courses, subcategories, cohorts,
     * content bank items, question categories, role assignments or category events.
     */
    private static function delete_categories(array $categories): void {
        global $DB;
        usort($categories, fn($a, $b) => $b->depth <=> $a->depth);
        foreach ($categories as $category) {
            $context = \context_coursecat::instance($category->id, IGNORE_MISSING);
            $counts = [
                'courses' => $DB->count_records('course', ['category' => $category->id]),
                'subcategories' => $DB->count_records('course_categories', ['parent' => $category->id]),
                'events' => $DB->count_records('event', ['categoryid' => $category->id]),
            ];
            if ($context) {
                foreach (['cohort' => 'cohorts', 'contentbank_content' => 'content bank items',
                        'question_categories' => 'question categories', 'role_assignments' => 'role assignments'] as $table => $what) {
                    $counts[$what] = $DB->count_records($table, ['contextid' => $context->id]);
                }
            }
            $held = array_filter($counts);
            if ($held) {
                echo "Kept the category \"{$category->name}\" ({$category->idnumber}): it isn't empty ("
                    . implode(', ', array_map(fn($what, $n) => "$n $what", array_keys($held), $held))
                    . ") after removing what the seed made.\n";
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
            echo "Left $plugin/$name as it is: it doesn't have the seed's value.\n";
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

/** What a new seed checks before it removes anything: every name it will take must be free. */
final class preflight {
    /** @return string why the seed can't go ahead, or '' */
    public static function check(array $plan, string $me, string $term, bool $volume): string {
        global $DB, $CFG;
        $names = users::usernames($me, $volume);
        $twice = array_unique(array_diff_assoc($names, array_unique($names)));
        if ($twice) {
            return "--me=$me makes the username " . implode(', ', $twice) . ', which the seed already gives another '
                . 'user (docs/seed.md); pick another ID.';
        }
        $hint = ' If an interrupted seed left it, ./moodle seed --remove --by-markers removes everything with the '
            . 'seed\'s markers (it lists them first).';
        [$in, $params] = $DB->get_in_or_equal($names);
        $taken = $DB->get_records_select('user', "deleted = 0 AND mnethostid = ? AND username $in",
            array_merge([$CFG->mnet_localhost_id], $params), 'username', 'id, username');
        foreach ($taken as $user) {
            if (!isset($plan['users'][$user->id])) {
                return "A user named {$user->username} exists and isn't one the seed removes, so the seed won't "
                    . "replace it; pick another --me.$hint";
            }
        }
        foreach (courses::identities($term, $volume) as [$shortname, $idnumber]) {
            $select = 'shortname = ?' . ($idnumber !== '' ? ' OR idnumber = ?' : '');
            $params = $idnumber !== '' ? [$shortname, $idnumber] : [$shortname];
            foreach ($DB->get_records_select('course', $select, $params, '', 'id, shortname, idnumber') as $course) {
                if (!isset($plan['courses'][$course->id])) {
                    return "A course with the seed's shortname $shortname or idnumber '$idnumber' exists (id {$course->id}) "
                        . "and isn't one the seed removes; move it out of the way or delete it.$hint";
                }
            }
        }
        return '';
    }
}
