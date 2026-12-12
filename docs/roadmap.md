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

## 2. Debug base-URL override in the apps (Android done)

- **Android**: tigerduck-app-android#915. A debug build takes the site and the token pair
  over adb (`./moodle app android`), sends every Moodle feature there, and never signs in
  to it. Release builds can't switch. Checked on the emulator: the site is taken, kept at
  each start, and the emulator reaches the site. Looking at the screens needs a school
  account signed in and the seeded course numbers on the class table
  ([devices.md](devices.md#android-debug-builds)).
- **iOS**: tigerduck-app#1148 (about 49 files name the host).
- **Backend**: it reads `moodle_base_url` (`tigerduck-backend/server/config.py`). A backend
  container reaches a certbot domain on the LAN as is; `https://localhost:8443` needs the
  host's address and a matching certificate name.

## 3. Optional: SSO with Keycloak

To test the full login flow the apps automate on NTUST, run a local OIDC provider such as
Keycloak in the compose override, install `auth_oidc` (the plugin NTUST uses) in
`moodle-src/`, and point it at Keycloak. Not needed for web service testing.

## Smaller items

- ~~A `moove` theme install~~ done: moove 4.5.2, pinned in `versions.env` (the in-app
  browser hides Moodle's logout link with selectors written for NTUST's pages).
- ~~Language packs (`zh_tw`)~~ done: `zh_tw` installed and the default, as on NTUST.
- Recheck NTUST's version after each school break and follow upgrades
  ([ntust-version.md](ntust-version.md#following-an-ntust-upgrade)).
- Turnitin (`mod_turnitintooltwo`) can't be reproduced (commercial), so its notification
  types won't appear locally.

## Open questions

- Which app first, Android or iOS? Is backend testing in scope now?
- Which flows matter most: assignments, forums, grades, notifications, auto-login?
- Certbot mode is untested against a real domain; does anyone have one to try it with?
