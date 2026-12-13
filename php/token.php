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
// call sets its function list, which then holds for all its tokens. Its tokens last 30 days.
//
// Run inside the webserver container (or use ./moodle token <username>):
//   php /opt/tdmoodle/token.php --username=student1 [--private] [--without=<functions>]

define('CLI_SCRIPT', true);

require('/var/www/html/config.php');
require_once($CFG->libdir . '/clilib.php');

/** The test service --without makes and owns; it touches no service but this one. */
const TDMOODLE_WITHOUT = [
    'shortname' => 'tdmoodle_without',
    'name' => 'TigerDuck test: moodle_mobile_app without some functions',
];
/** How long a --without token lasts. */
const TDMOODLE_WITHOUT_DAYS = 30;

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
if ($options['without'] !== '' && !$without) {
    cli_error('--without needs function names.');
}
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
 * private token added so the Android debug build takes it like a launch.php pair. It
 * refuses the users the normal path refuses (suspended, deleted, not confirmed, nologin)
 * and site admins, and reuses the user's valid token for the service.
 *
 * @return array [token record, private token]
 */
function tdmoodle_without_token(stdClass $user, stdClass $mobile, array $without): array {
    global $DB;

    try {
        core_user::require_active_user($user, true, true);
    } catch (moodle_exception $e) {
        cli_error("'{$user->username}' can't have a token: " . $e->getMessage());
    }
    if (is_siteadmin($user)) {
        cli_error("'{$user->username}' is a site admin; --without is for test users. Use a seed user.");
    }

    if (!empty($mobile->restrictedusers)) {
        cli_error('moodle_mobile_app is restricted to listed users here; --without would not keep that. '
            . 'Turn the restriction off, or skip --without.');
    }

    // The service's own function list is the only authority (what site info lists).
    $mobilefunctions = $DB->get_fieldset_select('external_services_functions', 'functionname',
        'externalserviceid = ?', [$mobile->id]);
    foreach ($without as $name) {
        if (!in_array($name, $mobilefunctions, true)) {
            cli_error("'$name' isn't a moodle_mobile_app function.");
        }
    }

    // One writer at a time: the list is shared by every token of the service.
    $lock = \core\lock\lock_config::get_lock_factory('tdmoodle')->get_lock('without_service', 30);
    if (!$lock) {
        cli_error('Another token --without is running; try again.');
    }
    try {
        $service = tdmoodle_without_service($mobile); // Refuses a service it doesn't own before any write.
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('external_services_functions', ['externalserviceid' => $service->id]);
        foreach (array_diff($mobilefunctions, $without) as $name) {
            $DB->insert_record('external_services_functions', ['externalserviceid' => $service->id,
                'functionname' => $name]);
        }
        $transaction->allow_commit();
    } finally {
        $lock->release();
    }

    // Reuse a valid token of this user for the service; drop expired ones, and ones without an
    // end date (an earlier version made those).
    $now = time();
    $token = null;
    $tokens = $DB->get_records('external_tokens', ['userid' => $user->id, 'externalserviceid' => $service->id,
        'tokentype' => EXTERNAL_TOKEN_PERMANENT], 'timecreated DESC');
    foreach ($tokens as $candidate) {
        if (empty($candidate->validuntil) || $candidate->validuntil < $now) {
            $DB->delete_records('external_tokens', ['id' => $candidate->id]);
        } else if (!$token) {
            $token = $candidate;
        }
    }
    if (!$token) {
        $tokentext = \core_external\util::generate_token(EXTERNAL_TOKEN_PERMANENT, $service, $user->id,
            context_system::instance(), $now + TDMOODLE_WITHOUT_DAYS * DAYSECS, '', TDMOODLE_WITHOUT['shortname']);
        $token = $DB->get_record('external_tokens', ['token' => $tokentext], '*', MUST_EXIST);
    }
    if (empty($token->privatetoken)) {
        $token->privatetoken = random_string(64);
        $DB->set_field('external_tokens', 'privatetoken', $token->privatetoken, ['id' => $token->id]);
    }
    $until = 'valid until ' . date('Y-m-d H:i', $token->validuntil) . ' (tokens of this service last '
        . TDMOODLE_WITHOUT_DAYS . ' days)';
    fwrite(STDERR, 'Service ' . TDMOODLE_WITHOUT['shortname'] . ' now leaves out: ' . implode(', ', $without)
        . "; the token is $until\n");
    return [$token, $token->privatetoken];
}

/**
 * The tdmoodle_without service, made on first use. Refuses a service of that short name it
 * didn't make (another name, or a plugin's). Its file settings follow moodle_mobile_app's.
 */
function tdmoodle_without_service(stdClass $mobile): stdClass {
    global $DB;
    $service = $DB->get_record('external_services', ['shortname' => TDMOODLE_WITHOUT['shortname']]);
    if (!$service) {
        $service = (object) [
            'name' => TDMOODLE_WITHOUT['name'],
            'shortname' => TDMOODLE_WITHOUT['shortname'],
            'enabled' => 1,
            'restrictedusers' => 0,
            'downloadfiles' => $mobile->downloadfiles,
            'uploadfiles' => $mobile->uploadfiles,
            'timecreated' => time(),
        ];
        $service->id = $DB->insert_record('external_services', $service);
        return $service;
    }
    if ($service->name !== TDMOODLE_WITHOUT['name'] || !empty($service->component)) {
        cli_error("A service named " . TDMOODLE_WITHOUT['shortname'] . " exists that this script didn't make; "
            . 'leaving it alone.');
    }
    if ($service->downloadfiles != $mobile->downloadfiles || $service->uploadfiles != $mobile->uploadfiles
            || !$service->enabled) {
        $service->downloadfiles = $mobile->downloadfiles;
        $service->uploadfiles = $mobile->uploadfiles;
        $service->enabled = 1;
        $service->timemodified = time();
        $DB->update_record('external_services', $service);
    }
    return $service;
}
