<?php
// ./moodle seed --check expectations: forums, course contents, grades, members and
// notification preferences. Used by check.php.

namespace tdseed;

defined('MOODLE_INTERNAL') || die();

trait check_course {
    private function forums(): void {
        $courseids = [$this->course('DS'), $this->course('PRIV'), $this->course('COLIST'), $this->course('ML')];
        $forums = $this->data('mod_forum_get_forums_by_courses', ['courseids' => $courseids], 'forums_by_courses');
        if ($forums === null) {
            return;
        }
        $byid = array_column($forums, null, 'id');
        $forum = fn(string $key) => $byid[$this->state['forums'][$key]] ?? [];
        $ds = $forum('DS-news');
        $this->expect(($ds['numdiscussions'] ?? -1) === 21,
            'forums_by_courses: DS news numdiscussions 21 (22 made; the timed one is not counted yet)',
            'numdiscussions ' . ($ds['numdiscussions'] ?? '?') . ', unreadpostscount ' . ($ds['unreadpostscount'] ?? '?'));
        $this->expect(($ds['unreadpostscount'] ?? -1) === 10,
            'forums_by_courses: DS news unreadpostscount 10 (11 marked read; the timed post is not counted)');
        $this->expect(($forum('PRIV-news')['numdiscussions'] ?? -1) === 0, 'forums_by_courses: PRIV news has 0 discussions');
        $priv = $this->data('mod_forum_get_forum_discussions', ['forumid' => $forum('PRIV-news')['id'] ?? 0, 'page' => 0,
            'perpage' => 20], 'PRIV discussions')['discussions'] ?? null;
        $this->expect($priv === [], 'forum_discussions: PRIV news answers an empty list');
        $this->expect(($forum('COLIST-news')['numdiscussions'] ?? -1) === 20, 'forums_by_courses: COLIST news has 20');
        $mlnews = array_values(array_filter($forums, fn($f) => $f['course'] == $this->course('ML') && $f['type'] === 'news'));
        usort($mlnews, fn($a, $b) => $a['id'] <=> $b['id']);
        $this->expect(count($mlnews) === 2 && $mlnews[0]['numdiscussions'] === 40 && $mlnews[1]['numdiscussions'] === 1,
            'forums_by_courses: ML has two news forums, the lower id with 40 discussions',
            implode(' / ', array_map(fn($f) => "id {$f['id']}: {$f['numdiscussions']}", $mlnews)));
        $this->expect(($forum('DS-empty')['numdiscussions'] ?? -1) === 0, 'forums_by_courses: DS empty forum has 0');

        $pages = [];
        foreach ([0, 1] as $page) {
            $pages[$page] = $this->data('mod_forum_get_forum_discussions', ['forumid' => $ds['id'] ?? 0, 'sortorder' => -1,
                'page' => $page, 'perpage' => 20], "discussions page $page")['discussions'] ?? [];
        }
        $this->expect(count($pages[0]) === 20 && count($pages[1]) === 1, 'forum_discussions: DS news pages of 20 then 1',
            count($pages[0]) . ' + ' . count($pages[1]));
        $all = array_column(array_merge($pages[0], $pages[1]), null, 'discussion');
        $timed = $this->state['discussions']['DS-news-10'];
        $group = $this->state['discussions']['DS-news-11'];
        $this->expect(!isset($all[$timed]), 'forum_discussions: the timed post (shows in 3 days) is not listed for main');
        $this->expect(($all[$group]['groupid'] ?? 0) === $this->state['groups']['ds-a'],
            'forum_discussions: the Group A post is listed to main (not in the group) with its groupid: DS has no group mode',
            'groupid ' . ($all[$group]['groupid'] ?? '(not listed)'));
        $this->expect(!empty($pages[0][0]['pinned']) && !empty($pages[0][1]['pinned']) && empty($pages[0][2]['pinned']),
            'forum_discussions: the 2 pinned discussions come first');
        $colist = $this->data('mod_forum_get_forum_discussions', ['forumid' => $forum('COLIST-news')['id'] ?? 0,
            'sortorder' => -1, 'page' => 1, 'perpage' => 20], 'COLIST discussions page 1')['discussions'] ?? null;
        $this->expect($colist === [], 'forum_discussions: COLIST news page 1 is empty (exactly 20)');

        $posts = $this->data('mod_forum_get_discussion_posts', ['discussionid' => $this->state['discussions']['DS-general'],
            'sortby' => 'created', 'sortdirection' => 'ASC'], 'discussion_posts')['posts'] ?? [];
        $parent = array_column($posts, 'parentid', 'id');
        $depth = function ($id) use ($parent) {
            for ($d = 0; !empty($parent[$id]) && array_key_exists($parent[$id], $parent); $d++) {
                $id = $parent[$id];
            }
            return $d;
        };
        $max = $posts ? max(array_map($depth, array_keys($parent))) : 0;
        $roots = count(array_filter($posts, fn($p) => empty($p['hasparent'])));
        $this->expect(count($posts) === 13 && $max === 6 && $roots === 2,
            'discussion_posts: 13 posts, replies 6 deep, 2 roots (one with parent 0)',
            count($posts) . " posts, depth $max, $roots roots");
        $deleted = array_values(array_filter($posts, fn($p) => !empty($p['isdeleted'])));
        $this->expect(count($deleted) === 1, 'discussion_posts: one post isdeleted = true, its replies kept');
        $subject = $deleted[0]['subject'] ?? '';
        $message = self::plain($deleted[0]['message'] ?? '');
        $this->expect($subject === 'This forum post has been removed'
            && $message === 'The content of this forum post has been removed and can no longer be accessed.',
            'discussion_posts: the deleted post carries Moodle\'s note (en) as subject and message', "\"$subject\"");
    }

    private function contents(): void {
        $sections = $this->data('core_course_get_contents', ['courseid' => $this->course('DS')], 'course_contents');
        if ($sections === null) {
            return;
        }
        $modules = [];
        $bysection = [];
        foreach ($sections as $section) {
            $bysection[$section['section']] = $section;
            foreach ($section['modules'] ?? [] as $module) {
                $modules[$module['id']] = $module + ['sectionnum' => $section['section']];
            }
        }
        $cm = fn(string $key) => $modules[$this->state['cms'][$key]] ?? null;
        $unsupported = array_column(array_filter($modules, fn($m) => $m['sectionnum'] == 4), 'modname');
        $this->expect(!array_diff(['label', 'page', 'book', 'quiz', 'choice', 'glossary'], $unsupported),
            'course_contents: label, page, book, quiz, choice and glossary are in the raw answer (section 4)',
            implode(', ', $unsupported));
        $restricted = $cm('restricted');
        $availability = self::plain($restricted['availabilityinfo'] ?? '');
        $this->expect($restricted && ($restricted['uservisible'] ?? null) === false && empty($restricted['contents'])
            && str_starts_with($availability, 'Available from'),
            'course_contents: the date-restricted file comes back with uservisible = false, no contents and "Available from"',
            "availabilityinfo \"$availability\"");
        $this->expect(!$cm('hidden-file'), 'course_contents: the file hidden from students is left out');
        $this->expect(!isset($bysection[5]) && !$cm('hidden-section-file'),
            'course_contents: the hidden section and its file are left out (hidden sections: completely invisible)');
        $urls = ['url-js' => ['javascript:', null], 'url-mailto' => ['mailto:', null],
            'url-ftp' => ['ftp:', 'ftp://example.com/file'], 'url-http' => ['http:', 'http://example.com']];
        foreach ($urls as $key => [$scheme, $want]) {
            $url = $cm($key);
            $got = $url['contents'][0]['fileurl'] ?? null;
            $this->expect($url !== null && $got === $want, "course_contents: the $scheme URL module is listed with "
                . ($want === null ? 'no contents' : "fileurl $want"), $url ? 'fileurl ' . var_export($got, true) : 'absent');
        }
        $this->expect(($cm('no-file')['contents'] ?? null) === [], 'course_contents: the resource whose file was removed has no contents');
        $two = $cm('two-files')['contents'] ?? [];
        $this->expect(count($two) === 2 && $two[0]['filename'] === 'main-file.pdf',
            'course_contents: the two-file resource lists main-file.pdf first');
        $folder = $cm('folder-30')['contents'] ?? [];
        $notes = array_map(fn($f) => $f['filepath'] . $f['filename'],
            array_filter($folder, fn($f) => $f['filename'] === 'notes.pdf'));
        $this->expect(count($folder) === 30 && count($notes) === 2, 'course_contents: folder of 30 files, notes.pdf in two subfolders',
            implode(' ', $notes));
        $this->expect(($cm('folder-empty')['contents'] ?? null) === [], 'course_contents: the empty folder has no contents');
        $this->expect(($bysection[1]['name'] ?? '') === 'Week &amp; Review', 'course_contents: section 1 name comes back as stored',
            $bysection[1]['name'] ?? '');

        $byfield = $this->data('core_course_get_courses_by_field', ['field' => 'id', 'value' => $this->course('DS')],
            'courses_by_field')['courses'][0] ?? [];
        $this->expect(($byfield['format'] ?? '') === 'weeks' && ($byfield['startdate'] ?? 0) === term::start($this->state['term']),
            'courses_by_field: DS format weeks, startdate = term start', userdate($byfield['startdate'] ?? 0, '%Y-%m-%d', term::TZ));
    }

    private function items(string $course): ?array {
        $result = $this->call('gradereport_user_get_grade_items', ['courseid' => $this->course($course),
            'userid' => $this->main->id]);
        if (!$result['ok']) {
            return ['error' => $result['errorcode']];
        }
        return array_column($result['data']['usergrades'][0]['gradeitems'] ?? [], null, 'id');
    }

    private function grades(): void {
        $items = $this->items('DS');
        if (isset($items['error'])) {
            $this->expect(false, 'grade_items: DS', $items['error']);
            return;
        }
        $item = fn(string $key) => $items[$this->state['items']["DS-$key"]] ?? [];
        $show = fn(array $i) => ($i['gradeformatted'] ?? '(absent)') . ', graderaw ' . var_export($i['graderaw'] ?? null, true)
            . ', gradeishidden ' . var_export($i['gradeishidden'] ?? null, true);
        $this->expect(($item('quiz0')['gradeformatted'] ?? '') === '0.00' && ($item('quiz0')['graderaw'] ?? null) === 0.0,
            'grade_items: Quiz 0 graded zero shows 0.00 (graderaw 0)', $show($item('quiz0')));
        $this->expect(($item('midterm')['gradeformatted'] ?? '') === '85.50', 'grade_items: Midterm 85.50', $show($item('midterm')));
        $penalty = $item('penalty')['gradeformatted'] ?? '';
        $this->expect(self::plain($penalty) === '-3.50' && str_contains($penalty, '<i '),
            'grade_items: Penalty -3.50, with a Fail icon (<i>) in gradeformatted (below the pass grade 0)',
            $show($item('penalty')));
        $this->expect(!$item('hidden'), 'grade_items: Hidden item is left out of the student\'s report');
        $this->expect(($item('hiddenuntil')['gradeishidden'] ?? false) === true,
            'grade_items: Hidden until (+7 d) gradeishidden = true', $show($item('hiddenuntil')));
        $this->expect(in_array($item('ungraded')['gradeformatted'] ?? 'x', ['-', '']) && !isset($item('ungraded')['graderaw']),
            'grade_items: Ungraded shows - with no graderaw', $show($item('ungraded')));
        $this->expect(($item('scale')['gradeformatted'] ?? '') === '優', 'grade_items: the scale item shows 優', $show($item('scale')));
        $total = array_values(array_filter($items, fn($i) => $i['itemtype'] === 'course'));
        $this->expect($total && self::plain($total[0]['gradeformatted']) !== '-',
            'grade_items: DS course total is shown (course set to total without hidden items)', $total ? $show($total[0]) : '');
        $mod = array_values(array_filter($items, fn($i) => ($i['itemmodule'] ?? '') === 'assign' && !empty($i['graderaw'])));
        $this->expect(count($mod) === 2 && !array_filter($mod, fn($i) => empty($i['cmid'])),
            'grade_items: the 2 graded assignments (A19, A21) are mod items with a cmid',
            implode(', ', array_map(fn($i) => "{$i['itemname']} {$i['gradeformatted']}", $mod)));
        $displays = ['PRIV' => ['PRIV-quiz', 'A'], 'COLIST' => ['COLIST-proposal', '92.00 %'],
            'ML' => ['ML-hw1', '88.25 (88.25 %)']];
        foreach ($displays as $course => [$key, $want]) {
            $got = $this->items($course)[$this->state['items'][$key]]['gradeformatted'] ?? '(absent)';
            $this->expect($got === $want, "grade_items: $course display type shows \"$want\"", $got);
        }
        $pe = $this->items('PE');
        $this->expect(($pe['error'] ?? '') === 'nopermissiontoviewgrades',
            'grade_items: PE (gradebook hidden from students) fails with nopermissiontoviewgrades', $pe['error'] ?? 'no error');
    }

    private function members(): void {
        global $DB;
        $pe = $this->call('core_enrol_get_enrolled_users', ['courseid' => $this->course('PE')]);
        $this->expect(!$pe['ok'] && $pe['errorcode'] === 'nopermissions',
            'enrolled_users: PE (participants prohibited for students) fails with nopermissions', $pe['errorcode']);
        $night = $this->data('core_enrol_get_enrolled_users', ['courseid' => $this->course('NIGHT')], 'enrolled_users NIGHT');
        $this->expect($night !== null && array_column($night, 'id') == [$this->main->id],
            'enrolled_users: NIGHT lists only main (no Members row)');
        $keys = array_flip($this->state['users']);
        $ds = $this->data('core_enrol_get_enrolled_users', ['courseid' => $this->course('DS'), 'options' => [
            ['name' => 'userfields', 'value' => 'id,fullname,idnumber,email,groups,roles,profileimageurl,customfields']]],
            'enrolled_users DS') ?? [];
        $roles = array_unique(array_merge(...array_map(fn($u) => array_column($u['roles'] ?? [], 'shortname'), $ds)));
        sort($roles);
        $this->expect(!array_diff(['auditor_student', 'editingteacher', 'manager', 'student', 'teacher', 'tdseed_visitor'], $roles),
            'enrolled_users: DS has every role of the matrix', implode(', ', $roles));
        $names = [];
        foreach ($ds as $u) {
            foreach ($u['roles'] ?? [] as $role) {
                $names[$role['shortname']] = $role['name'] ?? null;
            }
        }
        $standard = array_intersect_key($names, array_flip(['editingteacher', 'teacher', 'student', 'manager']));
        $this->expect(!array_filter($standard, fn($n) => $n !== '') && ($names['auditor_student'] ?? '') === '旁聽生 Auditor',
            'enrolled_users: standard roles come back with an empty name, a custom role with its name',
            'auditor_student "' . ($names['auditor_student'] ?? '') . '"');
        $listed = array_map(fn($u) => $keys[$u['id']] ?? $u['id'], $ds);
        $this->expect(in_array('suspended', $listed) && in_array('disabled', $listed),
            'enrolled_users: DS lists the suspended student and the user with no role', count($ds) . ' users');
        $norole = array_values(array_filter($ds, fn($u) => ($keys[$u['id']] ?? '') === 'disabled'));
        $this->expect($norole && empty($norole[0]['roles']), 'enrolled_users: the no-role user comes back with roles = []');
        $mainrow = array_values(array_filter($ds, fn($u) => $u['id'] == $this->main->id))[0] ?? [];
        $this->expect(str_contains($mainrow['profileimageurl'] ?? '', '/user/icon/'), 'enrolled_users: main has an uploaded picture',
            $mainrow['profileimageurl'] ?? '');
        $row = fn(string $key) => array_values(array_filter($ds, fn($u) => ($keys[$u['id']] ?? '') === $key))[0] ?? [];
        $fields = array_column($mainrow['customfields'] ?? [], 'type', 'shortname');
        ksort($fields);
        $this->expect(count($fields) === 5, 'enrolled_users: main has the 5 custom profile fields',
            implode(', ', array_map(fn($k, $v) => "$k ($v)", array_keys($fields), $fields)));
        $suffix = $row('suffix');
        $others = array_filter($ds, fn($u) => $u['id'] != $this->main->id && isset($u['idnumber']));
        $this->expect(($mainrow['idnumber'] ?? '') === $this->main->idnumber && !$others,
            'enrolled_users: a student gets only their own idnumber; other rows have none (no viewuseridentity)',
            'main "' . ($mainrow['idnumber'] ?? '') . '", others with idnumber: ' . count($others));
        $this->expect(!isset($suffix['email']) && isset($row('grad')['email']),
            'enrolled_users: email hidden for maildisplay 0 (suffix), shown for the default (course members)');
        $amp = $row('amp')['fullname'] ?? '';
        $this->expect(str_starts_with($amp, 'B11307005 @ A&B '), 'enrolled_users: "A&B" in a name comes back as a raw &',
            \core_text::substr($amp, 0, 24));
        $colist = $this->data('core_enrol_get_enrolled_users', ['courseid' => $this->course('COLIST')], 'enrolled_users COLIST');
        $seen = array_map(fn($u) => $keys[$u['id']] ?? $u['id'], $colist ?? []);
        sort($seen);
        $this->expect($seen === ['main', 'teammate'],
            'enrolled_users: COLIST (separate groups, forced) lists only people in main\'s groups', implode(', ', $seen));
        $groups = $this->data('core_group_get_course_user_groups', ['courseid' => $this->course('COLIST'),
            'userid' => $this->main->id], 'course_user_groups')['groups'] ?? [];
        $this->expect(count($groups) === 2, 'course_user_groups: main is in 2 COLIST groups',
            implode(' | ', array_column($groups, 'name')));
    }

    private function prefs_main(): void {
        $prefs = $this->data('core_message_get_user_notification_preferences', ['userid' => $this->main->id], 'prefs main');
        $locked = null;
        foreach ($prefs['preferences']['components'] ?? [] as $component) {
            foreach ($component['notifications'] ?? [] as $notification) {
                if (($notification['preferencekey'] ?? '') === 'message_provider_mod_assign_assign_notification') {
                    foreach ($notification['processors'] ?? [] as $processor) {
                        if (($processor['name'] ?? '') === 'email') {
                            $locked = $processor['locked'] ?? null;
                        }
                    }
                }
            }
        }
        $this->expect($locked === true, 'notification_preferences: email is locked for mod_assign assign_notification');
        $this->expect(($prefs['preferences']['disableall'] ?? null) === 0, 'notification_preferences: main disableall = 0');
        $this->prefs_write();
    }

    /** Writes the locked preference as the apps do, reads it back, then puts main's value back. */
    private function prefs_write(): void {
        global $DB;
        $name = 'message_provider_mod_assign_assign_notification_enabled';
        $where = ['userid' => $this->main->id, 'name' => $name];
        $before = $DB->get_field('user_preferences', 'value', $where); // false: no preference.
        try {
            $write = $this->call('core_user_update_user_preferences', ['preferences' => [['type' => $name, 'value' => 'none']]]);
            $after = $DB->get_field('user_preferences', 'value', $where);
            $this->expect($write['ok'] && $write['data'] === null && $after === 'none',
                'update_user_preferences: a write to the locked row is accepted (null, no warnings) and kept',
                $write['ok'] ? 'stored ' . var_export($after, true) : $write['errorcode']);
        } finally {
            if ($before === false) {
                unset_user_preference($name, $this->main);
            } else {
                set_user_preference($name, $before, $this->main);
            }
        }
        $this->expect($DB->get_field('user_preferences', 'value', $where) === $before,
            'update_user_preferences: main\'s own value is back after the test', var_export($before, true));
    }

    private function volume(): void {
        $forum = $this->state['forums']['VOL-news'];
        $sizes = [];
        foreach ([0, 49, 50] as $page) {
            $sizes[] = count($this->data('mod_forum_get_forum_discussions', ['forumid' => $forum, 'page' => $page,
                'perpage' => 20], "volume discussions page $page")['discussions'] ?? []);
        }
        $this->expect($sizes === [20, 20, 0], 'volume: 1000 discussions page as 20 / 20 / 0 (pages 0, 49, 50)',
            implode(' / ', $sizes));
        $members = $this->data('core_enrol_get_enrolled_users', ['courseid' => $this->course('VOL2')], 'volume members');
        $this->expect(count($members ?? []) === volume::MEMBERS + 1, 'volume: a course with 201 participants',
            count($members ?? []) . ' listed');
        $sections = $this->data('core_course_get_contents', ['courseid' => $this->course('VOL3')], 'volume folder') ?? [];
        $files = 0;
        foreach ($sections as $section) {
            foreach ($section['modules'] ?? [] as $module) {
                $files += count($module['contents'] ?? []);
            }
        }
        $this->expect($files === volume::FOLDER_FILES, 'volume: a folder with 300 files', "$files files");
        $sizes = [];
        foreach ($this->data('core_course_get_contents', ['courseid' => $this->course('VOL4')], 'volume big files') ?? []
                as $section) {
            foreach ($section['modules'] ?? [] as $module) {
                foreach ($module['contents'] ?? [] as $file) {
                    $sizes[] = round($file['filesize'] / 1048576) . ' MiB';
                }
            }
        }
        $this->expect($sizes === ['101 MiB', '150 MiB'], 'volume: resources of 101 and 150 MiB (over the 100 MiB cap)',
            implode(', ', $sizes));
        $result = $this->data('mod_assign_get_assignments', ['courseids' => array_map(fn($i) => $this->course("VOL$i"),
            range(1, volume::ASSIGNMENT_COURSES))], 'volume assignments');
        $count = array_sum(array_map(fn($c) => count($c['assignments']), $result['courses'] ?? []));
        $this->expect($count === 300, 'volume: 300 assignments over 12 courses', "$count");
    }

    private function prefs_disabled(): void {
        $prefs = $this->data('core_message_get_user_notification_preferences', ['userid' => 0], 'prefs disabled');
        $this->expect(($prefs['preferences']['disableall'] ?? null) === 1,
            'notification_preferences: b11307012 (emailstop) disableall = 1 (an int, not a boolean)');
    }
}
