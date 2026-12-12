# Roadmap

Version 1 (this) runs NTUST's Moodle build over HTTPS with the app settings NTUST uses.
Next, roughly in order.

## 1. Test data seeding (done)

`./moodle seed` fills the site with users, terms, courses and activities in the states the
apps branch on, and `./moodle seed --check` checks them through the apps' web service calls.
See [seed.md](seed.md), which also records what Moodle 4.5 really returns for each case.

Left for later:
- Compare the `functions` list of `core_webservice_get_site_info` with NTUST's (the check
  only confirms the 21 functions the apps call are there). Don't commit NTUST's response: it
  contains your user info.
- A second service without one function (e.g. no `mod_forum_get_discussion_posts`) to test
  the apps' feature gating.
- Quiz attempts, calendar events and an `airnotifier`-only notification row: no shipped app
  code reads them today.

## 2. Debug base-URL override in the apps

The NTUST address is hard-coded. Each app needs a debug-only setting for the Moodle base
URL (e.g. `https://localhost:8443`), plus trust for the local CA in debug builds
([https.md](https.md#apps-and-user-cas)).

Android references:

- `network/MoodleTokenService.kt:97` (`moodleBaseUrl`)
- `network/moodle/MoodleWebservice.kt:265-266` (`SITE`, `SITE_HOST`)
- `network/NtustSessionManager.kt:97-102` (sets the Moodle app user agent, but only for
  the `moodle2.ntust.edu.tw` host; auto-login needs it for the local host too)
- `network/MoodleService.kt:395`
- `data/model/Assignment.kt:68-69`
- `browser/BrowserAllowlist.kt`
- `demo/DemoMoodle.kt` (demo data, probably leave as is)

iOS (`tigerduck-app`) has about 49 files containing the host. The backend already reads it
from `moodle_base_url` in `tigerduck-backend/server/config.py:127`; when the backend runs
in Docker it needs a way to reach the server's site address (for example a certbot
domain, or joining the `tigerduck-moodle_default` network with a host alias).

Line numbers are from 2026-12-13; check them again before changing code. Then run one
app (Android first) through: the `launch.php` token step (with the private token),
`core_webservice_get_site_info`, auto-login, and the main screens.

## 3. Optional: SSO with Keycloak

To test the full login flow the apps automate on NTUST, run a local OIDC provider such as
Keycloak in the compose override, install `auth_oidc` (the plugin NTUST uses) in
`moodle-src/`, and point it at Keycloak. Not needed for web service testing.

## Smaller items

- A `moove` theme install, to match NTUST's pages if the apps parse HTML.
- Language packs (`zh_tw`), if the apps depend on Moodle's language strings.
- Recheck NTUST's version after each school break and follow upgrades
  ([ntust-version.md](ntust-version.md#following-an-ntust-upgrade)).
- Turnitin (`mod_turnitintooltwo`) can't be reproduced (commercial), so its notification
  types won't appear locally.

## Open questions

- Which app first, Android or iOS? Is backend testing in scope now?
- Which flows matter most: assignments, forums, grades, notifications, auto-login?
- Certbot mode is untested against a real domain; does anyone have one to try it with?
