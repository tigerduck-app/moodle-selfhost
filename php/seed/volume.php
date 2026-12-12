<?php
// --volume: heavy data for paging and size limits. 100 extra courses over 8 terms (main in
// all), 300 assignments over 12 of them, a news forum with 1000 discussions, a course with
// 200 members, a folder with 300 files and two files over the apps' 100 MiB download cap.

namespace tdseed;

defined('MOODLE_INTERNAL') || die();

final class volume extends area {
    const COURSES = 100;
    const ASSIGNMENT_COURSES = 12;
    const ASSIGNMENTS_PER_COURSE = 25;
    const DISCUSSIONS = 1000;
    const MEMBERS = 200;
    const FOLDER_FILES = 300;
    const BIG_FILES_MIB = [101, 150];

    public function seed(): string {
        $courses = $this->courses();
        $assignments = $this->assignments($courses);
        $this->discussions($courses[0]);
        $this->members($courses[1]);
        $this->folder($courses[2]);
        $this->big_files($courses[3]);
        return count($courses) . " courses, $assignments assignments, " . self::DISCUSSIONS . ' discussions, '
            . self::MEMBERS . ' members, ' . self::FOLDER_FILES . '-file folder, files of '
            . implode(' and ', self::BIG_FILES_MIB) . ' MiB';
    }

    /** @return \stdClass[] the volume courses, main enrolled as a student in each */
    private function courses(): array {
        $courses = [];
        foreach (self::plan($this->s->cur) as $i => [$term, $number]) {
            $course = $this->s->gen->create_course([
                'category' => $this->s->categories['volume'],
                'idnumber' => $term . $number,
                'shortname' => "$number-$term",
                'fullname' => term::label($term) . " $number 大量課程 Volume course $i",
                'startdate' => term::start($term),
                'enddate' => term::start($term) + 20 * WEEKSECS,
                'numsections' => 1,
                'summary' => '',
                'summaryformat' => FORMAT_HTML,
            ]);
            $this->s->made('course', $course->id);
            $this->s->gen->enrol_user($this->s->user('main')->id, $course->id, $this->s->roles['student']);
            $this->s->courses["VOL$i"] = $course;
            $courses[] = $course;
        }
        return $courses;
    }

    /** @return array[] course number => [term, number]: 100 courses over this term, the next and 6 before */
    private static function plan(string $cur): array {
        $terms = [$cur, term::next($cur)];
        $code = $cur;
        for ($i = 0; $i < 6; $i++) {
            $terms[] = $code = term::prev($code);
        }
        $plan = [];
        for ($i = 1; $i <= self::COURSES; $i++) {
            $plan[$i] = [$terms[$i % count($terms)], sprintf('VL%07d', 1000000 + $i)];
        }
        return $plan;
    }

    /** @return array[] [shortname, idnumber] of every volume course, for the seed's preflight */
    public static function identities(string $cur): array {
        return array_values(array_map(fn($p) => ["{$p[1]}-{$p[0]}", $p[0] . $p[1]], self::plan($cur)));
    }

    private function assignments(array $courses): int {
        $count = 0;
        foreach (array_slice($courses, 0, self::ASSIGNMENT_COURSES) as $c => $course) {
            for ($i = 1; $i <= self::ASSIGNMENTS_PER_COURSE; $i++) {
                $this->s->gen->create_module('assign', [
                    'course' => $course->id,
                    'name' => sprintf('Volume HW %d-%02d 大量作業', $c + 1, $i),
                    'intro' => ' ',
                    'introformat' => FORMAT_HTML,
                    'duedate' => $this->s->days(-15 + ($c * self::ASSIGNMENTS_PER_COURSE + $i) % 60),
                    'assignsubmission_onlinetext_enabled' => 1,
                    'submissiondrafts' => 0,
                    'sendstudentnotifications' => 0,
                    'section' => 1,
                ]);
                $count++;
            }
        }
        return $count;
    }

    /** A news forum with 1000 discussions (50 pages of 20), written straight to the tables for speed. */
    private function discussions(\stdClass $course): void {
        global $DB;
        $forum = forums::news_forum($course->id);
        $this->s->forums['VOL-news'] = $forum;
        $teacher = $this->s->user('teacher')->id;
        $transaction = $DB->start_delegated_transaction();
        for ($i = 1; $i <= self::DISCUSSIONS; $i++) {
            $time = $this->s->at(-(self::DISCUSSIONS - $i + 1) * 10 * MINSECS);
            $discussion = $DB->insert_record('forum_discussions', [
                'course' => $course->id, 'forum' => $forum->id, 'name' => "Volume announcement $i 公告",
                'firstpost' => 0, 'userid' => $teacher, 'groupid' => -1, 'assessed' => 0,
                'timemodified' => $time, 'usermodified' => $teacher, 'timestart' => 0, 'timeend' => 0, 'pinned' => 0,
            ]);
            $post = $DB->insert_record('forum_posts', [
                'discussion' => $discussion, 'parent' => 0, 'userid' => $teacher, 'created' => $time, 'modified' => $time,
                'mailed' => 1, 'subject' => "Volume announcement $i 公告", 'message' => "<p>Announcement $i.</p>",
                'messageformat' => FORMAT_HTML, 'messagetrust' => 0, 'attachment' => '', 'totalscore' => 0,
                'mailnow' => 0, 'deleted' => 0, 'privatereplyto' => 0, 'wordcount' => 2, 'charcount' => 15,
            ]);
            $DB->set_field('forum_discussions', 'firstpost', $post, ['id' => $discussion]);
        }
        $transaction->allow_commit();
    }

    /** 200 students vol0001-vol0200 in one course (seed email domain, so cleanup finds them). */
    private function members(\stdClass $course): void {
        global $DB;
        $hash = $DB->get_field('user', 'password', ['id' => $this->s->user('main')->id]);
        for ($i = 1; $i <= self::MEMBERS; $i++) {
            $username = sprintf('vol%04d', $i);
            $user = $this->s->gen->create_user([
                'username' => $username, 'email' => marker::email($username), 'auth' => 'manual',
                'firstname' => sprintf('B1130%04d @', $i), 'lastname' => "大量學生 $i",
                'idnumber' => sprintf('B1130%04d', $i), 'firstnamephonetic' => '', 'lastnamephonetic' => '',
                'middlename' => '', 'alternatename' => '',
            ]);
            $this->s->made('user', $user->id);
            $DB->set_field('user', 'password', $hash, ['id' => $user->id]);
            $this->s->gen->enrol_user($user->id, $course->id, $this->s->roles['student']);
        }
    }

    private function folder(\stdClass $course): void {
        $files = [];
        for ($i = 1; $i <= self::FOLDER_FILES; $i++) {
            $files[sprintf('/part-%02d/file-%03d.txt', intdiv($i - 1, 50) + 1, $i)] = "Volume file $i\n";
        }
        $folder = $this->s->gen->create_module('folder', ['course' => $course->id, 'section' => 1,
            'name' => 'Folder with 300 files 大量檔案', 'intro' => ' ', 'files' => files::draft($files)]);
        $this->s->cms['VOL-folder'] = (int) $folder->cmid;
    }

    /** Files over the apps' 100 MiB download cap, made on the fly (never in git). */
    private function big_files(\stdClass $course): void {
        global $USER;
        $fs = get_file_storage();
        $context = \context_user::instance($USER->id)->id;
        foreach (self::BIG_FILES_MIB as $mib) {
            $path = make_request_directory() . "/big-$mib.bin";
            $handle = fopen($path, 'wb');
            $chunk = str_repeat("TigerDuck seed $mib MiB ", 43691); // About 1 MiB per write.
            for ($written = 0; $written < $mib * 1048576; $written += strlen($chunk)) {
                fwrite($handle, substr($chunk, 0, min(strlen($chunk), $mib * 1048576 - $written)));
            }
            fclose($handle);
            $draft = file_get_unused_draft_itemid();
            $fs->create_file_from_pathname(['contextid' => $context, 'component' => 'user', 'filearea' => 'draft',
                'itemid' => $draft, 'filepath' => '/', 'filename' => "big-$mib-MiB.bin", 'author' => marker::AUTHOR], $path);
            $resource = $this->s->gen->create_module('resource', ['course' => $course->id, 'section' => 1,
                'name' => "$mib MiB file 大檔案", 'intro' => ' ', 'files' => $draft]);
            $fs->delete_area_files($context, 'user', 'draft', $draft);
            @unlink($path);
            $this->s->cms["VOL-big-$mib"] = (int) $resource->cmid;
        }
    }
}
