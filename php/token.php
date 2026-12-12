<?php
// Prints a moodle_mobile_app web service token for a user: the same kind of token an app
// gets from admin/tool/mobile/launch.php or login/token.php. It reuses the user's
// existing token if there is one. With --private it prints the token and its private
// token on one line, separated by a space: the pair launch.php hands an app, which the
// app needs for auto-login (tool_mobile_get_autologin_key). Site admins get no private
// token from Moodle, so --private refuses them.
//
// With --without=<function>[,<function>...] the token is for the service tdmoodle_without
// instead: moodle_mobile_app less those functions, so its site info leaves them out and an
// app's feature gating can be tested (docs/app-api.md). The service is shared: each such
// call sets its function list, which then holds for all its tokens.
//
// Run inside the webserver container (or use ./moodle token <username>):
//   php /opt/tdmoodle/token.php --username=student1 [--private] [--without=<functions>]

define('CLI_SCRIPT', true);

require('/var/www/html/config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params(
    ['username' => '', 'private' => false, 'without' => '', 'help' => false],
    ['h' => 'help']
);
if ($unrecognized) {
    cli_error('Unknown option: ' . implode(' ', $unrecognized));
}
if ($options['help'] || $options['username'] === '') {
    echo "Usage: php /opt/tdmoodle/token.php --username=<username> [--private] [--without=<functions>]\n";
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

$without = array_values(array_filter(array_map('trim', explode(',', $options['without']))));
if ($without) {
    [$token, $privatetoken] = tdmoodle_without_token($user, $service, $without);
} else {
    \core\session\manager::set_user($user);
    $token = \core_external\util::generate_token_for_current_user($service);
    // log_token_request() blanks privatetoken on the object it gets, so read it first (as launch.php does).
    $privatetoken = $token->privatetoken;
    \core_external\util::log_token_request($token);
}
if ($options['private']) {
    if (empty($privatetoken)) {
        cli_error('This token has no private token.');
    }
    echo $token->token, ' ', $privatetoken, "\n";
} else {
    echo $token->token, "\n";
}

/**
 * A token of $user for the service tdmoodle_without: moodle_mobile_app's functions less
 * $without. Made as an admin makes one (a student can't for another service), with a
 * private token added so the Android debug build takes it like a launch.php pair.
 *
 * @return array [token object, private token]
 */
function tdmoodle_without_token(stdClass $user, stdClass $mobile, array $without): array {
    global $DB;

    $mobilefunctions = array_unique(array_merge(
        $DB->get_fieldset_select('external_services_functions', 'functionname', 'externalserviceid = ?', [$mobile->id]),
        $DB->get_fieldset_select('external_functions', 'name', $DB->sql_like('services', '?'),
            ['%' . MOODLE_OFFICIAL_MOBILE_SERVICE . '%'])
    ));
    foreach ($without as $name) {
        if (!in_array($name, $mobilefunctions, true)) {
            cli_error("'$name' isn't a moodle_mobile_app function.");
        }
    }

    $shortname = 'tdmoodle_without';
    $service = $DB->get_record('external_services', ['shortname' => $shortname]);
    if (!$service) {
        $service = (object) [
            'name' => 'TigerDuck test: moodle_mobile_app without some functions',
            'shortname' => $shortname,
            'enabled' => 1,
            'restrictedusers' => 0,
            'downloadfiles' => 1,
            'uploadfiles' => 1,
            'timecreated' => time(),
        ];
        $service->id = $DB->insert_record('external_services', $service);
    }
    $DB->delete_records('external_services_functions', ['externalserviceid' => $service->id]);
    foreach (array_diff($mobilefunctions, $without) as $name) {
        $DB->insert_record('external_services_functions', ['externalserviceid' => $service->id, 'functionname' => $name]);
    }

    $tokentext = \core_external\util::generate_token(EXTERNAL_TOKEN_PERMANENT, $service, $user->id,
        context_system::instance(), 0, '', 'tdmoodle_without');
    $token = $DB->get_record('external_tokens', ['token' => $tokentext], '*', MUST_EXIST);
    if (empty($token->privatetoken)) {
        $token->privatetoken = random_string(64);
        $DB->set_field('external_tokens', 'privatetoken', $token->privatetoken, ['id' => $token->id]);
    }
    fwrite(STDERR, 'Service ' . $shortname . ' now leaves out: ' . implode(', ', $without) . "\n");
    return [$token, $token->privatetoken];
}
