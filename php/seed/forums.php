<?php
// Forums: news forums with 0, 20, 21 (+1 timed) and 40 discussions, pinned and unread ones,
// HTML and attachment stress, the announcement wording the backend looks for, a reply tree
// six deep with a deleted post, and the other forum types.

namespace tdseed;

defined('MOODLE_INTERNAL') || die();

final class forums extends area {
    private int $count = 0;

    public function seed(): string {
        $this->ds_news();
        $this->ds_general();
        $this->ds_other_types();
        $this->news('COLIST', 20, 0);
        $this->news('ML', 40, 25);
        $this->ml_second_news();
        $this->forum_news('PRIV'); // An empty news forum: no Announcements row.
        foreach (['SH-EMPTY', 'SH-MISC', 'SH-NOPREFIX', 'SH-BADPREFIX', 'SH-LOWER', 'SH-FULLWIDTH'] as $course) {
            $this->news($course, 1, 0);
        }
        $this->mark_mailed();
        return count($this->s->forums) . " forums, {$this->count} discussions";
    }

    /** DS news: 22 discussions, 21 visible to main now (one is timed to show in 3 days). */
    private function ds_news(): void {
        $s = $this->s;
        $forum = $this->forum_news('DS');
        $wed = new \DateTime('@' . $s->taipei('next wednesday'));
        $wed->setTimezone(new \DateTimeZone(term::TZ));
        $md = $wed->format('n/j');
        $html = '<table border="1"><tr><th>週次</th><th>內容</th></tr><tr><td>1</td><td>Intro &amp; 簡介</td></tr></table>'
            . '<p><iframe width="320" height="180" src="https://www.youtube.com/embed/dQw4w9WgXcQ"></iframe></p>'
            . '<p><img alt="red dot" src="data:image/png;base64,' . base64_encode(files::png(8, 8, '', [255, 0, 0])) . '"></p>'
            . '<script>alert("seed")</script><p>After the script 腳本之後.</p>'
            . '<p><a href="/course/view.php?id=1">relative link</a></p>';
        $list = [
            ['[置頂] 期末考範圍 Final exam scope', '<p>Chapters 1-8. 第一到八章。</p>', ['pinned' => FORUM_DISCUSSION_PINNED]],
            ['[Pinned] Office hours 助教時間', '<p>Tue 14:00-16:00, RB-508.</p>', ['pinned' => FORUM_DISCUSSION_PINNED]],
            ["下週三($md)停課 補課另行通知", "<p>下週三($md)停課，補課時間另行通知。</p>", []],
            ["Class cancelled next Wednesday ($md)", '<p>No class next Wednesday. The make-up class will be announced.</p>', []],
            ['講義與附件 Handouts (3 files)', '<p>Three attachments: a PDF, an empty file and a Chinese name.</p>',
                ['files' => ['handout.pdf' => null, 'empty.txt' => '', '中文 檔名 🐯.pdf' => null]]],
            ['數學公式 LaTeX test', '<p>Inline \( \frac{a}{b} \) and display $$x^2$$ 公式。</p>', []],
            ['HTML stress 表格 iframe script', $html, []],
            ['Q&amp;A &lt;b&gt;', '<p>The subject has entities: Q&amp;amp;A &amp;lt;b&amp;gt;.</p>', []],
            ['Empty message 空白內容', '<p></p>', []],
            ['Timed post 定時公告 (visible in 3 days)', '<p>Display period starts in 3 days.</p>',
                ['timestart' => $s->days(3)]],
            ['Group A only 甲組公告', '<p>Posted to 甲組 Group A; main is not in it.</p>', ['groupid' => $s->groups['ds-a']]],
            ['🐯🦆 Emoji subject 表情 👨‍👩‍👧 🇹🇼', '<p>Emoji 🐯🦆 and a ZWJ family 👨‍👩‍👧.</p>', []],
            [\core_text::substr('Long subject 很長的標題 ' . str_repeat('長標題', 90), 0, 255), '<p>255 characters, the column limit.</p>', []],
            ['Inline image 內嵌圖片', '<p><img src="@@PLUGINFILE@@/photo.png" alt="photo 照片"></p>',
                ['inline' => ['photo.png' => files::png(120, 80, 'photo')]]],
        ];
        for ($week = count($list) + 1; $week <= 22; $week++) {
            $list[] = ["Week $week announcement 第{$week}週公告", "<p>Week $week reminder 提醒.</p>", []];
        }
        $read = [];
        foreach ($list as $i => [$subject, $message, $extra]) {
            $created = $s->at(-(count($list) - $i) * 9 * HOURSECS);
            $discussion = $this->discussion($forum, 'teacher', $subject, $message, $extra + ['timecreated' => $created]);
            if ($i % 2 === 0) {
                $read[] = $discussion->firstpost;
            }
            $this->s->discussions['DS-news-' . ($i + 1)] = (int) $discussion->id;
        }
        forum_tp_mark_posts_read($s->user('main'), $read);
        $s->facts['DS-news-total'] = count($list);
        // The check's expectations hold until the timed post opens (check::MAX_AGE).
        $s->facts['stale'] = $s->days(3);
        $s->facts['DS-news-read'] = count($read);
    }

    /** DS General: one discussion with replies 1-6 deep, siblings, a second root, a deleted post and an edit. */
    private function ds_general(): void {
        $s = $this->s;
        $forum = $this->forum('DS-general', 'DS', 'general', '討論區 General');
        $t = $s->days(-3);
        $d = $this->discussion($forum, 'teacher', 'Reply depth test 回覆深度測試',
            '<p>Reply chain 1-6 deep, siblings, a second root and a deleted post.</p>', ['timecreated' => $t]);
        $this->s->discussions['DS-general'] = (int) $d->id;
        $parent = $d->firstpost;
        $authors = ['main', 'teacher', 'main', 'teacher', 'suffix', 'teacher'];
        foreach ($authors as $i => $author) {
            $depth = $i + 1;
            $parent = $this->reply($d, $parent, $author, "Re: depth $depth 第{$depth}層",
                "<p>Depth $depth reply 回覆.</p>", $t + $depth * HOURSECS)->id;
        }
        $sibling = $this->reply($d, $d->firstpost, 'suffix', 'Sibling with attachments 附件',
            '<p>A sibling of the depth 1 reply, with two attachments.</p>', $t + 7 * HOURSECS,
            ['files' => ['notes.pdf' => null, 'figure.png' => files::png(100, 60, 'figure')]]);
        $edited = $this->reply($d, $sibling->id, 'main', 'Edited reply 已編輯',
            '<p>Edited a day after posting 發文一天後編輯.</p>', $t + 8 * HOURSECS);
        global $DB;
        $DB->set_field('forum_posts', 'modified', $t + DAYSECS + 8 * HOURSECS, ['id' => $edited->id]);
        // Deleted with replies left: Moodle blanks it and sets deleted = 1 (as a privacy delete does).
        $deleted = $this->reply($d, $d->firstpost, 'emoji', '', '', $t + 9 * HOURSECS, ['deleted' => 1,
            'messageformat' => FORMAT_PLAIN]);
        $child = $this->reply($d, $deleted->id, 'main', 'Reply to a deleted post 回覆已刪除', '<p>Still here.</p>',
            $t + 10 * HOURSECS);
        $this->reply($d, $child->id, 'teacher', 'Re: reply to a deleted post', '<p>Also still here.</p>', $t + 11 * HOURSECS);
        $this->reply($d, 0, 'suffix', 'Second root post 第二個根 (parent 0)', '<p>parent = 0 in the same discussion.</p>',
            $t + 12 * HOURSECS);
    }

    /** DS: Q&A, each-user, single simple discussion, an empty forum and a general one named like news. */
    private function ds_other_types(): void {
        global $DB;
        $s = $this->s;
        $qanda = $this->forum('DS-qanda', 'DS', 'qanda', '問與答 Q&A forum');
        $q = $this->discussion($qanda, 'teacher', 'What is a heap? 什麼是堆積?', '<p>Answer before you see the others.</p>',
            ['timecreated' => $s->days(-2)]);
        $this->reply($q, $q->firstpost, 'suffix', 'Re: What is a heap?', '<p>A tree with the heap property.</p>',
            $s->days(-1));
        $each = $this->forum('DS-eachuser', 'DS', 'eachuser', '每人一題 Each person posts one discussion');
        $this->discussion($each, 'suffix', 'My topic 我的題目', '<p>One discussion per person.</p>',
            ['timecreated' => $s->days(-2)]);
        $single = $this->forum('DS-single', 'DS', 'single', '單一討論 Single simple discussion');
        // Moodle makes the single discussion as the acting user (admin); make the teacher its author.
        $discussion = $DB->get_record('forum_discussions', ['forum' => $single->id], '*', MUST_EXIST);
        $DB->set_field('forum_discussions', 'userid', $s->user('teacher')->id, ['id' => $discussion->id]);
        $DB->set_field('forum_posts', 'userid', $s->user('teacher')->id, ['discussion' => $discussion->id]);
        $this->count++;
        $this->forum('DS-empty', 'DS', 'general', '空的討論區 Empty forum');
        $news = $this->forum('DS-newslike', 'DS', 'general', '公告');
        $this->discussion($news, 'teacher', 'A general forum named 公告', '<p>Type general, named like news.</p>',
            ['timecreated' => $s->days(-1)]);
    }

    /** $count news discussions by the teacher, $pinned of them pinned, an hour apart. */
    private function news(string $course, int $count, int $pinned): void {
        $forum = $this->forum_news($course);
        for ($i = 1; $i <= $count; $i++) {
            $this->discussion($forum, 'teacher', "$course announcement $i 公告 $i", "<p>$course announcement $i.</p>", [
                'timecreated' => $this->s->at(-($count - $i + 1) * HOURSECS),
                'pinned' => $i <= $pinned ? FORUM_DISCUSSION_PINNED : FORUM_DISCUSSION_UNPINNED,
            ]);
        }
    }

    /** ML: a second news forum (the backend takes the one with the lowest id). */
    private function ml_second_news(): void {
        $forum = $this->forum('ML-news2', 'ML', 'news', '公告 Second news forum');
        $this->discussion($forum, 'teacher', 'In the second news forum 第二個公告區', '<p>Only one discussion.</p>',
            ['timecreated' => $this->s->days(-1)]);
    }

    /** The course's news forum (made the way Moodle makes it, in section 0). */
    private function forum_news(string $course): \stdClass {
        return $this->s->forums["$course-news"] = self::news_forum($this->s->course($course)->id);
    }

    /**
     * forum_get_course_forum() makes the forum and its course module but not the module context,
     * which the forum web service functions need ("Unable to find forum"); a page view would make it.
     */
    public static function news_forum(int $courseid): \stdClass {
        $forum = forum_get_course_forum($courseid, 'news');
        $cm = get_coursemodule_from_instance('forum', $forum->id, $courseid, false, MUST_EXIST);
        \context_module::instance($cm->id);
        return $forum;
    }

    private function forum(string $key, string $course, string $type, string $name): \stdClass {
        return $this->s->forums[$key] = $this->s->gen->create_module('forum', [
            'course' => $this->s->course($course)->id, 'type' => $type, 'name' => $name,
            'intro' => '<p>' . s($name) . '</p>', 'introformat' => FORMAT_HTML, 'section' => 0,
        ]);
    }

    /** A discussion; $extra may hold 'files' (attachments) and 'inline' (files for @@PLUGINFILE@@). */
    private function discussion(\stdClass $forum, string $userkey, string $subject, string $message, array $extra = []): \stdClass {
        global $DB;
        $files = $extra['files'] ?? [];
        $inline = $extra['inline'] ?? [];
        unset($extra['files'], $extra['inline']);
        $record = $this->s->gen->get_plugin_generator('mod_forum')->create_discussion($extra + [
            'course' => $forum->course, 'forum' => $forum->id, 'userid' => $this->s->user($userkey)->id,
            'name' => $subject, 'subject' => $subject, 'message' => $message, 'messageformat' => FORMAT_HTML,
        ]);
        $record->firstpost = (int) $DB->get_field('forum_discussions', 'firstpost', ['id' => $record->id]);
        $this->attach($forum, $record->firstpost, $files, $inline);
        $this->count++;
        return $record;
    }

    private function reply(\stdClass $discussion, int $parent, string $userkey, string $subject, string $message,
            int $time, array $extra = []): \stdClass {
        $files = $extra['files'] ?? [];
        unset($extra['files']);
        $post = $this->s->gen->get_plugin_generator('mod_forum')->create_post($extra + [
            'discussion' => $discussion->id, 'parent' => $parent, 'userid' => $this->s->user($userkey)->id,
            'subject' => $subject, 'message' => $message, 'messageformat' => FORMAT_HTML,
            'created' => $time, 'modified' => $time,
        ]);
        if ($files) {
            $this->attach($this->forum_of($discussion), $post->id, $files, []);
        }
        return $post;
    }

    private function forum_of(\stdClass $discussion): \stdClass {
        global $DB;
        return $DB->get_record('forum', ['id' => $discussion->forum], '*', MUST_EXIST);
    }

    private function attach(\stdClass $forum, int $postid, array $files, array $inline): void {
        global $DB;
        if (!$files && !$inline) {
            return;
        }
        $cm = get_coursemodule_from_instance('forum', $forum->id, $forum->course, false, MUST_EXIST);
        $context = \context_module::instance($cm->id)->id;
        foreach ($files as $name => $content) {
            files::put($context, 'mod_forum', 'attachment', $postid, "/$name", $content);
        }
        foreach ($inline as $name => $content) {
            files::put($context, 'mod_forum', 'post', $postid, "/$name", $content);
        }
        if ($files) {
            $DB->set_field('forum_posts', 'attachment', 1, ['id' => $postid]);
        }
    }

    /** Marks every seed post as mailed, so ./moodle cron sends no forum mail for them. */
    private function mark_mailed(): void {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal(array_map(fn($c) => $c->id, $this->s->courses));
        $DB->execute("UPDATE {forum_posts} SET mailed = 1
                       WHERE discussion IN (SELECT id FROM {forum_discussions} WHERE course $in)", $params);
    }
}
