<?php
// Categories, courses and enrolments: this term's courses (DS, PRIV, COLIST, ...), course
// shells with odd ID numbers, other terms, and enrolments in each lifecycle state.

namespace tdseed;

defined('MOODLE_INTERNAL') || die();

final class courses extends area {
    public function seed(): string {
        global $CFG;
        require_once($CFG->dirroot . '/group/lib.php');
        $this->categories();
        foreach (self::definitions($this->s->cur, $this->s->now) as $key => $def) {
            $this->create($key, $def);
        }
        $this->groups();
        $this->special();
        return count($this->s->courses) . ' courses in ' . count($this->s->categories) . ' categories';
    }

    private function categories(): void {
        $root = $this->category('root', 'TigerDuck seed', marker::CATEGORY, 0,
            '<p>Test data from <code>./moodle seed</code>. Re-seeding replaces it.</p>');
        $children = [];
        foreach (array_merge([$this->s->cur], $this->s->prev, [$this->s->next]) as $code) {
            $children[$code] = term::label($code);
        }
        $children['lifecycle'] = 'Lifecycle';
        $children['shells'] = 'Shells';
        if ($this->s->volume) {
            $children['volume'] = 'Volume';
        }
        foreach ($children as $key => $name) {
            $this->category($key, $name, marker::CATEGORY . '-' . strtolower($key), $root);
        }
    }

    /**
     * A seed category. One an earlier cleanup kept (it held something the seed didn't make) is
     * reused, as its idnumber can't be taken twice, and recorded again.
     */
    private function category(string $key, string $name, string $idnumber, int $parent, string $description = ''): int {
        global $DB;
        $id = (int) $DB->get_field('course_categories', 'id', ['idnumber' => $idnumber]);
        if (!$id) {
            $id = (int) $this->s->gen->create_category(['name' => $name, 'idnumber' => $idnumber, 'parent' => $parent,
                'description' => $description])->id;
        }
        $this->s->made('category', $id);
        return $this->s->categories[$key] = $id;
    }

    /** The three terms before $cur, newest first (1151: 114H, 1142, 1141). */
    private static function previous(string $cur): array {
        $prev = [term::prev($cur)];
        $prev[] = term::prev($prev[0]);
        $prev[] = term::prev($prev[1]);
        return $prev;
    }

    /** The previous fall or spring term (retaken course). */
    private static function prev_regular(string $cur): string {
        foreach (self::previous($cur) as $code) {
            if ($code[3] !== 'H') {
                return $code;
            }
        }
        return self::previous($cur)[0];
    }

    /** The latest summer term, this one included. */
    private static function summer(string $cur): string {
        foreach (array_merge([$cur], self::previous($cur)) as $code) {
            if ($code[3] === 'H') {
                return $code;
            }
        }
        return self::previous($cur)[0];
    }

    /**
     * Every course's shortname and idnumber for a seed of term $cur (the volume courses too),
     * for the preflight check before anything is removed.
     *
     * @return array[] [shortname, idnumber] pairs
     */
    public static function identities(string $cur, bool $volume): array {
        $pairs = array_map(fn($def) => [$def['shortname'], $def['idnumber']], array_values(self::definitions($cur, 0)));
        return $volume ? array_merge($pairs, volume::identities($cur)) : $pairs;
    }

    /**
     * Key => course. 'members' maps user key => role shortname, a list of roles, or an array with
     * 'roles', 'status', 'timestart', 'timeend'. $now is the seed time (dates are relative to it).
     */
    private static function definitions(string $cur, int $now): array {
        $l = term::label($cur);
        $teacher = ['teacher' => 'editingteacher'];
        $student = ['main' => 'student'] + $teacher;
        $regular = self::prev_regular($cur);
        $summer = self::summer($cur);
        $past = self::previous($cur)[2];
        $next = term::next($cur);
        $days = fn(int $n) => $now + $n * DAYSECS;
        $defs = [
            'DS' => [
                'idnumber' => "{$cur}CS3005301", 'shortname' => 'CS3005301',
                'fullname' => "{$l} CS3005301 資料結構 Data Structures",
                'format' => 'weeks', 'numsections' => 18, 'summary' => '',
                'members' => [
                    'main' => 'student', 'suffix' => 'student', 'noid' => ['manager', 'tdseed_visitor'],
                    'grad' => 'student', 'phd' => ['student', 'teacher'], 'emoji' => 'student',
                    'amp' => 'student', 'mismatch' => 'student', 'twoat' => 'student',
                    'auditor' => 'auditor_student',
                    'suspended' => ['roles' => ['student'], 'status' => ENROL_USER_SUSPENDED],
                    'ta' => 'teacher', 'teacher' => 'editingteacher', 'teammate' => 'student',
                    'disabled' => [],
                ],
            ],
            'PRIV' => [
                'idnumber' => "{$cur}CS5164701", 'shortname' => 'CS5164701',
                'fullname' => "{$l}【資工系】CS5164701 隱私資訊安全 Data Privacy and Security",
                'format' => 'topics', 'numsections' => 18,
                'summary' => "{$l}【資工系】CS5164701 隱私資訊安全 Data Privacy and Security",
                'members' => $student + ['suffix' => 'student', 'grad' => 'student'],
            ],
            'COLIST' => [
                'idnumber' => "{$cur}AS5140701", 'shortname' => 'AS5140701',
                'fullname' => "{$l}【半導體研究所】AS5140701 電腦輔助晶片系統設計 / 【資工系】CS5140701 電腦輔助晶片系統設計",
                'groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1,
                'members' => $student + ['teammate' => 'student', 'grad' => 'student', 'suffix' => 'student'],
            ],
            'ML' => [
                'idnumber' => "{$cur}CS5150701", 'shortname' => 'CS5150701',
                'fullname' => "{$l}【資工系】CS5150701 機器學習 / 【臺大】3N1010003 機器學習",
                'summary' => '<p>— 115 / 1 · 3-0-3 —</p>',
                'members' => $student + ['suffix' => 'student', 'phd' => 'student'],
            ],
            'NIGHT' => [
                'idnumber' => "{$cur}3CS3003302", 'shortname' => '3CS3003302',
                'fullname' => "{$l}【資工系(進修)】3CS3003302 離散數學",
                'summary' => "{$cur}3CS3003302",
                'members' => ['main' => 'student'],
            ],
            'VLSI' => [
                'idnumber' => "{$cur}EE5428701", 'shortname' => 'EE5428701',
                'fullname' => "{$l} EE5428701 INTRODUCTION TO VLSI CAD FPGA ASIC HTML5 SQL92 超大型積體電路",
                'summary' => '<p>本課程介紹<b>超大型積體電路</b>設計流程 🐯🦆, from RTL to GDSII. '
                    . '<a href="https://example.com/vlsi">課程網站</a></p>',
                'members' => $student,
            ],
            'ALG' => [
                'idnumber' => "{$cur}CS2001301", 'shortname' => 'CS2001301',
                'fullname' => "{$l} CS2001301 演算法 Algorithms",
                'members' => ['main' => 'teacher', 'ta' => 'student', 'suffix' => 'student'] + $teacher,
            ],
            'PE' => [
                'idnumber' => "{$cur}PE139B022", 'shortname' => 'PE139B022',
                'fullname' => "{$l} PE139B022 體育-羽球 Badminton", 'showgrades' => 0,
                'members' => $student + ['suffix' => 'student'],
            ],
            // Shells: odd ID numbers. Full names carry no course number, so only the ID number decides.
            'SH-EMPTY' => ['category' => 'shells', 'idnumber' => '', 'shortname' => 'Notices',
                'fullname' => 'Department Notices', 'startdate' => 0, 'members' => $student],
            'SH-MISC' => ['category' => 'shells', 'idnumber' => "{$cur}MISC", 'shortname' => "MISC-$cur",
                'fullname' => "{$l} 系務公告 Misc (term prefix, no course number)", 'members' => $student],
            'SH-NOPREFIX' => ['category' => 'shells', 'idnumber' => 'ABCD', 'shortname' => 'CS3005301X',
                'fullname' => '無學期代碼 No term prefix (idnumber ABCD)', 'members' => $student],
            'SH-BADPREFIX' => ['category' => 'shells', 'idnumber' => '11a1CS1001001', 'shortname' => '11a1CS1001001',
                'fullname' => '錯誤學期代碼 Bad term prefix 11a1', 'members' => $student],
            'SH-LOWER' => ['category' => 'shells', 'idnumber' => "{$cur}cs3005301", 'shortname' => "cs3005301-$cur",
                'fullname' => "{$l} 小寫課號 Lowercase course number", 'members' => $student],
            'SH-FULLWIDTH' => ['category' => 'shells',
                'idnumber' => strtr($cur, ['0' => '０', '1' => '１', '2' => '２', '3' => '３', '4' => '４',
                    '5' => '５', '6' => '６', '7' => '７', '8' => '８', '9' => '９']) . 'CS3005301',
                'shortname' => "CS3005301-fullwidth",
                'fullname' => '全形學期代碼 Fullwidth term prefix', 'members' => $student],
            // Other terms.
            'DS-OLD' => ['category' => $regular, 'term' => $regular, 'idnumber' => "{$regular}CS3005301",
                'shortname' => "CS3005301-$regular",
                'fullname' => term::label($regular) . ' CS3005301 資料結構 Data Structures (retaken)',
                'members' => $student + ['suffix' => 'student']],
            'SUMMER-LOWER' => ['category' => $summer, 'term' => $summer,
                'idnumber' => substr($summer, 0, 3) . 'hGD3115301', 'shortname' => 'GD3115301',
                'fullname' => term::label($summer) . ' GD3115301 暑修微積分 Summer Calculus', 'members' => $student],
            'SUMMER-UPPER' => ['category' => $summer, 'term' => $summer,
                'idnumber' => substr($summer, 0, 3) . 'HGD3115302', 'shortname' => 'GD3115302',
                'fullname' => term::label($summer) . ' GD3115302 暑修物理 Summer Physics', 'members' => $student],
            'PAST' => ['category' => $past, 'term' => $past, 'idnumber' => "{$past}CS1001301",
                'shortname' => "CS1001301-$past",
                'fullname' => term::label($past) . ' CS1001301 計算機概論 Introduction to Computers',
                'members' => $student],
            'NEXT-LATER' => ['category' => $next, 'term' => $next, 'idnumber' => "{$next}CS4001301",
                'shortname' => "CS4001301-$next", 'fullname' => term::label($next) . ' CS4001301 作業系統 Operating Systems',
                'members' => ['main' => ['roles' => ['student'], 'timestart' => $days(30)]] + $teacher],
            'NEXT' => ['category' => $next, 'term' => $next, 'idnumber' => "{$next}CS4002301",
                'shortname' => "CS4002301-$next",
                'fullname' => term::label($next) . ' CS4002301 計算機網路 Computer Networks', 'members' => $student],
            // Lifecycle: one enrolment state each.
            'L-HIDDEN' => ['category' => 'lifecycle', 'idnumber' => "{$cur}CS3009901", 'shortname' => 'CS3009901',
                'fullname' => "{$l} CS3009901 隱藏課程 Hidden course", 'visible' => 0, 'members' => $student],
            'L-ENDED' => ['category' => 'lifecycle', 'idnumber' => "{$cur}CS3009902", 'shortname' => 'CS3009902',
                'fullname' => "{$l} CS3009902 選課已結束 Enrolment ended",
                'members' => ['main' => ['roles' => ['student'], 'timestart' => $days(-60),
                    'timeend' => $days(-1)]] + $teacher],
            'L-SUSPENDED' => ['category' => 'lifecycle', 'idnumber' => "{$cur}CS3009903", 'shortname' => 'CS3009903',
                'fullname' => "{$l} CS3009903 停修 Suspended enrolment",
                'members' => ['main' => ['roles' => ['student'], 'status' => ENROL_USER_SUSPENDED]] + $teacher],
            'L-NOROLE' => ['category' => 'lifecycle', 'idnumber' => "{$cur}CS3009904", 'shortname' => 'CS3009904',
                'fullname' => "{$l} CS3009904 無角色 Enrolled, no role",
                'members' => ['main' => 'student'] + $teacher], // The role is removed in special().
            'L-SELF' => ['category' => 'lifecycle', 'idnumber' => "{$cur}CS3009905", 'shortname' => 'CS3009905',
                'fullname' => "{$l} CS3009905 自行選課 Self enrolment with key (not enrolled)", 'members' => $teacher],
        ];
        return $defs;
    }

    private function create(string $key, array $def): void {
        $term = $def['term'] ?? $this->s->cur;
        $start = array_key_exists('startdate', $def) ? $def['startdate'] : term::start($term);
        $record = [
            'category' => $this->s->categories[$def['category'] ?? $this->s->cur],
            'fullname' => $def['fullname'],
            'shortname' => $def['shortname'],
            'idnumber' => $def['idnumber'],
            'format' => $def['format'] ?? 'topics',
            'numsections' => $def['numsections'] ?? 3,
            'startdate' => $start,
            'enddate' => $start ? $start + 20 * WEEKSECS : 0,
            'summary' => $def['summary'] ?? '',
            'summaryformat' => FORMAT_HTML,
            'visible' => $def['visible'] ?? 1,
            'showgrades' => $def['showgrades'] ?? 1,
            'groupmode' => $def['groupmode'] ?? NOGROUPS,
            'groupmodeforce' => $def['groupmodeforce'] ?? 0,
            'newsitems' => 5,
            'lang' => '',
        ];
        $course = $this->s->gen->create_course($record);
        $this->s->made('course', $course->id);
        $this->s->courses[$key] = $course;

        foreach ($def['members'] as $userkey => $spec) {
            $this->enrol($course, $this->s->user($userkey), $spec);
        }
    }

    /** Manual enrolment with zero or more roles; extra role assignments in the course context. */
    private function enrol(\stdClass $course, \stdClass $user, $spec): void {
        if (is_string($spec)) {
            $spec = ['roles' => [$spec]];
        } else if (array_is_list($spec)) {
            $spec = ['roles' => $spec];
        }
        $roles = $spec['roles'] ?? [];
        $first = $roles ? $this->s->roles[array_shift($roles)] : 0; // 0: enrolled with no role.
        $this->s->gen->enrol_user($user->id, $course->id, $first, 'manual',
            $spec['timestart'] ?? 0, $spec['timeend'] ?? 0, $spec['status'] ?? ENROL_USER_ACTIVE);
        $context = \context_course::instance($course->id);
        foreach ($roles as $role) {
            role_assign($this->s->roles[$role], $user->id, $context->id);
        }
    }

    /** COLIST groups and groupings for the team assignments; one DS group main isn't in. */
    private function groups(): void {
        $colist = $this->s->course('COLIST');
        $names = ['g1' => '第一組 &amp; Friends', 'g2' => '第二組、測試', 'g3' => '🐯 組'];
        foreach ($names as $key => $name) {
            $this->s->groups[$key] = (int) $this->s->gen->create_group([
                'courseid' => $colist->id, 'name' => $name, 'idnumber' => "tdseed-$key",
                'description' => "<p>$name</p>",
            ])->id;
        }
        $members = ['g1' => ['main', 'teammate'], 'g2' => ['main'], 'g3' => ['suffix']];
        foreach ($members as $group => $users) {
            foreach ($users as $userkey) {
                groups_add_member($this->s->groups[$group], $this->s->user($userkey)->id);
            }
        }
        // Team A holds g1 and g3: main's only group in it is g1 (main is also in g2, outside it).
        // Team B holds g3 only: main is in none of its groups, so main submits in the default group.
        $groupings = ['teamA' => ['Team grouping A 分組A', ['g1', 'g3']], 'teamB' => ['Team grouping B 分組B', ['g3']]];
        foreach ($groupings as $key => [$name, $groups]) {
            $id = (int) $this->s->gen->create_grouping([
                'courseid' => $colist->id, 'name' => $name, 'idnumber' => "tdseed-$key",
            ])->id;
            foreach ($groups as $group) {
                groups_assign_grouping($id, $this->s->groups[$group]);
            }
            $this->s->groups[$key] = $id;
        }

        $ds = $this->s->course('DS');
        $this->s->groups['ds-a'] = (int) $this->s->gen->create_group([
            'courseid' => $ds->id, 'name' => '甲組 Group A', 'idnumber' => 'tdseed-ds-a',
        ])->id;
        foreach (['teammate', 'suffix'] as $userkey) {
            groups_add_member($this->s->groups['ds-a'], $this->s->user($userkey)->id);
        }
    }

    /** PE hides participants from students; L-NOROLE loses main's role; L-SELF gets a self enrolment with a key. */
    private function special(): void {
        $pe = \context_course::instance($this->s->course('PE')->id);
        assign_capability('moodle/course:viewparticipants', CAP_PROHIBIT, $this->s->roles['student'], $pe->id, true);
        $pe->mark_dirty();

        $norole = \context_course::instance($this->s->course('L-NOROLE')->id);
        role_unassign($this->s->roles['student'], $this->s->user('main')->id, $norole->id);

        $self = enrol_get_plugin('self');
        $self->add_instance($this->s->course('L-SELF'), [
            'status' => ENROL_INSTANCE_ENABLED,
            'name' => 'Self enrolment (key: tdseed)',
            'password' => 'tdseed',
            'customint6' => 1,
            'roleid' => $this->s->roles['student'],
        ]);
    }
}
