<?php
// Brings the site closer to NTUST's, on every ./moodle up: the language packs and the
// default language, and the theme. Each step does nothing when it's already in place.
//
// NTUST's public config (tool_mobile_get_public_config, no login) says lang=zh_tw,
// autolang=1, langmenu=1; docs/ntust-version.md says the theme is moove.
//
// Language packs come from download.moodle.org through Moodle's own installer
// (tool_langimport), as Site administration > Language packs does.
//
// Run inside the webserver container (./moodle up does this):
//   php /opt/tdmoodle/site-extras.php --langs=zh_tw --lang=zh_tw --theme=moove

define('CLI_SCRIPT', true);

require('/var/www/html/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/componentlib.class.php');

[$options, $unrecognized] = cli_get_params(['langs' => '', 'lang' => '', 'theme' => ''], []);
if ($unrecognized) {
    cli_error('Unknown option: ' . implode(' ', $unrecognized));
}

// Language packs.
$wanted = array_values(array_filter(array_map('trim', explode(',', $options['langs']))));
$installed = array_keys(get_string_manager()->get_list_of_translations(true));
$missing = array_values(array_diff($wanted, $installed));
if ($missing) {
    $controller = new \tool_langimport\controller();
    try {
        $controller->install_languagepacks($missing);
    } catch (\moodle_exception $e) {
        cli_error('Could not install the language packs ' . implode(', ', $missing) . ': ' . $e->getMessage());
    }
    foreach ($controller->info as $line) {
        mtrace(strip_tags($line));
    }
    get_string_manager()->reset_caches();
}

// The default language, and the language menu as on NTUST.
$lang = trim($options['lang']);
if ($lang !== '') {
    if (!get_string_manager()->translation_exists($lang, false)) {
        cli_error("The language '$lang' isn't installed; list it in --langs.");
    }
    foreach (['lang' => $lang, 'autolang' => 1, 'langmenu' => 1] as $name => $value) {
        if ((string) get_config('core', $name) !== (string) $value) {
            set_config($name, $value);
            mtrace("$name = $value");
        }
    }
}

// The theme.
$theme = trim($options['theme']);
if ($theme !== '' && get_config('core', 'theme') !== $theme) {
    $info = core_plugin_manager::instance()->get_plugin_info('theme_' . $theme);
    if (!$info || !$info->is_installed_and_upgraded()) {
        // Not there, or new code waiting for ./moodle up's upgrade step.
        cli_error("The theme '$theme' isn't installed.");
    }
    set_config('theme', $theme);
    theme_reset_all_caches();
    mtrace("theme = $theme");
}
