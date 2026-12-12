<?php
// Prints a moodle_mobile_app web service token for a user: the same kind of token an app
// gets from admin/tool/mobile/launch.php or login/token.php. It reuses the user's
// existing token if there is one.
//
// Run inside the webserver container (or use ./moodle token <username>):
//   php /opt/tdmoodle/token.php --username=student1

define('CLI_SCRIPT', true);

require('/var/www/html/config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params(['username' => '', 'help' => false], ['h' => 'help']);
if ($unrecognized) {
    cli_error('Unknown option: ' . implode(' ', $unrecognized));
}
if ($options['help'] || $options['username'] === '') {
    echo "Usage: php /opt/tdmoodle/token.php --username=<username>\n";
    exit($options['help'] ? 0 : 1);
}

$user = $DB->get_record('user', [
    'username' => $options['username'],
    'mnethostid' => $CFG->mnet_localhost_id,
    'deleted' => 0,
]);
if (!$user) {
    cli_error("No user named '{$options['username']}'.");
}

$service = $DB->get_record('external_services', ['shortname' => MOODLE_OFFICIAL_MOBILE_SERVICE, 'enabled' => 1]);
if (!$service) {
    cli_error('The moodle_mobile_app service is not enabled. Run ./moodle up first.');
}

\core\session\manager::set_user($user);
$token = \core_external\util::generate_token_for_current_user($service);
\core_external\util::log_token_request($token);
echo $token->token, "\n";
