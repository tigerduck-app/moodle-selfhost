<?php
// Checks that this site offers every Moodle web service function and page the TigerDuck apps
// and backend use (docs/app-api.md says where each list comes from and how to refresh it).
//
// For each function: it exists and it's in the moodle_mobile_app service (the service the
// apps' tokens are for). For each page: the script is there. ./moodle api-check then asks
// core_webservice_get_site_info over HTTPS with a seed student's token, as the apps do, and
// checks it lists every function (the Android app hides a feature whose function is missing).
//
//   php /opt/tdmoodle/app-api.php            the checks above, PASS/FAIL per line
//   php /opt/tdmoodle/app-api.php --names    the function names only, one per line

define('CLI_SCRIPT', true);

require('/var/www/html/config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params(['names' => false], []);
if ($unrecognized) {
    cli_error('Unknown option: ' . implode(' ', $unrecognized));
}

// Web service functions, with who calls them: A = Android, I = iOS, B = backend.
// Keep in step with docs/app-api.md.
$functions = [
    'core_webservice_get_site_info' => 'AIB',
    'core_enrol_get_users_courses' => 'AIB',
    'core_enrol_get_enrolled_users' => 'AI',
    'core_course_get_contents' => 'AI',
    'core_course_get_courses_by_field' => 'AI',
    'core_group_get_course_user_groups' => 'AI',
    'core_comment_get_comments' => 'AI',
    'core_user_update_picture' => 'AI',
    'core_user_update_user_preferences' => 'AI',
    'core_message_get_user_notification_preferences' => 'AI',
    'gradereport_user_get_grade_items' => 'AI',
    'mod_assign_get_assignments' => 'AIB',
    'mod_assign_get_submission_status' => 'AIB',
    'mod_forum_get_forums_by_courses' => 'AIB',
    'mod_forum_get_forum_discussions' => 'AIB',
    'mod_forum_get_discussion_posts' => 'AI',
    'mod_forum_view_forum_discussion' => 'AI',
    'mod_resource_view_resource' => 'AI',
    'mod_folder_view_folder' => 'AI',
    'mod_url_view_url' => 'AI',
    'tool_mobile_get_autologin_key' => 'AI',
];

// Pages and endpoints outside the REST server, with who opens them.
$pages = [
    'webservice/rest/server.php' => 'AIB: every web service call',
    'webservice/upload.php' => 'AI: the profile picture upload (core_user_update_picture)',
    'webservice/pluginfile.php' => 'AI: files with the token',
    'tokenpluginfile.php' => 'AI: files with the private access key (userprivateaccesskey)',
    'pluginfile.php' => 'AI: files in the browser session, member pictures',
    'admin/tool/mobile/launch.php' => 'AI: the sign-in that hands back moodlemobile://token=',
    'admin/tool/mobile/autologin.php' => 'AI: the browser auto-login with a key',
    'user/edit.php' => 'AI: the website sign-in check',
    'login/logout.php' => 'AI: the browser hides its link',
    'course/view.php' => 'AI: open a course',
    'mod/assign/view.php' => 'AIB: open an assignment',
    'mod/forum/view.php' => 'AI: open a forum',
];

if ($options['names']) {
    echo implode("\n", array_keys($functions)), "\n";
    exit(0);
}

$failures = 0;
$passes = 0;
$report = function (bool $ok, string $line) use (&$failures, &$passes) {
    echo ($ok ? 'PASS ' : 'FAIL ') . $line . "\n";
    $ok ? $passes++ : $failures++;
};

$service = $DB->get_record('external_services', ['shortname' => MOODLE_OFFICIAL_MOBILE_SERVICE]);
$report((bool) $service && !empty($service->enabled), 'the moodle_mobile_app service is enabled');
$inservice = $service ? $DB->get_records_menu(
    'external_services_functions',
    ['externalserviceid' => $service->id],
    '',
    'functionname, id'
) : [];
// moodle_mobile_app also takes every function a plugin marks for it (services =>
// MOODLE_OFFICIAL_MOBILE_SERVICE in db/services.php); external_functions.services records it.
$mobile = $DB->get_records_select_menu(
    'external_functions',
    $DB->sql_like('services', ':s'),
    ['s' => '%' . MOODLE_OFFICIAL_MOBILE_SERVICE . '%'],
    '',
    'name, id'
);

foreach ($functions as $name => $users) {
    $exists = $DB->record_exists('external_functions', ['name' => $name]);
    $served = isset($inservice[$name]) || isset($mobile[$name]);
    $why = !$exists ? 'not a function on this site' : (!$served ? 'not in moodle_mobile_app' : '');
    $report($why === '', sprintf('%-48s %-3s%s', $name, $users, $why !== '' ? " -- $why" : ''));
}

foreach ($pages as $path => $what) {
    $report(is_file($CFG->dirroot . '/' . $path), sprintf('%-48s %s', '/' . $path, $what));
}

echo "PHP checks: $passes PASS, $failures FAIL\n";
exit($failures ? 1 : 0);
