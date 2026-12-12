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
        $this->expect($info['userid'] == $this->main->id && $info['username'] === $this->main->username
            && $info['fullname'] === fullname($this->main), 'site_info: userid, username and fullname of the main student',
            "{$info['userid']} {$info['username']} \"{$info['fullname']}\"");
        $names = array_column($info['functions'], 'name');
        $missing = array_diff(self::APP_FUNCTIONS, $names);
        $this->expect(!$missing, 'site_info: the service offers the ' . count(self::APP_FUNCTIONS) . ' functions the apps call',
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
        $courses = array_column($result['courses'], null, 'id');
        $alg = $courses[$this->course('ALG')] ?? null;
        $this->expect(!$alg || !$alg['assignments'], 'get_assignments: none from ALG, where main is a TA',
            $alg ? count($alg['assignments']) . ' returned' : 'course left out of the answer, no warning');
        $ds = array_column($courses[$this->course('DS')]['assignments'] ?? [], null, 'id');
        $this->expect(count($ds) === 28, 'get_assignments: DS lists 28 of its 30 (hidden A28 and restricted A31 left out)',
            count($ds) . ' listed');
        $warned = array_column(array_filter($result['warnings'], fn($w) => $w['item'] === 'module'), 'itemid');
        foreach (['A28' => 'hidden', 'A31' => 'restricted by date'] as $key => $why) {
            $a = $this->assign($key);
            $this->expect(!isset($ds[$a['id']]) && in_array($a['cmid'], $warned),
                "get_assignments: $key ($why) is left out with a module warning");
        }
        $get = fn(string $key) => $ds[$this->assign($key)['id']] ?? null;
        $this->expect(($get('A17')['duedate'] ?? -1) === 0, 'get_assignments: A17 duedate is 0');
        $a29 = $get('A29');
        $this->expect($a29 && $a29['duedate'] === $this->state['time'] + 6 * DAYSECS
            && $a29['cutoffdate'] === $this->state['time'] + 8 * DAYSECS,
            'get_assignments: A29 shows main\'s user override (due +6 d, cutoff +8 d), not the base due +2 d',
            $a29 ? 'due ' . $this->rel($a29['duedate']) . ', cutoff ' . $this->rel($a29['cutoffdate']) : 'missing');
        $colist = array_column($courses[$this->course('COLIST')]['assignments'] ?? [], null, 'id');
        $a30 = $colist[$this->assign('A30')['id']] ?? null;
        $this->expect($a30 && $a30['duedate'] === $this->state['time'] + 5 * DAYSECS,
            'get_assignments: A30 shows the group override for main\'s group (due +5 d)',
            $a30 ? 'due ' . $this->rel($a30['duedate']) : 'missing');
        $this->expect(($colist[$this->assign('T1')['id']]['teamsubmission'] ?? 0) == 1, 'get_assignments: T1 teamsubmission = 1');
        $priv = $courses[$this->course('PRIV')]['assignments'] ?? [];
        $flags = array_unique(array_column($priv, 'nosubmissions'));
        $this->expect(count($priv) === 7 && $flags == [1], 'get_assignments: PRIV N1-N7 all have nosubmissions = 1',
            count($priv) . ' assignments, nosubmissions ' . implode('/', $flags));
        $a25 = $get('A25');
        $this->expect($a25 && count($a25['introattachments']) === 5 && str_contains($a25['intro'], '<script'),
            'get_assignments: A25 has 5 intro attachments; its intro keeps <script> (mod_assign formats intros with noclean)',
            $a25 ? 'name "' . \core_text::substr($a25['name'], 0, 40) . '..."' : 'missing');
    }

    private function status(string $key): ?array {
        return $this->data('mod_assign_get_submission_status', ['assignid' => $this->assign($key)['id'],
            'userid' => $this->main->id], "submission_status $key");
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
        $comment = '';
        foreach ($a21['plugins'] ?? [] as $plugin) {
            if ($plugin['type'] === 'comments') {
                $comment = $plugin['editorfields'][0]['text'] ?? '';
            }
        }
        $this->expect(str_contains(self::plain($a21['gradefordisplay'] ?? ''), '85') && str_contains($comment, 'href'),
            'submission_status: A21 gradefordisplay 85 and a feedback comment with a link',
            self::plain($a21['gradefordisplay'] ?? ''));
        $a26 = $this->status('A26')['lastattempt']['submission']['plugins'] ?? [];
        $files = [];
        $text = '';
        foreach ($a26 as $plugin) {
            if ($plugin['type'] === 'file') {
                $files = $plugin['fileareas'][0]['files'] ?? [];
            }
            if ($plugin['type'] === 'onlinetext') {
                $text = $plugin['editorfields'][0]['text'] ?? '';
            }
        }
        $this->expect(count($files) === 2 && str_contains($text, '/plot.png'),
            'submission_status: A26 has 2 files and online text with its inline image',
            str_contains($text, '@@PLUGINFILE@@') ? 'text keeps @@PLUGINFILE@@' : 'text has pluginfile URLs');
        $this->comments();

        $n2 = self::plain($this->status('N2')['feedback']['gradefordisplay'] ?? '');
        $this->expect($n2 !== '' && $n2 !== '-', 'submission_status: N2 gradefordisplay set (PRIV shows letters)', $n2);
        $n3 = $this->status('N3');
        $n3grade = self::plain($n3['feedback']['gradefordisplay'] ?? '');
        $this->expect(($n3['lastattempt']['gradingstatus'] ?? '') === 'notgraded' && $n3grade !== '' && $n3grade !== '-',
            'submission_status: N3 gradebook-only grade shows while gradingstatus = notgraded',
            ($n3['lastattempt']['gradingstatus'] ?? '?') . ", grade \"$n3grade\"");
        $n1 = $this->status('N1');
        $this->expect(empty($n1['feedback']) || in_array(self::plain($n1['feedback']['gradefordisplay'] ?? ''), ['', '-']),
            'submission_status: N1 has no grade');
        $n7 = self::plain($this->status('N7')['feedback']['gradefordisplay'] ?? '');
        $this->expect($n7 === '優', 'submission_status: N7 scale grade 優', $n7);

        $t1 = $this->status('T1')['lastattempt'] ?? [];
        $this->expect(($t1['teamsubmission']['status'] ?? '') === 'submitted',
            'submission_status: T1 teamsubmission submitted by the teammate', 'group ' . ($t1['submissiongroup'] ?? '?'));
        $t2 = $this->status('T2')['lastattempt'] ?? [];
        $this->expect(($t2['teamsubmission']['status'] ?? '') === 'draft',
            'submission_status: T2 team submission stays draft until all submit',
            'main\'s own: ' . ($t2['submission']['status'] ?? '(none)'));
        $t3 = $this->status('T3')['lastattempt'] ?? [];
        $this->expect(!isset($t3['submissiongroup']) && ($t3['teamsubmission']['groupid'] ?? 0) === 0
            && ($t3['usergroups'] ?? null) === [],
            'submission_status: T3 main is in no group of the grouping: no submissiongroup, usergroups = []',
            'team submission ' . (isset($t3['teamsubmission']) ? "of group 0, {$t3['teamsubmission']['status']}" : 'absent'));
    }

    private function comments(): void {
        global $DB;
        $a = $this->assign('A27');
        $submission = $DB->get_field('assign_submission', 'id', ['assignment' => $a['id'], 'userid' => $this->main->id,
            'latest' => 1]);
        $result = $this->data('core_comment_get_comments', ['contextlevel' => 'module', 'instanceid' => $a['cmid'],
            'component' => 'assignsubmission_comments', 'itemid' => $submission, 'area' => 'submission_comments',
            'page' => 0], 'comments A27');
        if ($result) {
            $this->expect(($result['count'] ?? 0) === 25, 'comments: A27 has 25 submission comments',
                count($result['comments']) . ' on page 0, perpage ' . ($result['perpage'] ?? '?'));
        }
    }
}
