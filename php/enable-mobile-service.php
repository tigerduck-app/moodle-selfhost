<?php
// Turns on "Enable web services for mobile devices", the way the admin page does.
//
// admin/cli/cfg.php only writes the config value. The admin setting also enables the
// moodle_mobile_app external service, the REST protocol, and the webservice/rest:use
// capability for authenticated users; without those the apps can't call web services.
//
// Run inside the webserver container (./moodle up does this after installing):
//   php /opt/tdmoodle/enable-mobile-service.php

define('CLI_SCRIPT', true);

require('/var/www/html/config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->dirroot . '/webservice/lib.php');

$setting = new admin_setting_enablemobileservice('enablemobilewebservice', '', '', 0);
$error = $setting->write_setting('1');
if ($error !== '') {
    cli_error('Could not enable the mobile web service: ' . $error);
}

$service = (new webservice())->get_external_service_by_shortname(MOODLE_OFFICIAL_MOBILE_SERVICE);
$protocols = explode(',', (string) get_config('core', 'webserviceprotocols'));
$restuse = $DB->record_exists('role_capabilities', [
    'roleid' => $CFG->defaultuserroleid,
    'capability' => 'webservice/rest:use',
    'permission' => CAP_ALLOW,
    'contextid' => context_system::instance()->id,
]);

$ok = !empty($CFG->enablewebservices) && !empty($CFG->enablemobilewebservice)
    && !empty($service->enabled) && in_array('rest', $protocols) && $restuse;
if (!$ok) {
    cli_error('The mobile web service is still not fully enabled.');
}
mtrace('Mobile web service enabled: moodle_mobile_app service, REST protocol, webservice/rest:use.');
