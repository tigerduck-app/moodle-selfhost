<?php
// ./moodle seed --check expectations: site info, the course list, assignments and their
// submission status. Used by check.php.

namespace tdseed;

defined('MOODLE_INTERNAL') || die();

trait check_assign {
    private function site_info(): void {
        $info = $this->data('core_webservice_get_site_info', [], 'site_info');
        if (!$info) {
            return;
        }
        [$userid, $username, $fullname] = [$info['userid'] ?? 0, $info['username'] ?? '', $info['fullname'] ?? ''];
        $this->expect($userid == $this->main->id && $username === $this->main->username && $fullname === fullname($this->main),
            'site_info: userid, username and fullname of the main student', "$userid $username \"$fullname\"");
        $names = array_column($info['functions'] ?? [], 'name');
        $missing = array_diff($this->appfunctions, $names);
        $this->expect(!$missing, 'site_info: the service offers the ' . count($this->appfunctions) . ' functions the apps call',
            $missing ? 'missing ' . implode(', ', $missing) : count($names) . ' functions in moodle_mobile_app');
        $this->expect(!empty($info['userprivateaccesskey']), 'site_info: userprivateaccesskey is set');
    }

    private function users_courses(): void {
        $courses = $this->data('core_enrol_get_users_courses', ['userid' => $this->main->id, 'returnusercount' => 0],
            'users_courses');
        if ($courses === null) {
            return;
        }
        $ids = array_column($courses, 'id');
        $has = fn(array $keys) => array_values(array_filter($keys, fn($k) => !in_array($this->course($k), $ids)));
        $groups = [
            "this term's courses" => ['DS', 'PRIV', 'COLIST', 'ML', 'NIGHT', 'VLSI', 'ALG', 'PE'],
            'the 6 shells' => ['SH-EMPTY', 'SH-MISC', 'SH-NOPREFIX', 'SH-BADPREFIX', 'SH-LOWER', 'SH-FULLWIDTH'],
            'other terms (retaken, both summer spellings, past, next)' =>
                ['DS-OLD', 'SUMMER-LOWER', 'SUMMER-UPPER', 'PAST', 'NEXT'],
            'the course where main is enrolled without a role (Moodle checks enrolment, not roles)' => ['L-NOROLE'],
        ];
        foreach ($groups as $label => $keys) {
            $missing = $has($keys);
            $this->expect(!$missing, "users_courses: includes $label", $missing ? 'missing ' . implode(', ', $missing) : '');
        }
        $absent = [
            'L-HIDDEN' => 'the hidden course', 'L-ENDED' => 'the ended enrolment (timeend yesterday)',
            'L-SUSPENDED' => 'the suspended enrolment', 'NEXT-LATER' => 'the enrolment starting in 30 days',
            'L-SELF' => 'the self-enrolment course main is not in',
        ];
        foreach ($absent as $key => $label) {
            $this->expect(!in_array($this->course($key), $ids), "users_courses: leaves out $label");
        }
        $want = 20 + ($this->state['volume'] ? volume::COURSES : 0);
        $this->expect(count($courses) === $want, "users_courses: $want courses in all, in one answer (no paging)",
            count($courses) . ' courses');
        $byid = array_column($courses, null, 'id');
        $colist = $byid[$this->course('COLIST')]['fullname'] ?? '';
        $this->expect(str_contains($colist, '【資工系】CS5140701'), 'users_courses: co-listed fullname keeps both course numbers',
            $colist);
    }

    private function assignments(): void {
        $courseids = [$this->course('DS'), $this->course('ALG'), $this->course('PRIV'), $this->course('COLIST')];
        $result = $this->data('mod_assign_get_assignments', ['courseids' => $courseids,
            'capabilities' => ['mod/assign:submit']], 'get_assignments');
        if (!$result) {
            return;
        }
        $courses = array_column($result['courses'] ?? [], null, 'id');
        $alg = $courses[$this->course('ALG')] ?? null;
        $this->expect(!$alg || !($alg['assignments'] ?? []), 'get_assignments: none from ALG, where main is a TA',
            $alg ? count($alg['assignments'] ?? []) . ' returned' : 'course left out of the answer, no warning');
        $ds = array_column($courses[$this->course('DS')]['assignments'] ?? [], null, 'id');
        $this->expect(count($ds) === 28, 'get_assignments: DS lists 28 of its 30 (hidden A28 and restricted A31 left out)',
            count($ds) . ' listed');
        $warned = array_column(array_filter($result['warnings'] ?? [], fn($w) => ($w['item'] ?? '') === 'module'), 'itemid');
        foreach (['A28' => 'hidden', 'A31' => 'restricted by date'] as $key => $why) {
            $a = $this->assign($key);
            $this->expect(!isset($ds[$a['id']]) && in_array($a['cmid'], $warned),
                "get_assignments: $key ($why) is left out with a module warning");
        }
        $get = fn(string $key) => $ds[$this->assign($key)['id']] ?? [];
        $this->expect(($get('A17')['duedate'] ?? -1) === 0, 'get_assignments: A17 duedate is 0');
        $a29 = $get('A29');
        $this->expect(($a29['duedate'] ?? 0) === $this->state['time'] + 6 * DAYSECS
            && ($a29['cutoffdate'] ?? 0) === $this->state['time'] + 8 * DAYSECS,
            'get_assignments: A29 shows main\'s user override (due +6 d, cutoff +8 d), not the base due +2 d',
            'due ' . $this->rel($a29['duedate'] ?? 0) . ', cutoff ' . $this->rel($a29['cutoffdate'] ?? 0));
        $colist = array_column($courses[$this->course('COLIST')]['assignments'] ?? [], null, 'id');
        $a30 = $colist[$this->assign('A30')['id']] ?? [];
        $this->expect(($a30['duedate'] ?? 0) === $this->state['time'] + 5 * DAYSECS,
            'get_assignments: A30 shows the group override for main\'s group (due +5 d)', 'due ' . $this->rel($a30['duedate'] ?? 0));
        $this->expect(($colist[$this->assign('T1')['id']]['teamsubmission'] ?? 0) == 1, 'get_assignments: T1 teamsubmission = 1');
        $priv = $courses[$this->course('PRIV')]['assignments'] ?? [];
        $flags = array_unique(array_column($priv, 'nosubmissions'));
        $this->expect(count($priv) === 7 && $flags == [1], 'get_assignments: PRIV N1-N7 all have nosubmissions = 1',
            count($priv) . ' assignments, nosubmissions ' . implode('/', $flags));
        $a25 = $get('A25');
        $intro = $a25['intro'] ?? '';
        $this->expect(count($a25['introattachments'] ?? []) === 5, 'get_assignments: A25 has 5 intro attachments',
            implode(', ', array_column($a25['introattachments'] ?? [], 'filename')));
        $this->expect(str_contains($intro, '<script'), 'get_assignments: A25 intro keeps <script> (mod_assign formats intros with noclean)');
        $this->expect(str_contains($intro, '/webservice/pluginfile.php/') && str_contains($intro, '/diagram.png')
            && !str_contains($intro, '@@PLUGINFILE@@'),
            'get_assignments: A25 intro image comes back as a webservice/pluginfile.php URL, not @@PLUGINFILE@@');
        $this->expect(str_starts_with($a25['name'] ?? '', 'Name &amp; &lt;b&gt;stress&lt;/b&gt; 🐯'),
            'get_assignments: A25 name keeps its entities', \core_text::substr($a25['name'] ?? '', 0, 40));
    }

    private function status(string $key): array {
        return $this->data('mod_assign_get_submission_status', ['assignid' => $this->assign($key)['id'],
            'userid' => $this->main->id], "submission_status $key") ?? [];
    }

    /** A submission or feedback plugin's first editor text and first file area's files. */
    private static function plugin(array $plugins, string $type): array {
        foreach ($plugins as $plugin) {
            if (($plugin['type'] ?? '') === $type) {
                return ['text' => $plugin['editorfields'][0]['text'] ?? '', 'files' => $plugin['fileareas'][0]['files'] ?? []];
            }
        }
        return ['text' => '', 'files' => []];
    }

    private function submission_status(): void {
        $expect = ['A09' => 'draft', 'A10' => 'submitted', 'A11' => 'submitted', 'A19' => 'reopened'];
        foreach ($expect as $key => $status) {
            $got = $this->status($key)['lastattempt']['submission']['status'] ?? '(none)';
            $this->expect($got === $status, "submission_status: $key status $status", $got);
        }
        $a20 = $this->status('A20')['lastattempt'] ?? [];
        $this->expect(($a20['locked'] ?? null) === true, 'submission_status: A20 locked = true');
        $a15 = $this->status('A15')['lastattempt'] ?? [];
        $this->expect(($a15['extensionduedate'] ?? 0) === $this->state['time'] + 2 * DAYSECS,
            'submission_status: A15 extensionduedate +2 d (past the cutoff)', $this->rel($a15['extensionduedate'] ?? 0));
        $a16 = $this->status('A16')['lastattempt'] ?? [];
        $this->expect(($a16['extensionduedate'] ?? 0) === $this->state['time'] + DAYSECS,
            'submission_status: A16 extensionduedate +1 d is returned although the due date is +4 d',
            $this->rel($a16['extensionduedate'] ?? 0));
        $a14 = $this->status('A14')['lastattempt'] ?? [];
        $this->expect(($a14['canedit'] ?? null) === false && empty($a14['cansubmit']),
            'submission_status: A14 (past cutoff) canedit = false, cansubmit = false');
        $a21 = $this->status('A21')['feedback'] ?? [];
        $comment = self::plugin($a21['plugins'] ?? [], 'comments')['text'];
        $this->expect(self::plain($a21['gradefordisplay'] ?? '') === '85.00 / 100.00'
            && str_contains($comment, 'href="https://example.com/solutions/hw"'),
            'submission_status: A21 gradefordisplay 85.00 / 100.00 and a feedback comment with its link',
            self::plain($a21['gradefordisplay'] ?? ''));
        $a26 = $this->status('A26')['lastattempt']['submission']['plugins'] ?? [];
        $files = self::plugin($a26, 'file')['files'];
        $text = self::plugin($a26, 'onlinetext')['text'];
        $fileurls = array_filter(array_column($files, 'fileurl'), fn($u) => str_contains($u, '/webservice/pluginfile.php/'));
        $this->expect(count($files) === 2 && count($fileurls) === 2,
            'submission_status: A26 has 2 files with webservice/pluginfile.php URLs',
            implode(', ', array_column($files, 'filename')));
        $this->expect(str_contains($text, '/webservice/pluginfile.php/') && str_contains($text, '/plot.png')
            && !str_contains($text, '@@PLUGINFILE@@'),
            'submission_status: A26 online text links its image by a webservice/pluginfile.php URL, not @@PLUGINFILE@@');
        $this->comments();

        $n2 = self::plain($this->status('N2')['feedback']['gradefordisplay'] ?? '');
        $this->expect($n2 === 'B-', 'submission_status: N2 gradefordisplay B- (81 in PRIV\'s letters)', $n2);
        $n3 = $this->status('N3');
        $n3grade = self::plain($n3['feedback']['gradefordisplay'] ?? '');
        $this->expect(($n3['lastattempt']['gradingstatus'] ?? '') === 'notgraded' && $n3grade === 'C+',
            'submission_status: N3 gradebook-only grade C+ (77) shows while gradingstatus = notgraded',
            ($n3['lastattempt']['gradingstatus'] ?? '?') . ", grade \"$n3grade\"");
        $n1 = $this->status('N1');
        $this->expect(empty($n1['feedback']) || in_array(self::plain($n1['feedback']['gradefordisplay'] ?? ''), ['', '-']),
            'submission_status: N1 has no grade');
        $n7 = self::plain($this->status('N7')['feedback']['gradefordisplay'] ?? '');
        $this->expect($n7 === '優', 'submission_status: N7 scale grade 優', $n7);

        $t1 = $this->status('T1')['lastattempt'] ?? [];
        $this->expect(($t1['teamsubmission']['status'] ?? '') === 'submitted'
            && ($t1['submissiongroup'] ?? 0) === $this->state['groups']['g1'],
            'submission_status: T1 teamsubmission submitted by the teammate, for main\'s group 第一組');
        $this->expect(($t1['submission']['status'] ?? '') === 'submitted',
            'submission_status: T1 main\'s own submission is marked submitted too (Moodle copies the team\'s)');
        $t2 = $this->status('T2')['lastattempt'] ?? [];
        $this->expect(($t2['teamsubmission']['status'] ?? '') === 'draft' && !isset($t2['submission']),
            'submission_status: T2 team submission stays draft until all submit; main has no own record',
            'main\'s own: ' . ($t2['submission']['status'] ?? '(none)'));
        $t3 = $this->status('T3')['lastattempt'] ?? [];
        $this->expect(!isset($t3['submissiongroup']) && ($t3['usergroups'] ?? null) === [],
            'submission_status: T3 main is in no group of the grouping: no submissiongroup, usergroups = []');
        $again = $this->status('T3')['lastattempt']['teamsubmission'] ?? [];
        $this->expect(($again['groupid'] ?? -1) === 0 && ($again['status'] ?? '') === 'new',
            'submission_status: T3 team record is the default group\'s (0), new: nothing submitted',
            'after the first status call made it');
    }

    private function comments(): void {
        global $DB;
        $a = $this->assign('A27');
        $submission = $DB->get_field('assign_submission', 'id', ['assignment' => $a['id'], 'userid' => $this->main->id,
            'latest' => 1]);
        $pages = [];
        foreach ([0, 1] as $page) {
            $pages[$page] = $this->data('core_comment_get_comments', ['contextlevel' => 'module', 'instanceid' => $a['cmid'],
                'component' => 'assignsubmission_comments', 'itemid' => $submission, 'area' => 'submission_comments',
                'page' => $page], "comments A27 page $page") ?? [];
        }
        $sizes = [count($pages[0]['comments'] ?? []), count($pages[1]['comments'] ?? [])];
        $this->expect(($pages[0]['count'] ?? 0) === 25 && ($pages[0]['perpage'] ?? 0) === 15 && $sizes === [15, 10],
            'comments: A27 has 25 submission comments, 15 a page (15 then 10)',
            "count " . ($pages[0]['count'] ?? '?') . ", perpage " . ($pages[0]['perpage'] ?? '?') . ", pages " . implode(' + ', $sizes));
    }
}
