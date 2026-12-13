<?php
// Checks that this site offers every Moodle web service function and page the TigerDuck apps
// and backend use (docs/app-api.md says where each list comes from and how to refresh it).
//
// For each function (php/app-functions.php): it exists and it's in the moodle_mobile_app
// service (the service the apps' tokens are for). For each page: the script is there.
// ./moodle api-check then asks core_webservice_get_site_info over HTTPS with a seed
// student's token, as the apps do, and pipes the answer to --site-info, which checks it lists
// every function (the Android app hides a feature whose function is missing).
//
//   php /opt/tdmoodle/app-api.php                       the checks above, PASS/FAIL per line
//   php /opt/tdmoodle/app-api.php --names               the function names, one per line
//   php /opt/tdmoodle/app-api.php --site-info=<user> < answer.json
//                                                       checks a site info answer (JSON on stdin)

define('CLI_SCRIPT', true);

require('/var/www/html/config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params(['names' => false, 'site-info' => ''], []);
if ($unrecognized) {
    cli_error('Unknown option: ' . implode(' ', $unrecognized));
}

// Web service functions, with who calls them: A = Android, I = iOS, B = backend.
$functions = require(__DIR__ . '/app-functions.php');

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

if ($options['site-info'] !== '') {
    exit(check_site_info(clean_param($options['site-info'], PARAM_USERNAME), array_keys($functions), $report) ? 0 : 1);
}

$service = $DB->get_record('external_services', ['shortname' => MOODLE_OFFICIAL_MOBILE_SERVICE]);
$report((bool) $service && !empty($service->enabled), 'the moodle_mobile_app service is enabled');
// The service's own function list is the authority: it's what site info lists and what the
// server lets a token call. (Moodle copies a plugin's "services => moodle_mobile_app" there.)
$inservice = $service ? $DB->get_records_menu(
    'external_services_functions',
    ['externalserviceid' => $service->id],
    '',
    'functionname, id'
) : [];

foreach ($functions as $name => $users) {
    $exists = $DB->record_exists('external_functions', ['name' => $name]);
    $why = !$exists ? 'not a function on this site' : (!isset($inservice[$name]) ? 'not in moodle_mobile_app' : '');
    $report($why === '', sprintf('%-48s %-3s%s', $name, $users, $why !== '' ? " -- $why" : ''));
}

foreach ($pages as $path => $what) {
    $report(is_file($CFG->dirroot . '/' . $path), sprintf('%-48s %s', '/' . $path, $what));
}

echo "PHP checks: $passes PASS, $failures FAIL\n";
exit($failures ? 1 : 0);

/**
 * Checks a core_webservice_get_site_info answer read from stdin. Prints names and error codes
 * only: the answer holds the user's private access key, so it never prints the answer.
 */
function check_site_info(string $username, array $names, callable $report): bool {
    global $DB, $CFG;
    $info = json_decode(stream_get_contents(STDIN), true);
    if (!is_array($info)) {
        $report(false, "site info for $username: the answer isn't JSON");
        return false;
    }
    if (isset($info['exception']) || isset($info['errorcode'])) {
        $code = clean_param((string) ($info['errorcode'] ?? 'unknown'), PARAM_ALPHANUMEXT);
        $report(false, "site info for $username: Moodle refused it, errorcode $code");
        return false;
    }
    $userid = (int) $DB->get_field('user', 'id',
        ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id, 'deleted' => 0]);
    $ok = $userid > 0 && ($info['username'] ?? '') === $username && ($info['userid'] ?? null) === $userid;
    $report($ok, "site info for $username: userid and username are the user's");
    $listed = array_column(is_array($info['functions'] ?? null) ? $info['functions'] : [], 'name');
    $missing = array_values(array_diff($names, $listed));
    $report(!$missing, "site info for $username lists all " . count($names) . ' functions the apps call'
        . ($missing ? ' -- missing ' . implode(', ', $missing) : ' (' . count($listed) . ' in all)'));
    return $ok && !$missing;
}
