<?php
// Course contents (materials): DS gets resources of every file type, folders, URLs with good
// and bad schemes, activities the apps don't show, a hidden section, a date-restricted
// module and odd section names. PRIV gets dated section names for the current-week logic.

namespace tdseed;

defined('MOODLE_INTERNAL') || die();

final class contents extends area {
    private int $modules = 0;

    public function seed(): string {
        $this->ds();
        $this->priv();
        return "{$this->modules} modules";
    }

    private function ds(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $s = $this->s;
        $ds = $s->course('DS');

        // Section 0 (no name): the syllabus, next to the forums.
        $this->resource('syllabus', 0, 'Syllabus 課程大綱', ['/Syllabus 課程大綱.pdf' => null]);

        // Section 1: office documents and archives.
        $this->name_section(1, 'Week &amp; Review');
        foreach (['pdf', 'pptx', 'xlsx', 'docx', 'zip', '7z', 'csv', 'md', 'txt'] as $ext) {
            $this->resource("file-$ext", 1, strtoupper($ext) . " file 檔案 .$ext", ["/lecture-01.$ext" => null]);
        }

        // Section 2: media and odd files.
        foreach (['mp4', 'mov', 'mp3', 'heic', 'svg', 'html'] as $ext) {
            $this->resource("file-$ext", 2, strtoupper($ext) . " file 檔案 .$ext", ["/media-02.$ext" => null]);
        }
        $this->resource('file-noext', 2, 'No extension 無副檔名', ['/README' => null]);
        $this->resource('file-unknown', 2, 'Unknown type 未知類型 .xyz', ['/data.xyz' => null]);
        $this->resource('two-files', 2, 'Two files (only the first shows) 兩個檔案',
            ['/main-file.pdf' => null, '/second-file.pdf' => null]);
        $empty = $this->resource('no-file', 2, 'File removed 檔案已移除', ['/gone.pdf' => null]);
        get_file_storage()->delete_area_files(\context_module::instance($empty->cmid)->id, 'mod_resource', 'content');
        $this->resource('odd-name', 2, '🐯 Résumé &amp; <b>notes</b> 很長的資源名稱 ' . str_repeat('長', 40),
            ['/🐯 résumé & notes 筆記.pdf' => null]);

        // Section 3: folders and URLs.
        $folder = ['/week1/notes.pdf' => null, '/week2/notes.pdf' => null];
        for ($i = 3; $i <= 30; $i++) {
            $folder[sprintf('/handout-%02d.pdf', $i)] = null;
        }
        $this->module('folder', 'folder-30', 3, ['name' => 'Folder, 30 files 資料夾', 'files' => files::draft($folder)]);
        $this->module('folder', 'folder-empty', 3, ['name' => 'Empty folder 空資料夾', 'files' => files::draft([])]);
        $urls = [
            'url-utf8' => ['https://example.com/路徑?q=測試', 'URL with UTF-8 中文網址'],
            'url-http' => ['http://example.com', 'Plain http URL'],
            'url-ftp' => ['ftp://example.com/file', 'FTP URL (Moodle keeps it; the apps drop it)'],
            'url-mailto' => ['mailto:x@example.com', 'mailto URL (dropped)'],
            'url-js' => ['javascript:alert(1)', 'javascript URL (dropped)'],
            'url-youtube' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'YouTube video'],
            'url-long' => ['https://example.com/long?q=' . str_repeat('x', 574), 'URL of 600 characters'],
        ];
        foreach ($urls as $key => [$url, $name]) {
            $this->module('url', $key, 3, ['name' => $name, 'externalurl' => $url]);
        }

        // Section 4: only activities the apps leave out, so the section vanishes in the apps.
        $this->unsupported(4);

        // Section 5: hidden from students, with a file.
        $this->resource('hidden-section-file', 5, 'In a hidden section 隱藏區段', ['/hidden-section.pdf' => null]);
        set_section_visible($ds->id, 5, 0);

        // Section 6: a date-restricted file (greyed out), a hidden file and a label next to a visible file.
        $this->resource('restricted', 6, 'Restricted until next week 限制存取', ['/restricted.pdf' => null], [
            'availability' => json_encode(['op' => '&', 'c' => [['type' => 'date', 'd' => '>=', 't' => $s->days(7)]],
                'showc' => [true]]),
        ]);
        $this->resource('hidden-file', 6, 'Hidden from students 隱藏檔案', ['/hidden.pdf' => null], ['visible' => 0]);
        $this->resource('visible-file', 6, 'Visible file 可見檔案', ['/visible.pdf' => null]);
        $this->module('label', 'label-mixed', 6, ['intro' => '<p>A label among files 標籤.</p>']);

        // Section 7: the longest name the column takes (255 characters).
        $this->name_section(7, \core_text::substr('很長的區段名稱 Long section name ' . str_repeat('長區段', 90), 0, 255));
        $this->resource('long-section-file', 7, 'In the long-named section', ['/long-section.pdf' => null]);
    }

    /** One of each activity the apps don't list as materials. */
    private function unsupported(int $section): void {
        $s = $this->s;
        $ds = $s->course('DS');
        $this->module('label', 'label', $section, ['intro' => '<p>Label 標籤 <b>text</b> 🐯</p>']);
        $this->module('page', 'page', $section, ['name' => 'Page 頁面', 'content' => '<p>A page 頁面內容.</p>']);
        $book = $this->module('book', 'book', $section, ['name' => 'Book 書本']);
        $s->gen->get_plugin_generator('mod_book')->create_chapter(['bookid' => $book->id, 'title' => 'Chapter 1 第一章',
            'content' => '<p>Chapter text.</p>']);
        $quiz = $this->module('quiz', 'quiz', $section, ['name' => 'Quiz 1 測驗', 'timeopen' => $s->days(1),
            'timeclose' => $s->days(8), 'grade' => 10, 'sumgrades' => 1]);
        // A true/false question, saved the way the question form does (the question generator needs PHPUnit).
        $category = $s->gen->get_plugin_generator('core_question')->create_question_category([
            'contextid' => \context_course::instance($ds->id)->id]);
        $editor = fn(string $text) => ['text' => $text, 'format' => FORMAT_HTML];
        $question = \question_bank::get_qtype('truefalse')->save_question(
            (object) ['category' => $category->id, 'qtype' => 'truefalse'],
            (object) [
                'category' => $category->id, 'name' => 'Heap property 堆積性質', 'defaultmark' => 1, 'penalty' => 1,
                'questiontext' => $editor('<p>A max-heap keeps the largest key at the root.</p>'),
                'generalfeedback' => $editor(''), 'correctanswer' => '1',
                'feedbacktrue' => $editor(''), 'feedbackfalse' => $editor(''),
                'status' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
            ]
        );
        quiz_add_quiz_question($question->id, $quiz, 0, 1);
        $this->module('choice', 'choice', $section, ['name' => 'Choice 投票', 'option' => ['週二 Tue', '週四 Thu']]);
        $this->module('glossary', 'glossary', $section, ['name' => 'Glossary 詞彙表']);
    }

    /** PRIV (topics format): dated and undated section names, a decoy "Quiz 1/2" and a New Year span. */
    private function priv(): void {
        $course = $this->s->course('PRIV');
        $monday = term::first_monday($this->s->cur);
        $range = function (int $week, string $sep = '/') use ($monday): string {
            $start = $monday + ($week - 1) * WEEKSECS;
            return userdate($start, "%m$sep%d", term::TZ, false) . ' - '
                . userdate($start + 6 * DAYSECS, "%m$sep%d", term::TZ, false);
        };
        $trim = fn(string $date) => preg_replace('~(^|[ /／-])0~u', '$1', $date);
        for ($week = 1; $week <= 18; $week++) {
            switch ($week) {
                case 1:
                    $name = '第1週 ' . $trim($range(1));
                    break;
                case 3:
                    $name = '第3週';
                    break;
                case 4:
                    $name = 'Quiz 1/2';
                    break;
                case 5:
                    $start = $monday + 4 * WEEKSECS;
                    $name = '第5週 ' . userdate($start, '%m月%d日', term::TZ, false);
                    $name = preg_replace('~(^|週 )0~u', '$1', $name);
                    $name = str_replace('月0', '月', $name);
                    break;
                case 6:
                    $name = $trim($range(6, '／'));
                    break;
                case 18:
                    $name = '期末考 Final exam';
                    break;
                default:
                    $name = $trim($range($week));
            }
            $this->name_section($week, $name, $course);
            $this->resource("priv-week-$week", $week, "Week $week slides 投影片", ["/week-$week.pdf" => null], [], 'PRIV');
        }
    }

    private function name_section(int $section, string $name, ?\stdClass $course = null): void {
        $course = $course ?? $this->s->course('DS');
        $info = get_fast_modinfo($course)->get_section_info($section);
        course_update_section($course, $info, ['name' => $name]);
    }

    private function resource(string $key, int $section, string $name, array $files, array $extra = [],
            string $course = 'DS'): \stdClass {
        return $this->module('resource', $key, $section, $extra + ['name' => $name, 'files' => files::draft($files)], $course);
    }

    private function module(string $type, string $key, int $section, array $record, string $course = 'DS'): \stdClass {
        $module = $this->s->gen->create_module($type, $record + [
            'course' => $this->s->course($course)->id,
            'section' => $section,
            'intro' => ' ', // Not empty, or the generator writes "Test <type> N".
            'introformat' => FORMAT_HTML,
        ]);
        $this->s->cms[$key] = (int) $module->cmid;
        $this->modules++;
        return $module;
    }
}
