<?php
// ./moodle seed --check: calls the web service functions the apps use, in process, as the
// main student (with a moodle_mobile_app token, filters on, file URLs rewritten as for a web
// service request), and prints one PASS or FAIL line per expectation. The expectations
// record what Moodle 4.5 really does (docs/seed.md, "What Moodle 4.5 actually does").

namespace tdseed;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/check_assign.php');
require_once(__DIR__ . '/check_course.php');

final class check {
    use check_assign, check_course;

    /** Functions the apps call (Android, iOS, backend), which the service must offer. */
    const APP_FUNCTIONS = [
        'core_webservice_get_site_info', 'core_enrol_get_users_courses', 'core_enrol_get_enrolled_users',
        'core_course_get_contents', 'core_course_get_courses_by_field', 'core_group_get_course_user_groups',
        'core_comment_get_comments', 'core_user_update_picture', 'core_user_update_user_preferences',
        'core_message_get_user_notification_preferences', 'gradereport_user_get_grade_items',
        'mod_assign_get_assignments', 'mod_assign_get_submission_status', 'mod_forum_get_forums_by_courses',
        'mod_forum_get_forum_discussions', 'mod_forum_get_discussion_posts', 'mod_forum_view_forum_discussion',
        'mod_resource_view_resource', 'mod_folder_view_folder', 'mod_url_view_url', 'tool_mobile_get_autologin_key',
    ];

    private int $pass = 0;
    private int $fail = 0;
    private array $state;
    private \stdClass $main;
    private \stdClass $service;
    /** @var string[] functions of the moodle_mobile_app service */
    private array $functions;

    public static function run(): bool {
        return (new self())->all();
    }

    private function all(): bool {
        global $DB, $USER;
        $state = seeder::state();
        if (!$state) {
            echo "FAIL no seed found: run ./moodle seed first\n";
            return false;
        }
        $this->state = $state;
        $this->service = $DB->get_record('external_services', ['shortname' => MOODLE_OFFICIAL_MOBILE_SERVICE,
            'enabled' => 1], '*', MUST_EXIST);
        $this->functions = $DB->get_fieldset_select('external_services_functions', 'functionname',
            'externalserviceid = ?', [$this->service->id]);
        $this->main = $DB->get_record('user', ['id' => $state['users']['main']], '*', MUST_EXIST);

        echo "Checking as {$this->main->username} (" . fullname($this->main) . "), term {$state['term']}\n";
        $admin = $USER;
        $this->as($this->main, function () {
            $this->site_info();
            $this->users_courses();
            $this->assignments();
            $this->submission_status();
            $this->forums();
            $this->contents();
            $this->grades();
            $this->members();
            $this->prefs_main();
            if ($this->state['volume']) {
                $this->volume();
            }
        });
        $this->as($DB->get_record('user', ['id' => $state['users']['disabled']]), fn() => $this->prefs_disabled());
        \core\session\manager::set_user($admin);

        printf("\nCheck: %d PASS, %d FAIL\n", $this->pass, $this->fail);
        return $this->fail === 0;
    }

    /** Runs $fn as $user, the way a web service request runs: token, filters, file URLs. */
    private function as(\stdClass $user, callable $fn): void {
        \core\session\manager::init_empty_session();
        \core\session\manager::set_user($user);
        $token = \core_external\util::generate_token_for_current_user($this->service);
        $_GET['wstoken'] = $token->token; // Read by core_webservice_get_site_info for the function list.
        $settings = \core_external\external_settings::get_instance();
        $settings->set_filter(true);
        $settings->set_fileurl(true);
        $settings->set_raw(false);
        try {
            $fn();
        } finally {
            unset($_GET['wstoken']);
            \core\session\manager::init_empty_session();
        }
    }

    /**
     * Calls a web service function the way the server does.
     * @return array ['ok' => bool, 'data' => result, 'errorcode' => string, 'message' => string]
     */
    private function call(string $function, array $args): array {
        if (!in_array($function, $this->functions)) {
            return ['ok' => false, 'data' => null, 'errorcode' => 'notinservice',
                'message' => "$function is not in the moodle_mobile_app service"];
        }
        $_POST['sesskey'] = sesskey();
        $response = \core_external\external_api::call_external_function($function, $args);
        if (!empty($response['error'])) {
            return ['ok' => false, 'data' => null, 'errorcode' => $response['exception']->errorcode ?? '',
                'message' => $response['exception']->message ?? ''];
        }
        return ['ok' => true, 'data' => $response['data'], 'errorcode' => '', 'message' => ''];
    }

    /** Calls and expects success; a failure is reported once and returns null. */
    private function data(string $function, array $args, string $label) {
        $response = $this->call($function, $args);
        if (!$response['ok']) {
            $this->expect(false, "$label: $function", "error {$response['errorcode']}: {$response['message']}");
            return null;
        }
        return $response['data'];
    }

    private function expect(bool $ok, string $label, string $detail = ''): void {
        $ok ? $this->pass++ : $this->fail++;
        echo ($ok ? 'PASS ' : 'FAIL ') . $label . ($detail !== '' ? " -- $detail" : '') . "\n";
    }

    private function course(string $key): int {
        return (int) $this->state['courses'][$key];
    }

    private function assign(string $key): array {
        return $this->state['assigns'][$key];
    }

    /** "+6.0 d" style offset from the seed time, for details. */
    private function rel(?int $time): string {
        if (!$time) {
            return (string) $time;
        }
        return sprintf('%+.1f d', ($time - $this->state['time']) / DAYSECS);
    }

    /** Text without tags and entities, as the apps show it. */
    private static function plain(?string $html): string {
        return trim(html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
