<?php
// Prints a moodle_mobile_app web service token for a user: the same kind of token an app
// gets from admin/tool/mobile/launch.php or login/token.php. It reuses the user's
// existing token if there is one. With --private it prints the token and its private
// token on one line, separated by a space: the pair launch.php hands an app, which the
// app needs for auto-login (tool_mobile_get_autologin_key). Site admins get no private
// token from Moodle, so --private refuses them.
//
// Run inside the webserver container (or use ./moodle token <username>):
//   php /opt/tdmoodle/token.php --username=student1 [--private]

define('CLI_SCRIPT', true);

require('/var/www/html/config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params(['username' => '', 'private' => false, 'help' => false], ['h' => 'help']);
if ($unrecognized) {
    cli_error('Unknown option: ' . implode(' ', $unrecognized));
}
if ($options['help'] || $options['username'] === '') {
    echo "Usage: php /opt/tdmoodle/token.php --username=<username> [--private]\n";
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

if ($options['private'] && is_siteadmin($user)) {
    cli_error("'{$options['username']}' is a site admin; Moodle gives admins no private token. Use a seed user.");
}

\core\session\manager::set_user($user);
$token = \core_external\util::generate_token_for_current_user($service);
// log_token_request() blanks privatetoken on the object it gets, so read it first (as launch.php does).
$privatetoken = $token->privatetoken;
\core_external\util::log_token_request($token);
if ($options['private']) {
    if (empty($privatetoken)) {
        cli_error('This token has no private token.');
    }
    echo $token->token, ' ', $privatetoken, "\n";
} else {
    echo $token->token, "\n";
}
