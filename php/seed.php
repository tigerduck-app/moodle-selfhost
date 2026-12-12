<?php
// Fills the site with test data for TigerDuck: students, a teacher and a TA, NTUST-style
// terms and courses, and activities in the states the apps branch on (docs/seed.md).
//
// Run with ./moodle seed, which passes the seed users' password on stdin. Re-running first
// removes everything an earlier seed made, so dates stay relative to now.
//
//   php /opt/tdmoodle/seed.php [--me=<student ID>] [--term=<code>] [--volume] [--check]
//                              [--check-only] [--list] [--remove] < password
//
// What a seed made is found again by markers, never by name:
//   - courses and categories under the category with idnumber "tdseed";
//   - users whose email ends in "@seed.tigerduck.test";
//   - site and user calendar events whose uuid is "tdseed", and the assignments' extension events;
//   - draft files whose author is "TigerDuck seed" (left by an interrupted seed);
//   - the config_plugins rows of plugin "tdseed" (ids for --check).
// The custom roles (auditor_student, tdseed_visitor) and the profile fields (tdseed_*) are
// made once and kept, so a re-seed reuses them.

define('CLI_SCRIPT', true);
// The check calls web service functions in process; Moodle runs them only in a web service
// server (WS_SERVER), so --check-only runs as one and --check starts a second process for it.
if (in_array('--check-only', $argv)) {
    define('WS_SERVER', true);
}

require('/var/www/html/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/lib/phpunit/classes/util.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/user/profile/lib.php');
require_once($CFG->dirroot . '/calendar/lib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/mod/forum/lib.php');
require_once($CFG->dirroot . '/grade/lib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/group/lib.php');

foreach (['lib', 'seeder', 'users', 'courses', 'assignments', 'forums', 'contents', 'grades', 'prefs', 'volume',
        'check'] as $file) {
    require_once(__DIR__ . "/seed/$file.php");
}

$usage = "Usage: ./moodle seed [--me=<student ID>] [--term=<code>] [--volume] [--check] [--check-only]
                    [--list] [--remove]

  --me=<ID>      Make the main student with this student ID (default B11307001).
  --term=<code>  The current term, e.g. 1151, 1152 or 115H (default: from today in Taipei).
  --volume       Also make the heavy data: 100 courses, 300 assignments, 1000 discussions,
                 200 members, a 300-file folder and two files over 100 MiB.
  --check        After seeding, call the web service functions the apps use as the main
                 student and print PASS/FAIL per expectation (exit 1 on any FAIL).
  --check-only   Only run the check, on the existing seed.
  --list         Print the seeded users and courses.
  --remove       Remove the seed and stop.
";

[$options, $unrecognized] = cli_get_params(
    ['me' => '', 'term' => '', 'volume' => false, 'check' => false, 'check-only' => false,
        'list' => false, 'remove' => false, 'main-user' => false, 'help' => false],
    ['h' => 'help']
);
if ($unrecognized) {
    cli_error('Unknown option: ' . implode(' ', $unrecognized) . "\n\n" . $usage);
}
if ($options['help']) {
    echo $usage;
    exit(0);
}

core_php_time_limit::raise();
set_debugging(DEBUG_DEVELOPER, true); // Show Moodle's API warnings, so a Moodle upgrade that breaks the seed says so.
raise_memory_limit(MEMORY_HUGE);
\core\session\manager::set_user(get_admin());
$CFG->noemailever = true; // Mailpit would catch them, but a seed sends nothing.

if ($options['main-user']) {
    // The main student's username, for ./moodle app android and api-check.
    $state = tdseed\seeder::state();
    $main = $state ? $DB->get_record('user', ['id' => $state['users']['main'] ?? 0, 'deleted' => 0]) : false;
    if (!$main) {
        cli_error('No seed yet. Run ./moodle seed.');
    }
    echo $main->username, "\n";
    exit(0);
}
if ($options['list']) {
    tdseed\listing::print();
    exit(0);
}
if ($options['check-only']) {
    exit(tdseed\check::run() ? 0 : 1);
}

$term = $options['term'] === '' ? tdseed\term::at(time()) : tdseed\term::normalize($options['term']);
if ($term === null) {
    cli_error("--term must be a term code like 1151, 1152 or 115H, not '{$options['term']}'.");
}
$me = trim($options['me']);
if ($me !== '' && !preg_match('/^[A-Za-z0-9]{4,20}$/', $me)) {
    cli_error("--me must be a student ID such as B11307001 (4-20 letters and digits), not '$me'.");
}

$start = microtime(true);
$removed = tdseed\cleanup::remove();
if ($removed) {
    printf("Removed the earlier seed: %s (%.1f s)\n", $removed, microtime(true) - $start);
}
if ($options['remove']) {
    exit(0);
}

$password = trim((string) fgets(STDIN));
if (strlen($password) < 8) {
    cli_error('Pass the seed users\' password on stdin (./moodle seed does).');
}

echo 'Seeding term ' . tdseed\term::label($term) . ($options['volume'] ? ' with volume data' : '') . "\n";
$seedstart = microtime(true);
$seed = new tdseed\seeder($password, time(), $me, $term, (bool) $options['volume']);
$seed->run();
tdseed\listing::print();

$main = $seed->user('main');
printf("\nSeeded in %.0f s (%.0f s with the cleanup).\n", microtime(true) - $seedstart, microtime(true) - $start);
echo "Sign in as the main student: {$main->username} (" . fullname($main) . "), password in secrets/seed-password.\n";
echo "Token and private token for the apps or curl: ./moodle token {$main->username} --private\n";

if ($options['check']) {
    echo "\n";
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --check-only', $status);
    exit($status);
}
