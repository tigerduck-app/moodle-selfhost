<?php
// Grades: DS gets manual items for each formatting branch (decimals, zero, extra credit,
// negative, hidden, hidden until, ungraded, a category, a scale, HTML feedback); other courses
// get one item each under their display type (Letter, Percentage, Real (Percentage)).

namespace tdseed;

defined('MOODLE_INTERNAL') || die();

final class grades extends area {
    public function seed(): string {
        $s = $this->s;

        $ds = $s->course('DS')->id;
        $scale = $s->gen->create_scale(['courseid' => $ds, 'name' => '優良可 Scale', 'scale' => '可,良,優']);
        $labs = $s->gen->create_grade_category(['courseid' => $ds, 'fullname' => 'Labs 實驗']);
        $items = [
            'midterm' => [['itemname' => '期中考 Midterm', 'grademax' => 100], 85.5,
                '<p>做得好 <b>Good</b>. See <a href="https://example.com/midterm">the answers</a>.</p>'],
            'quiz0' => [['itemname' => 'Quiz 0', 'grademax' => 10], 0, ''],
            'extra' => [['itemname' => 'Extra credit 加分', 'grademax' => 10, 'aggregationcoef' => 1], 5, ''],
            'penalty' => [['itemname' => 'Penalty', 'grademin' => -10, 'grademax' => 0], -3.5,
                '<p>Late penalty 遲交扣分.</p>'],
            'hidden' => [['itemname' => 'Hidden item', 'grademax' => 100, 'hidden' => 1], 70, ''],
            'hiddenuntil' => [['itemname' => 'Hidden until', 'grademax' => 100, 'hidden' => $s->days(7)], 75, ''],
            'ungraded' => [['itemname' => 'Ungraded', 'grademax' => 100], null, ''],
            'lab1' => [['itemname' => 'Lab 1', 'grademax' => 10, 'categoryid' => $labs->id], 9, ''],
            'lab2' => [['itemname' => 'Lab 2', 'grademax' => 10, 'categoryid' => $labs->id], 7.5, ''],
            'scale' => [['itemname' => 'Participation 參與 (scale)', 'scaleid' => $scale->id], 3, ''],
            'entities' => [['itemname' => 'Q&amp;A &lt;b&gt;bonus&lt;/b&gt; 🐯', 'grademax' => 20], 18.25, ''],
        ];
        foreach ($items as $key => [$fields, $grade, $feedback]) {
            $this->item("DS-$key", $ds, $fields, $grade, $feedback);
        }

        $this->item('PRIV-quiz', $s->course('PRIV')->id, ['itemname' => 'Quiz 1 小考', 'grademax' => 100], 95, '');
        $this->item('COLIST-proposal', $s->course('COLIST')->id, ['itemname' => 'Project proposal 提案', 'grademax' => 100],
            92, '');
        $this->item('ML-hw1', $s->course('ML')->id, ['itemname' => 'HW 1', 'grademax' => 100], 88.25, '');
        $this->item('PE-attendance', $s->course('PE')->id, ['itemname' => 'Attendance 出席', 'grademax' => 100], 90, '');

        // DS: show the course total without its hidden items. Moodle's default hides a total that
        // contains hidden items from students ("-"), and DS has two.
        grade_set_setting($ds, 'report_user_showtotalsifcontainhidden', GRADE_REPORT_SHOW_TOTAL_IF_CONTAINS_HIDDEN);

        // Course display types (the gradebook's "Grade display type" course setting).
        grade_set_setting($s->course('PRIV')->id, 'displaytype', GRADE_DISPLAY_TYPE_LETTER);
        grade_set_setting($s->course('COLIST')->id, 'displaytype', GRADE_DISPLAY_TYPE_PERCENTAGE);
        grade_set_setting($s->course('ML')->id, 'displaytype', GRADE_DISPLAY_TYPE_REAL_PERCENTAGE);

        foreach (['DS', 'PRIV', 'COLIST', 'ML', 'PE', 'DS-OLD'] as $course) {
            grade_regrade_final_grades($s->course($course)->id);
        }
        return count($s->items) . ' grade items';
    }

    /** A manual grade item with main's grade (null: not graded) and feedback. */
    private function item(string $key, int $courseid, array $fields, ?float $grade, string $feedback): void {
        $record = $this->s->gen->create_grade_item($fields + ['courseid' => $courseid, 'itemtype' => 'manual']);
        $item = \grade_item::fetch(['id' => $record->id]);
        if ($grade !== null) {
            $item->update_final_grade($this->s->user('main')->id, $grade, 'tdseed', $feedback ?: false, FORMAT_HTML,
                $this->s->user('teacher')->id);
        }
        $this->s->items[$key] = (int) $item->id;
    }
}
