<?php
// Assignments: one per due-date and submission state the apps branch on (DS, A01-A31),
// assignments that take no submission (PRIV, N1-N7), team assignments (COLIST, T1-T3), and
// assignments that must never reach the main student's Home (ALG, shells, lifecycle).

namespace tdseed;

defined('MOODLE_INTERNAL') || die();

final class assignments extends area {
    /** The DS section that holds the assignments (an assignment-only section; the apps drop it). */
    const DS_SECTION = 8;

    public function seed(): string {
        $this->ds();
        $this->priv();
        $this->colist();
        $this->others();
        return count($this->s->assigns) . ' assignments';
    }

    /** DS: due dates, submission states, extensions, overrides, comments, name and intro stress. */
    private function ds(): void {
        $s = $this->s;
        $h = HOURSECS;
        $list = [
            'A01' => ['HW 1 Not open yet 尚未開放', ['allowsubmissionsfromdate' => $s->days(1), 'duedate' => $s->days(8)],
                'Opens tomorrow. Not open yet, not closed.'],
            'A02' => ['HW 2 Due in 1 hour', ['duedate' => $s->at($h)], 'Pending, due in 1 hour.'],
            'A03' => ['HW 3 Due in 25 hours', ['duedate' => $s->at(25 * $h)], 'Pending, due in 25 hours.'],
            'A04' => ['HW 4 Due in 49 hours', ['duedate' => $s->at(49 * $h)], 'Pending, due in 49 hours.'],
            'A05' => ['HW 5 Due in 30 days', ['duedate' => $s->days(30)], 'Pending, due in 30 days.'],
            'A06' => ['HW 9', ['duedate' => $s->days(10)], 'Natural sort: HW 9 before HW 10.'],
            'A07' => ['HW 10', ['duedate' => $s->days(11)], 'Natural sort: HW 10 after HW 9.'],
            'A08' => ['HW 2', ['duedate' => $s->days(12)], 'Same start as "HW 2 Due in 1 hour".'],
            'A09' => ['Draft saved 草稿', ['submissiondrafts' => 1, 'duedate' => $s->days(5)],
                'Main saved a draft and did not submit: status draft, not done.'],
            'A10' => ['Submitted on time 準時繳交', ['duedate' => $s->days(3)], 'Main submitted now: SUBMITTED.'],
            'A11' => ['Submitted late 遲交', ['duedate' => $s->days(-2)], 'Main submitted a day after the due date: SUBMITTED_LATE.'],
            'A12' => ['Overdue, late allowed 逾期可補交', ['duedate' => $s->days(-1)], 'Past due, no cutoff: OVERDUE_ACCEPTABLE.'],
            'A13' => ['Overdue, cutoff tomorrow 逾期截止明天', ['duedate' => $s->days(-1), 'cutoffdate' => $s->days(1)],
                'Past due, cutoff tomorrow: OVERDUE_ACCEPTABLE.'],
            'A14' => ['Closed, past cutoff 已截止', ['duedate' => $s->days(-3), 'cutoffdate' => $s->days(-1)],
                'Past the cutoff: OVERDUE_REJECTED; Android skips it for 24 h (closed).'],
            'A15' => ['Extension past cutoff 延期', ['duedate' => $s->days(-2), 'cutoffdate' => $s->days(-1)],
                'Main has an extension to +2 days, past the cutoff: due and cutoff move to the extension.'],
            'A16' => ['Extension earlier than due (ignored)', ['duedate' => $s->days(4)],
                'Main has an extension (+1 day) earlier than the due date (+4 days): ignored.'],
            'A17' => ['No due date 無截止日', ['duedate' => 0], 'No due date: listed after dated ones, no reminders.'],
            'A18' => ['No due date + extension', ['duedate' => 0], 'No due date, extension +3 days: the extension is the due date.'],
            'A19' => ['Reopened 重新開放', ['attemptreopenmethod' => ASSIGN_ATTEMPT_REOPEN_METHOD_MANUAL, 'maxattempts' => 3,
                'duedate' => $s->days(6)], 'Submitted, graded 40 and reopened: status reopened, not done.'],
            'A20' => ['Locked submission 鎖定', ['duedate' => $s->days(2)], 'Main\'s submissions are locked: no reminders.'],
            'A21' => ['Graded 85/100 with feedback', ['duedate' => $s->days(-5)],
                'Submitted on time, graded 85 with a feedback comment.'],
            'A22' => ['Due 23:59 tonight (Taipei)', ['duedate' => $s->taipei('today 23:59')], 'Due tonight 23:59 Taipei time.'],
            'A23' => ['Due 00:00 tomorrow (Taipei)', ['duedate' => $s->taipei('tomorrow 00:00')],
                'Due at midnight Taipei time: the calendar day boundary.'],
            'A24' => ['Due in 35 minutes', ['duedate' => $s->at(35 * MINSECS)], 'Due in 35 minutes: only the 30-minute reminder arms.'],
            'A25' => [$this->stress_name(), ['duedate' => $s->days(9), 'intro' => $this->stress_intro()], null],
            'A26' => ['Online text + file submitted', ['duedate' => $s->days(6)],
                'Online text with an inline image and two files (one with a Chinese and emoji name).'],
            'A27' => ['25 submission comments', ['duedate' => $s->days(7)], '25 submission comments by the teacher and main.'],
            'A28' => ['Hidden from students 隱藏', ['duedate' => $s->days(2), 'visible' => 0], 'Hidden: must not appear.'],
            'A29' => ['User override 個人覆寫', ['duedate' => $s->days(2)],
                'Due +2 days; a user override gives main due +6 days, cutoff +8 days.'],
            'A31' => ['Restricted until next week 限制存取', ['duedate' => $s->days(9), 'availability' => json_encode([
                'op' => '&', 'c' => [['type' => 'date', 'd' => '>=', 't' => $s->days(7)]], 'showc' => [true]])],
                'Shown but not available until next week (availability date restriction).'],
        ];
        foreach ($list as $key => [$name, $settings, $about]) {
            $this->create($key, 'DS', $name, $settings + ['section' => self::DS_SECTION], $about);
        }
        $this->stress_files($this->s->assigns['A25']);

        $this->submit('A09', 'main', ['text' => '<p>草稿 draft text, not submitted yet.</p>']);
        $this->submit('A10', 'main', ['text' => '<p>On time 準時.</p>']);
        $this->submit('A11', 'main', ['text' => '<p>Late 遲交.</p>', 'time' => $s->days(-1)]);
        $this->extension('A15', 'main', $s->days(2));
        $this->extension('A16', 'main', $s->days(1));
        $this->extension('A18', 'main', $s->days(3));
        $this->submit('A19', 'main', ['text' => '<p>First attempt 第一次.</p>', 'time' => $s->days(-1)]);
        $this->grade('A19', 'main', 40, '<p>請修正後重交 Please fix and resubmit.</p>', true);
        $this->assign('A20')->lock_submission($s->user('main')->id);
        $this->submit('A21', 'main', ['text' => '<p>My answer 我的答案.</p>', 'time' => $s->days(-6)]);
        $this->grade('A21', 'main', 85, '<p>做得好 <b>Good work</b>. 參考解答: '
            . '<a href="https://example.com/solutions/hw">solutions</a></p>');
        $this->submit('A26', 'main', [
            'text' => '<p>文字與圖片 Text and an image:</p><p><img src="@@PLUGINFILE@@/plot.png" alt="plot 圖表"></p>',
            'inline' => ['plot.png' => files::png(160, 90, 'plot')],
            'files' => ['report.pdf' => null, '報告 🐯 final v2.pdf' => null],
        ]);
        $this->submit('A27', 'main', ['text' => '<p>Please comment 請留言.</p>']);
        $this->comments('A27', 'main', 25);
        $this->s->gen->get_plugin_generator('mod_assign')->create_override([
            'assignid' => $this->s->assigns['A29']->id, 'userid' => $s->user('main')->id,
            'duedate' => $s->days(6), 'cutoffdate' => $s->days(8),
        ]);
    }

    /** PRIV: no submission plugin enabled, so nosubmissions = 1. */
    private function priv(): void {
        $s = $this->s;
        $scale = $s->gen->create_scale(['courseid' => $s->course('PRIV')->id, 'name' => '優良可 Scale', 'scale' => '可,良,優']);
        $none = ['assignsubmission_onlinetext_enabled' => 0, 'assignsubmission_file_enabled' => 0, 'section' => 2];
        $list = [
            'N1' => ['Offline exam (ungraded) 期中考', ['duedate' => $s->days(-1)], 'No submission, not graded: pending.'],
            'N2' => ['Offline exam graded 81', ['duedate' => $s->days(-2)], 'No submission, graded 81/100: done.'],
            'N3' => ['Gradebook-only grade', ['duedate' => $s->days(-3)],
                'Grade typed in the gradebook (77); the assignment itself says not graded.'],
            'N4' => ['Offline, no due date', ['duedate' => 0], 'No submission, no due date.'],
            'N5' => ['Offline + extension', ['duedate' => $s->days(-1)], 'No submission, extension +2 days.'],
            'N6' => ['Offline + cutoff', ['duedate' => $s->days(1), 'cutoffdate' => $s->days(2)],
                'No submission, cutoff set (ignored for these).'],
            'N7' => ['Offline graded via scale', ['duedate' => $s->days(-2), 'gradetype' => GRADE_TYPE_SCALE,
                'gradescale' => $scale->id], 'Graded with the scale 優/良/可: 優.'],
        ];
        foreach ($list as $key => [$name, $settings, $about]) {
            $this->create($key, 'PRIV', $name, $settings + $none, $about);
        }
        $this->grade('N2', 'main', 81, '<p>Exam graded 考試成績.</p>');
        $this->grade('N7', 'main', 3, '');
        $this->extension('N5', 'main', $s->days(2));
        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign',
            'iteminstance' => $this->s->assigns['N3']->id, 'itemnumber' => 0]);
        $item->update_final_grade($s->user('main')->id, 77, 'gradebook', '<p>Entered in the gradebook 成績簿.</p>', FORMAT_HTML);
        $this->s->items['N3'] = (int) $item->id;
    }

    /** COLIST: team submissions and a group override. */
    private function colist(): void {
        $s = $this->s;
        $team = ['teamsubmission' => 1, 'preventsubmissionnotingroup' => 0, 'section' => 1];
        $this->create('T1', 'COLIST', 'Team: teammate submitted 組員已交',
            $team + ['teamsubmissiongroupingid' => 'tdseed-teamA', 'duedate' => $s->days(4)],
            'The teammate submitted for group 第一組: main sees the team submission as submitted.');
        $this->create('T2', 'COLIST', 'Team: all must submit 全員需繳', $team + [
            'teamsubmissiongroupingid' => 'tdseed-teamA', 'requireallteammemberssubmit' => 1,
            'submissiondrafts' => 1, 'duedate' => $s->days(5)],
            'Every member must submit; the teammate did, main did not: the team submission stays draft.');
        $this->create('T3', 'COLIST', 'Team: no group 未分組',
            $team + ['teamsubmissiongroupingid' => 'tdseed-teamB', 'duedate' => $s->days(6)],
            'Main is in no group of this assignment\'s grouping, so main\'s team is the default group (group 0). '
            . 'Nothing is submitted.');
        $this->submit('T1', 'teammate', ['text' => '<p>Team answer 組別作業.</p>']);
        $this->submit('T2', 'teammate', ['text' => '<p>My part 我的部分.</p>', 'final' => true]);

        $this->create('A30', 'COLIST', 'Group override 群組覆寫', ['duedate' => $s->days(2), 'section' => 1],
            'Due +2 days; a group override for 第一組 moves it to +5 days.');
        $s->gen->get_plugin_generator('mod_assign')->create_override([
            'assignid' => $s->assigns['A30']->id, 'groupid' => $s->groups['g1'],
            'duedate' => $s->days(5), 'sortorder' => 1,
        ]);
    }

    /** ALG (main is a TA), shells, lifecycle courses and the retaken course's old assignment. */
    private function others(): void {
        $s = $this->s;
        foreach ([1, 2, 3] as $i) {
            $this->create("ALG$i", 'ALG', "ALG HW $i (main is a TA here)", ['duedate' => $s->days(1 + $i)],
                'Main is a non-editing teacher in this course: must not appear on main\'s Home.');
        }
        foreach (['SH-EMPTY', 'SH-MISC', 'SH-NOPREFIX', 'SH-BADPREFIX', 'SH-LOWER', 'SH-FULLWIDTH'] as $course) {
            $this->create($course, $course, 'Shell assignment 殼課程作業', ['duedate' => $s->days(2)],
                'In a course whose idnumber joins no class-table course.');
        }
        foreach (['L-HIDDEN', 'L-ENDED', 'L-SUSPENDED', 'L-NOROLE', 'L-SELF'] as $course) {
            $this->create($course, $course, 'Lifecycle assignment 生命週期作業', ['duedate' => $s->days(3)],
                'In a course main cannot see (hidden, ended, suspended, no role or not enrolled).');
        }
        $old = $s->course('DS-OLD')->startdate + 30 * DAYSECS;
        $this->create('OLD', 'DS-OLD', 'HW 1 (retaken course) 舊作業', ['duedate' => $old], 'Last time main took DS.');
        $this->submit('OLD', 'main', ['text' => '<p>Old answer 舊答案.</p>', 'time' => $old - DAYSECS]);
        $this->grade('OLD', 'main', 72, '');
    }

    /** Creates an assignment; online text and file submissions on unless the settings say otherwise. */
    public function create(string $key, string $course, string $name, array $settings, ?string $about): \stdClass {
        $record = $settings + [
            'course' => $this->s->course($course)->id,
            'name' => $name,
            'intro' => '<p>' . s($about ?? '') . '</p>',
            'introformat' => FORMAT_HTML,
            'assignsubmission_onlinetext_enabled' => 1,
            'assignsubmission_file_enabled' => 1,
            'assignsubmission_file_maxfiles' => 20,
            'assignsubmission_file_maxsizebytes' => 0,
            'assignfeedback_comments_enabled' => 1,
            'submissiondrafts' => 0,
            'sendnotifications' => 0,
            'sendlatenotifications' => 0,
            'sendstudentnotifications' => 0,
            'section' => 1,
        ];
        return $this->s->assigns[$key] = $this->s->gen->create_module('assign', $record);
    }

    public function assign(string $key): \assign {
        [$course, $cm] = get_course_and_cm_from_cmid($this->s->assigns[$key]->cmid, 'assign');
        return new \assign(\context_module::instance($cm->id), $cm, $course);
    }

    /**
     * Saves a submission as the user: 'text' (HTML), 'inline' (files the text links with
     * @@PLUGINFILE@@), 'files', 'final' (also submit for grading), 'time' (backdate it).
     */
    public function submit(string $key, string $userkey, array $data): void {
        global $DB;
        $user = $this->s->user($userkey);
        $this->s->as_user($user, function () use ($key, $user, $data) {
            $assign = $this->assign($key);
            $context = \context_user::instance($user->id)->id;
            $drafts = [];
            foreach (['inline', 'files'] as $area) {
                $drafts[$area] = file_get_unused_draft_itemid();
                foreach ($data[$area] ?? [] as $name => $content) {
                    files::put($context, 'user', 'draft', $drafts[$area], "/$name", $content);
                }
            }
            $form = (object) [
                'userid' => $user->id,
                'onlinetext_editor' => ['text' => $data['text'] ?? '', 'format' => FORMAT_HTML, 'itemid' => $drafts['inline']],
                'files_filemanager' => $drafts['files'],
            ];
            $notices = [];
            if (!$assign->save_submission($form, $notices)) {
                throw new \coding_exception("Submitting $key failed: " . implode('; ', $notices));
            }
            if (!empty($data['final']) && !$assign->submit_for_grading((object) ['userid' => $user->id], $notices)) {
                throw new \coding_exception("Submitting $key for grading failed: " . implode('; ', $notices));
            }
        });
        if (isset($data['time'])) {
            $DB->set_field('assign_submission', 'timemodified', $data['time'],
                ['assignment' => $this->s->assigns[$key]->id, 'userid' => $user->id]);
            $DB->set_field('assign_submission', 'timecreated', $data['time'] - HOURSECS,
                ['assignment' => $this->s->assigns[$key]->id, 'userid' => $user->id]);
        }
    }

    /** Grades as the teacher; $reopen adds an attempt (manual reopen). */
    public function grade(string $key, string $userkey, float $grade, string $feedback, bool $reopen = false): void {
        $userid = $this->s->user($userkey)->id;
        $this->s->as_user($this->s->user('teacher'), function () use ($key, $userid, $grade, $feedback, $reopen) {
            $this->assign($key)->save_grade($userid, (object) [
                'grade' => $grade,
                'attemptnumber' => -1,
                'addattempt' => $reopen ? 1 : 0,
                'applytoall' => 0,
                'sendstudentnotifications' => 0,
                'assignfeedbackcomments_editor' => ['text' => $feedback, 'format' => FORMAT_HTML, 'itemid' => 0],
            ]);
        });
    }

    /** A user extension; written to the user flags directly when Moodle refuses it (earlier than due). */
    public function extension(string $key, string $userkey, int $time): void {
        $assign = $this->assign($key);
        $userid = $this->s->user($userkey)->id;
        if (!$assign->save_user_extension($userid, $time)) {
            $flags = $assign->get_user_flags($userid, true);
            $flags->extensionduedate = $time;
            $assign->update_user_flags($flags);
        }
    }

    /** Submission comments, alternating teacher and student, an hour apart. */
    private function comments(string $key, string $userkey, int $count): void {
        global $DB;
        $assign = $this->assign($key);
        $submission = $assign->get_user_submission($this->s->user($userkey)->id, false);
        $authors = [$this->s->user('teacher'), $this->s->user($userkey)];
        for ($i = 1; $i <= $count; $i++) {
            $DB->insert_record('comments', [
                'contextid' => $assign->get_context()->id,
                'component' => 'assignsubmission_comments',
                'commentarea' => 'submission_comments',
                'itemid' => $submission->id,
                'content' => "<p>留言 Comment $i " . ($i % 5 ? '' : '🐯') . '</p>',
                'format' => FORMAT_HTML,
                'userid' => $authors[$i % 2]->id,
                'timecreated' => $this->s->at(($i - $count - 1) * HOURSECS),
            ]);
        }
    }

    private function stress_name(): string {
        return 'Name &amp; &lt;b&gt;stress&lt;/b&gt; 🐯 名稱很長的作業標題 — ' . str_repeat('長', 60) . ' end';
    }

    private function stress_intro(): string {
        $list = '<li>L6 最深</li>';
        for ($level = 5; $level >= 1; $level--) {
            $list = "<li>L$level<ul>$list</ul></li>";
        }
        return '<p>作業說明 <b>bold</b> &amp; <i>italic</i> 🐯 — HTML stress.</p>'
            . '<table border="1"><tr><th>項目 Item</th><th>配分 Points</th></tr>'
            . '<tr><td>程式 Code</td><td>70</td></tr><tr><td>報告 Report</td><td>30</td></tr></table>'
            . "<ul>$list</ul>"
            . '<p><img src="@@PLUGINFILE@@/diagram.png" alt="Diagram 圖" width="200" height="120"></p>'
            . '<p><img src="https://www.example.com/external.png" alt="External image 外部圖片"></p>'
            . '<script>alert("seed")</script>'
            . '<p><a href="https://example.com/spec">規格 spec</a> · <a href="mailto:ta@example.com">mail the TA</a></p>';
    }

    /** A25's intro image and intro attachments. */
    private function stress_files(\stdClass $instance): void {
        $context = \context_module::instance($instance->cmid)->id;
        files::put($context, 'mod_assign', 'intro', 0, '/diagram.png', files::png(200, 120, 'diagram'));
        foreach (['spec.pdf', 'starter.zip', 'template.docx', 'data.xyz', '作業 說明 v2.pdf'] as $name) {
            files::put($context, 'mod_assign', 'introattachment', 0, "/$name");
        }
    }
}
