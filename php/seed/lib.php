<?php
// The seed's shared helpers: markers that find a seed's data again, removing and listing it,
// NTUST term codes, and placeholder files.

namespace tdseed;

defined('MOODLE_INTERNAL') || die();

/** The markers that find a seed's data again (see php/seed.php). */
final class marker {
    const CATEGORY = 'tdseed';
    const EMAIL_DOMAIN = 'seed.tigerduck.test';
    const EVENT_UUID = 'tdseed';
    /** The author of every file the seed makes. */
    const AUTHOR = 'TigerDuck seed';
    /** config_plugins plugin name for the seed's state (ids the check reads). */
    const CONFIG = 'tdseed';

    public static function email(string $username): string {
        return $username . '@' . self::EMAIL_DOMAIN;
    }
}

/** Removes everything an earlier seed made. Custom roles and profile fields stay for reuse. */
final class cleanup {
    /** @return string what was removed, or '' when there was no seed */
    public static function remove(): string {
        global $DB, $CFG;
        $done = [];

        // Delete for good: no recycle bin backups of seed courses and activities (in this run only).
        $CFG->forced_plugin_settings['tool_recyclebin'] = ['categorybinenable' => 0, 'coursebinenable' => 0];

        $root = $DB->get_record('course_categories', ['idnumber' => marker::CATEGORY]);
        if ($root) {
            $categoryids = $DB->get_fieldset_select(
                'course_categories',
                'id',
                'id = :id OR ' . $DB->sql_like('path', ':path'),
                ['id' => $root->id, 'path' => $root->path . '/%']
            );
            [$in, $params] = $DB->get_in_or_equal($categoryids);
            $courses = $DB->get_records_select('course', "category $in", $params, 'id');
            // Extension events are user events (courseid 0), which deleting the course leaves behind.
            $DB->delete_records_select('event', "modulename = 'assign' AND courseid = 0
                AND instance IN (SELECT a.id FROM {assign} a JOIN {course} c ON c.id = a.course WHERE c.category $in)",
                $params);
            foreach ($courses as $course) {
                delete_course($course, false);
            }
            \core_course_category::get($root->id, MUST_EXIST, true)->delete_full(false);
            $done[] = count($courses) . ' courses';
        }

        $users = $DB->get_records_select(
            'user',
            'deleted = 0 AND ' . $DB->sql_like('email', ':email', false),
            ['email' => '%@' . marker::EMAIL_DOMAIN]
        );
        if ($users) {
            // Moodle keeps notifications to deleted users; the seed's go with them.
            [$in, $params] = $DB->get_in_or_equal(array_keys($users));
            $DB->delete_records_select('notifications', "useridto $in OR useridfrom $in", array_merge($params, $params));
        }
        foreach ($users as $user) {
            delete_user($user);
        }
        if ($users) {
            $done[] = count($users) . ' users';
        }
        // Main's interests (tags), unless something else uses them.
        foreach (users::INTERESTS as $name) {
            $tag = \core_tag_tag::get_by_name(\core_tag_collection::get_default(), $name);
            if ($tag && !$tag->isstandard && !$DB->record_exists('tag_instance', ['tagid' => $tag->id])) {
                \core_tag_tag::delete_tags([$tag->id]);
            }
        }

        files::clear_drafts(); // Any an interrupted seed left.

        $events = $DB->count_records('event', ['uuid' => marker::EVENT_UUID]);
        if ($events) {
            $DB->delete_records('event', ['uuid' => marker::EVENT_UUID]);
            $done[] = $events . ' events';
        }

        if (get_config(marker::CONFIG, 'state') !== false) {
            unset_all_config_for_plugin(marker::CONFIG);
        }

        if ($done) {
            purge_all_caches();
        }
        return implode(', ', $done);
    }
}

/** Prints the seeded users and courses. */
final class listing {
    public static function print(): void {
        global $DB, $CFG;

        $users = $DB->get_records_select(
            'user',
            'deleted = 0 AND ' . $DB->sql_like('email', ':email', false) . ' AND '
                . $DB->sql_like('username', ':vol', false, true, true),
            ['email' => '%@' . marker::EMAIL_DOMAIN, 'vol' => 'vol%'],
            'username'
        );
        if (!$users) {
            echo "No seed data. Run ./moodle seed.\n";
            return;
        }

        echo "\nSeed users (password in secrets/seed-password; all are non-admins):\n";
        foreach ($users as $user) {
            printf("  %-12s %s\n", $user->username, fullname($user));
        }
        $volume = $DB->count_records_select('user', 'deleted = 0 AND ' . $DB->sql_like('email', ':email', false)
            . ' AND ' . $DB->sql_like('username', ':vol', false), ['email' => '%@' . marker::EMAIL_DOMAIN, 'vol' => 'vol%']);
        if ($volume) {
            echo "  (and $volume volume users vol0001...)\n";
        }

        $root = $DB->get_record('course_categories', ['idnumber' => marker::CATEGORY]);
        if (!$root) {
            return;
        }
        $courses = $DB->get_records_sql(
            "SELECT c.id, c.idnumber, c.fullname, c.visible, cc.name AS category, cc.idnumber AS catidnumber
               FROM {course} c
               JOIN {course_categories} cc ON cc.id = c.category
              WHERE cc.id = :id OR " . $DB->sql_like('cc.path', ':path') . "
           ORDER BY cc.sortorder, c.id",
            ['id' => $root->id, 'path' => $root->path . '/%']
        );
        echo "\nSeed courses (idnumber, full name, category):\n";
        $volume = 0;
        foreach ($courses as $course) {
            if ($course->catidnumber === 'tdseed-volume') {
                $volume++;
                continue;
            }
            printf(
                "  %-16s %s  [%s]%s\n",
                $course->idnumber === '' ? '(empty)' : $course->idnumber,
                \core_text::substr($course->fullname, 0, 60),
                $course->category,
                $course->visible ? '' : ' (hidden)'
            );
        }
        if ($volume) {
            echo "  (and $volume courses in the Volume category)\n";
        }
        echo "\nSite: {$CFG->wwwroot}\n";
    }
}

/**
 * NTUST term codes: three-digit ROC year plus 1 (fall), 2 (spring) or H (summer), e.g. 1151.
 * Within an academic year the order is 1, 2, H.
 */
final class term {
    const TZ = 'Asia/Taipei';

    /** The term for a moment, in Taipei time: Feb-Jun spring, Jul-Aug summer, Sep-Jan fall. */
    public static function at(int $time): string {
        $date = new \DateTime('@' . $time);
        $date->setTimezone(new \DateTimeZone(self::TZ));
        $year = (int) $date->format('Y');
        $month = (int) $date->format('n');
        if ($month >= 2 && $month <= 6) {
            return sprintf('%03d2', $year - 1912);
        }
        if ($month === 7 || $month === 8) {
            return sprintf('%03dH', $year - 1912);
        }
        if ($month >= 9) {
            return sprintf('%03d1', $year - 1911);
        }
        return sprintf('%03d1', $year - 1912);
    }

    public static function normalize(string $code): ?string {
        $code = strtoupper(trim($code));
        return preg_match('/^[0-9]{3}[12H]$/', $code) ? $code : null;
    }

    /** "1151" -> "115.1". */
    public static function label(string $code): string {
        return substr($code, 0, 3) . '.' . substr($code, 3);
    }

    public static function prev(string $code): string {
        $year = (int) substr($code, 0, 3);
        switch ($code[3]) {
            case '1':
                return sprintf('%03dH', $year - 1);
            case '2':
                return sprintf('%03d1', $year);
            default:
                return sprintf('%03d2', $year);
        }
    }

    public static function next(string $code): string {
        $year = (int) substr($code, 0, 3);
        switch ($code[3]) {
            case '1':
                return sprintf('%03d2', $year);
            case '2':
                return sprintf('%03dH', $year);
            default:
                return sprintf('%03d1', $year + 1);
        }
    }

    /** Term start, midnight in Taipei: fall Sep 1, spring Feb 15, summer Jul 1. */
    public static function start(string $code): int {
        $year = (int) substr($code, 0, 3);
        switch ($code[3]) {
            case '1':
                $date = sprintf('%d-09-01', $year + 1911);
                break;
            case '2':
                $date = sprintf('%d-02-15', $year + 1912);
                break;
            default:
                $date = sprintf('%d-07-01', $year + 1912);
        }
        return (new \DateTime($date, new \DateTimeZone(self::TZ)))->getTimestamp();
    }

    /** First Monday of classes: the first Monday at least a week after the term starts. */
    public static function first_monday(string $code): int {
        $date = new \DateTime('@' . (self::start($code) + WEEKSECS));
        $date->setTimezone(new \DateTimeZone(self::TZ));
        $date->modify('monday this week');
        if ($date->getTimestamp() < self::start($code) + WEEKSECS) {
            $date->modify('+1 week');
        }
        return $date->getTimestamp();
    }
}

/** Small placeholder files, made on the fly. */
final class files {
    /**
     * Puts files in a new draft area of the current user and returns its item id, for the
     * "files" fields of activity forms. Keys are paths like "/a.pdf" or "/week1/a.pdf";
     * values are contents, or null for placeholder bytes that suit the name.
     */
    public static function draft(array $files): int {
        global $USER;
        $itemid = file_get_unused_draft_itemid();
        $context = \context_user::instance($USER->id);
        $sortorder = count($files);
        foreach ($files as $path => $content) {
            self::put($context->id, 'user', 'draft', $itemid, $path, $content, ['sortorder' => $sortorder--]);
        }
        return $itemid;
    }

    /** Removes every draft area holding a seed file (the activities keep their own copies). */
    public static function clear_drafts(): void {
        global $DB;
        $rs = $DB->get_recordset_sql("SELECT DISTINCT contextid, itemid FROM {files}
            WHERE component = 'user' AND filearea = 'draft' AND author = ?", [marker::AUTHOR]);
        $areas = [];
        foreach ($rs as $area) {
            $areas[] = $area;
        }
        $rs->close();
        foreach ($areas as $area) {
            get_file_storage()->delete_area_files($area->contextid, 'user', 'draft', $area->itemid);
        }
    }

    /** Creates one file in a file area. */
    public static function put(int $contextid, string $component, string $filearea, int $itemid,
            string $path, ?string $content = null, array $extra = []): \stored_file {
        $filename = basename($path);
        $filepath = rtrim(dirname('/' . ltrim($path, '/')), '/') . '/';
        $record = [
            'contextid' => $contextid,
            'component' => $component,
            'filearea' => $filearea,
            'itemid' => $itemid,
            'filepath' => $filepath,
            'filename' => $filename,
            'author' => marker::AUTHOR,
        ] + $extra;
        return get_file_storage()->create_file_from_string($record, $content ?? self::bytes($filename));
    }

    /** Placeholder bytes for a file name: real PDF, PNG, SVG, ZIP and text; a few bytes otherwise. */
    public static function bytes(string $filename): string {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        switch ($ext) {
            case 'pdf':
                return self::pdf($filename);
            case 'png':
                return self::png(200, 120, $filename);
            case 'svg':
                return '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="60"><rect width="120" height="60"'
                    . ' fill="#f80"/><text x="10" y="36" font-size="20">TigerDuck</text></svg>';
            case 'zip':
            case 'docx':
            case 'pptx':
            case 'xlsx':
                return self::zip(['readme.txt' => "TigerDuck seed placeholder for $filename\n"]);
            case 'html':
                return "<!doctype html><title>Seed</title><h1>TigerDuck seed</h1><p>$filename</p>";
            case 'csv':
                return "id,name,score\n1,王小明,85\n2,李小華,92\n";
            case 'md':
                return "# TigerDuck seed\n\n- $filename\n";
            case 'txt':
            case '':
                return "TigerDuck seed placeholder: $filename\n";
            default:
                return "TigerDuck seed placeholder bytes ($ext)\n";
        }
    }

    /** A one-page PDF readers open. */
    public static function pdf(string $title): string {
        $text = preg_replace('/[^A-Za-z0-9 ._-]/', '?', $title);
        $stream = "BT /F1 14 Tf 20 50 Td (TigerDuck seed: $text) Tj ET";
        $objects = [
            '<</Type/Catalog/Pages 2 0 R>>',
            '<</Type/Pages/Kids[3 0 R]/Count 1>>',
            '<</Type/Page/Parent 2 0 R/MediaBox[0 0 400 100]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>',
            '<</Length ' . strlen($stream) . ">>stream\n$stream\nendstream",
            '<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n$object\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        return $pdf . "trailer\n<</Size " . (count($objects) + 1) . "/Root 1 0 R>>\nstartxref\n$xref\n%%EOF\n";
    }

    /** A PNG with a colored background and a label. */
    public static function png(int $width, int $height, string $label = 'TD', array $rgb = [255, 136, 0]): string {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, ...$rgb));
        imagestring($image, 5, 8, (int) ($height / 2) - 8, substr($label, 0, 24), imagecolorallocate($image, 0, 0, 0));
        ob_start();
        imagepng($image);
        return ob_get_clean();
    }

    /** A ZIP archive with the given entries. */
    public static function zip(array $entries): string {
        $path = make_request_directory() . '/seed.zip';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        return file_get_contents($path);
    }
}
