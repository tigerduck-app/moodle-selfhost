<?php
// Users: the main student, students whose names and ID numbers hit each branch of the apps'
// name parsers, a TA, a teacher, an auditor; the custom roles and profile fields they use.

namespace tdseed;

defined('MOODLE_INTERNAL') || die();

final class users extends area {
    /** Custom roles the seed makes once and reuses (cleanup keeps them). */
    const ROLES = [
        'auditor_student' => ['旁聽生 Auditor', 'Audits a course. The apps list it under Auditors.', 'student'],
        'tdseed_visitor' => ['訪問學者 Visiting scholar', 'An "Other" role with a display name (TigerDuck seed).', ''],
    ];
    const PROFILE_CATEGORY = 'TigerDuck seed';
    /** Main's interests; they become tags, which cleanup removes once no one uses them. */
    const INTERESTS = ['資料結構', 'Moodle', '🐯'];

    public function seed(): string {
        global $CFG;
        $this->roles();
        $this->profile_fields();

        // One hash for all users: hashing is slow and they share the password.
        $hash = hash_internal_user_password($this->s->password);
        foreach (self::definitions($this->s->me) as $key => $def) {
            $this->s->users[$key] = $this->create($def, $hash);
        }
        $this->picture($this->s->user('main'));
        return count($this->s->users) . ' users, roles ' . implode(', ', array_keys(self::ROLES))
            . ', 5 profile fields';
    }

    /** The usernames a seed makes, for the preflight check before anything is removed. */
    public static function usernames(string $me, bool $volume): array {
        $names = array_column(self::definitions($me), 'username');
        if ($volume) {
            for ($i = 1; $i <= volume::MEMBERS; $i++) {
                $names[] = sprintf('vol%04d', $i);
            }
        }
        return $names;
    }

    /** Key => user fields. See docs/seed.md for what each one exercises. */
    private static function definitions(string $me): array {
        $mainid = $me !== '' ? strtoupper($me) : 'B11307001';
        $longname = str_repeat('很長的中文名字測試', 7) . '完'; // 64 characters.
        $longname = \core_text::substr($longname, 0, 60);
        return [
            'main' => [
                'username' => strtolower($mainid),
                'firstname' => $mainid . ' @',
                'lastname' => $me !== '' ? '測試學生' : '王小明',
                'idnumber' => $mainid,
                'timezone' => 'Asia/Taipei',
                'trackforums' => 1,
                'interests' => implode(', ', self::INTERESTS),
                'description' => '<p>主帳號 <b>main student</b> 🐯 — <a href="https://example.com/me">homepage</a></p>',
                'descriptionformat' => FORMAT_HTML,
                'profile' => true,
            ],
            'suffix' => ['username' => 'b11307002', 'firstname' => '李小華', 'lastname' => 'B11307002@',
                'idnumber' => ' b11307002 ', 'timezone' => '99', 'maildisplay' => 0, 'profile' => true],
            'noid' => ['username' => 'visitor01', 'firstname' => 'Visiting', 'lastname' => 'Scholar',
                'idnumber' => '', 'timezone' => 'UTC'],
            'grad' => ['username' => 'm11201001', 'firstname' => 'M11201001 @', 'lastname' => '陳研究',
                'idnumber' => 'M11201001', 'timezone' => 'UTC'],
            'phd' => ['username' => 'd11302001', 'firstname' => 'D11302001 @', 'lastname' => '林博士',
                'idnumber' => 'D11302001', 'timezone' => 'America/Los_Angeles'],
            'emoji' => ['username' => 'b11399004', 'firstname' => 'B11399004 @', 'lastname' => '🐯 Tiger Duck',
                'idnumber' => 'B11399004'],
            'amp' => ['username' => 'b11307005', 'firstname' => 'B11307005 @', 'lastname' => 'A&B ' . $longname,
                'idnumber' => 'B11307005'],
            'mismatch' => ['username' => 'b11307006', 'firstname' => 'B11307006 @', 'lastname' => '張三',
                'idnumber' => 'B11307099'],
            'twoat' => ['username' => 'b11307007', 'firstname' => 'B11307007 @', 'lastname' => 'x@y',
                'idnumber' => ''],
            'auditor' => ['username' => 'b11307008', 'firstname' => 'B11307008 @', 'lastname' => '旁聽生',
                'idnumber' => 'B11307008'],
            'suspended' => ['username' => 'b11307009', 'firstname' => 'B11307009 @', 'lastname' => '停修生',
                'idnumber' => 'B11307009'],
            'ta' => ['username' => 'm11307010', 'firstname' => 'M11307010 @', 'lastname' => '助教小美',
                'idnumber' => 'M11307010'],
            'teacher' => ['username' => 't00001', 'firstname' => 'T00001 @', 'lastname' => '鴨老師',
                'idnumber' => ''],
            'teammate' => ['username' => 'b11307011', 'firstname' => 'B11307011 @', 'lastname' => '組員阿德',
                'idnumber' => 'B11307011'],
            'disabled' => ['username' => 'b11307012', 'firstname' => 'B11307012 @', 'lastname' => '通知全關',
                'idnumber' => 'B11307012', 'emailstop' => 1],
        ];
    }

    private function create(array $def, string $hash): \stdClass {
        global $DB, $CFG;
        if ($DB->record_exists('user', ['username' => $def['username'], 'mnethostid' => $CFG->mnet_localhost_id])) {
            throw new \moodle_exception('generalexceptionmessage', 'error', '',
                "A user named {$def['username']} exists and is not from the seed; pick another --me.");
        }
        $profile = !empty($def['profile']);
        unset($def['profile']);
        $record = $def + [
            'auth' => 'manual',
            'email' => marker::email($def['username']),
            'confirmed' => 1,
            'timezone' => '99',
            'lang' => 'en',
            'firstnamephonetic' => '',
            'lastnamephonetic' => '',
            'middlename' => '',
            'alternatename' => '',
        ];
        if ($record['timezone'] === '') {
            $record['timezone'] = '99';
        }
        if ($profile) {
            $record += $this->profile_values();
        }
        $user = $this->s->gen->create_user($record);
        $this->s->made('user', $user->id);
        $DB->set_field('user', 'password', $hash, ['id' => $user->id]);
        $user->password = $hash;
        return $user;
    }

    /** Values for the custom profile fields (main and suffix). */
    private function profile_values(): array {
        return [
            'profile_field_tdseed_lab' => '資工系 網路實驗室 RB-508',
            'profile_field_tdseed_bio' => [
                'text' => '<p>喜歡 <b>演算法</b> 與 🐯。See <a href="https://example.com/bio">my page</a>.</p>',
                'format' => FORMAT_HTML,
            ],
            'profile_field_tdseed_cb' => 1,
            'profile_field_tdseed_dt' => make_timestamp(2022, 9, 1, 0, 0, 0, term::TZ),
            'profile_field_tdseed_menu' => '大學部',
        ];
    }

    /** The custom roles (made once, then reused). */
    private function roles(): void {
        global $DB;
        foreach (self::ROLES as $shortname => [$name, $description, $archetype]) {
            $id = $DB->get_field('role', 'id', ['shortname' => $shortname]);
            if (!$id) {
                $id = create_role($name, $shortname, $description, $archetype);
                if ($archetype !== '') {
                    reset_role_capabilities($id);
                }
                set_role_contextlevels($id, [CONTEXT_COURSE]);
            }
        }
        foreach ($DB->get_records('role', null, '', 'id, shortname') as $role) {
            $this->s->roles[$role->shortname] = (int) $role->id;
        }
    }

    /** The custom profile fields (made once in their own category, then reused). */
    private function profile_fields(): void {
        global $DB;
        $categoryid = $DB->get_field('user_info_category', 'id', ['name' => self::PROFILE_CATEGORY]);
        if (!$categoryid) {
            $categoryid = $this->s->gen->create_custom_profile_field_category(['name' => self::PROFILE_CATEGORY])->id;
        }
        $fields = [
            ['shortname' => 'tdseed_lab', 'name' => '實驗室 Lab', 'datatype' => 'text'],
            ['shortname' => 'tdseed_bio', 'name' => '自我介紹 Bio', 'datatype' => 'textarea'],
            ['shortname' => 'tdseed_cb', 'name' => '願意當助教 Volunteer TA', 'datatype' => 'checkbox'],
            ['shortname' => 'tdseed_dt', 'name' => '入學日期 Enrolled on', 'datatype' => 'datetime',
                'param1' => '2000', 'param2' => '2040', 'param3' => 0],
            ['shortname' => 'tdseed_menu', 'name' => '學制 Program', 'datatype' => 'menu',
                'param1' => "大學部\n碩士班\n博士班", 'defaultdata' => '大學部'],
        ];
        foreach ($fields as $field) {
            if (!$DB->record_exists('user_info_field', ['shortname' => $field['shortname']])) {
                $this->s->gen->create_custom_profile_field($field + [
                    'categoryid' => $categoryid,
                    'visible' => PROFILE_VISIBLE_ALL,
                ]);
            }
        }
    }

    /** An uploaded profile picture (the apps download only uploaded ones, never the default). */
    private function picture(\stdClass $user): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gdlib.php');
        $path = make_request_directory() . '/picture.png';
        file_put_contents($path, files::png(200, 200, 'TigerDuck', [255, 170, 0]));
        $fileid = process_new_icon(\context_user::instance($user->id), 'user', 'icon', 0, $path);
        if (!$fileid) {
            throw new \coding_exception('Could not make the profile picture.');
        }
        $DB->set_field('user', 'picture', $fileid, ['id' => $user->id]);
        $user->picture = $fileid;
    }
}
