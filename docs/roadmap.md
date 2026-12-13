# Roadmap

Version 1 (this) runs NTUST's Moodle build over HTTPS with the app settings NTUST uses.
Next, roughly in order.

## 1. Test data seeding (done)

`./moodle seed` fills the site with users, terms, courses and activities in the states the
apps branch on, and `./moodle seed --check` checks them through the apps' web service calls.
See [seed.md](seed.md), which also records what Moodle 4.5 really returns for each case.

Left for later:
- Compare the `functions` list of `core_webservice_get_site_info` with NTUST's: see
  [app-api.md](app-api.md#keeping-this-up-to-date). Don't commit NTUST's response: it
  contains your user info.
- ~~A second service without one function~~ done: `./moodle token <user> --without=<function>`
  (devices.md) gives a token whose site info leaves those functions out, to test the apps'
  feature gating.
- Quiz attempts, calendar events and an `airnotifier`-only notification row: no shipped app
  code reads them today.

## 2. Debug base-URL override in the apps (Android done)

- **Android**: tigerduck-app-android#915, merged into `dev` on 2026-12-13. A debug build takes the site and the token pair
  over adb (`./moodle app android`), sends every Moodle feature there, and never signs in
  to it. Release builds can't switch. Checked on the emulator: the site is taken, kept at
  each start, and the emulator reaches the site. Looking at the screens needs a school
  account signed in and the seeded course numbers on the class table
  ([devices.md](devices.md#android-debug-builds)).
- **iOS**: tigerduck-app#1148 (about 49 files name the host).
- **Backend**: it reads `moodle_base_url` (`tigerduck-backend/server/config.py`). A backend
  container reaches a certbot domain on the LAN as is; `https://localhost:8443` needs the
  host's address and a matching certificate name.

## 3. SSO with Keycloak: not doing it

Decided 2026-12-13. The apps' SSO automation only works with NTUST's sign-in page
(`ssoam2.ntust.edu.tw`: its form fields, and a check that the password goes to that host
alone), so a local OIDC provider would never be used by them; it could only test Moodle's
own web login through `auth_oidc`. Apps test from `launch.php` on, and the Android debug
build takes the token pair directly ([devices.md](devices.md)).

## 4. The API the apps use (done)

[app-api.md](app-api.md) lists the 21 web service functions and 12 pages the apps and the
backend use, with the files that call them, and `./moodle api-check` checks the site
offers all of them.

## Smaller items

- ~~A `moove` theme install~~ done: moove 4.5.2, pinned in `versions.env` (the in-app
  browser hides Moodle's logout link with selectors written for NTUST's pages).
- ~~Language packs (`zh_tw`)~~ done: `zh_tw` installed and the default, as on NTUST.
- Recheck NTUST's version after each school break and follow upgrades
  ([ntust-version.md](ntust-version.md#following-an-ntust-upgrade)).
- Turnitin (`mod_turnitintooltwo`) can't be reproduced (commercial), so its notification
  types won't appear locally.

## Answered questions

- Android first (#915); iOS follows (tigerduck-app#1148). Backend testing works by pointing
  its `moodle_base_url` here (devices.md).
- The seed covers assignments, forums, materials, grades, members and notification
  preferences, the flows the apps have ([seed.md](seed.md)).
- Certbot mode was tried with a real Cloudflare domain on 2026-12-13 (https.md).
