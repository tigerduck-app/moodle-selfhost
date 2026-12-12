# Handoff: local Moodle test server for TigerDuck (2026-12-13)

## Goal

Run a local Moodle with the same version as NTUST's, so the TigerDuck apps and backend can
be tested against it. Sam is a student on NTUST Moodle, not an admin or tester, so we need
our own server where we can create courses, users and activities.

**Status:** research done, nothing installed. This repo
(`git@github.com:tigerduck-app/moodle-selfhost.git`, branch `main`) has no commits yet. It
holds only `README.md` (the NTUST version and how to check it) and this file. Don't commit
or push until Sam says so.

## Decisions so far

- **Use [`moodlehq/moodle-docker`](https://github.com/moodlehq/moodle-docker).** It's
  Moodle's official dev/test Docker setup.
  - Rejected: Bitnami's `bitnami/moodle` (frozen since Aug 2025, no updates), third-party
    images whose maintainers we couldn't verify, and a native macOS install (too much
    manual setup; PHP isn't even installed).
- **Moodle 4.5, at NTUST's build:** `4.5.15+ (Build: 20261030)`, `version.php` =
  `2024100715.02`, branch `MOODLE_405_STABLE`. Don't use 5.3, even though 5.3 is the
  newest LTS.
- **PostgreSQL** (`MOODLE_DOCKER_DB=pgsql`, default image tag 17) and **PHP 8.3** (the
  default). 4.5 doesn't support PHP 8.4.

## Already checked (2026-12-13)

- **Apple Silicon:** every image `moodle-docker` uses has an arm64 build:
  `moodlehq/moodle-php-apache:8.3`, `postgres:17`, `selenium/standalone-firefox:4`,
  `moodlehq/moodle-exttests`, `axllent/mailpit:v1.10`.
- **Folder layout:** the 5.1+ `public/` web folder doesn't apply to 4.5. The
  `moodle-php-apache` image handles both layouts automatically anyway.
- **Installer:** `php admin/cli/install_database.php` works as written in the README.
- **Overrides:** `moodle-docker` automatically loads a `local.yml` from its own folder, for
  extra services such as an HTTPS proxy.
- **Docker on Sam's Mac:** version 29.8, Compose v5.5, 16 GB memory, 12 CPUs.

## Constraints from the TigerDuck code (read before setting anything up)

1. **The test server must use HTTPS, or auto-login won't work.** In Moodle 4.5,
   `tool_mobile_get_autologin_key` (used by the apps, together with `autologin.php`) has
   these requirements:
   - It needs `is_https()` and throws `httpsrequired` otherwise. See
     `admin/tool/mobile/classes/api.php` → `check_autologin_prerequisites`.
   - It refuses site admins (`autologinnotallowedtoadmins`), so **test with non-admin
     users**.
   - It needs a Moodle app user agent (`core_useragent::is_moodle_app`), otherwise it throws
     `apprequired`. Android sets this user agent in `NtustSessionManager.kt:97-102`, but
     only for the `moodle2.ntust.edu.tw` host.
   - Each user must wait 6 minutes between key requests (`autologinmintimebetweenreq`). The
     test server can set this lower.
   - `launch.php` adds the private token to `moodlemobile://token=…` **only over HTTPS and
     for non-admins**.
2. **The school's Moodle address is hard-coded in the apps.** To point them at the test
   server, add a debug-only override. Android references:
   - `network/MoodleTokenService.kt:97` (`moodleBaseUrl`)
   - `network/moodle/MoodleWebservice.kt:265-266` (`SITE`, `SITE_HOST`)
   - `network/NtustSessionManager.kt:97-102` (the user-agent setting)
   - `network/MoodleService.kt:395`
   - `data/model/Assignment.kt:68-69`
   - `browser/BrowserAllowlist.kt`
   - `demo/DemoMoodle.kt` (demo data, probably leave as is)

   iOS (`tigerduck-app`) has about 49 files containing the host. The backend already reads
   it from a setting: `moodle_base_url` in `tigerduck-backend/server/config.py:127`.
3. **Login won't be the same.** NTUST logs in through `auth_oidc` and the SSO server
   `ssoam2`, with `typeoflogin=3` (embedded browser + `launch.php`). The local server will
   use Moodle's own login form, so the apps' SSO automation won't run. Test everything
   from the `launch.php` → token step onward.
4. **Moodle redirects every request to its configured address (`wwwroot`).** The address
   the app uses must exactly match `wwwroot`, and the HTTPS certificate must cover that
   hostname.
   - Android emulator: the host Mac is `10.0.2.2`.
   - Real device: use the Mac's local network address and bind the port to `0.0.0.0`
     (default is `127.0.0.1:8000`).
   - The device or emulator must trust the local CA. A debug build of Android may need a
     network security config that allows user-installed CAs.

## Next steps

1. **Set up `moodle-docker` in this repo.** Choose a submodule or a pinned clone. Keep the
   Moodle code itself out of git (`.gitignore`).
2. **Get the Moodle code:** `git clone -b MOODLE_405_STABLE https://github.com/moodle/moodle.git`.
   Then check out the commit that set `$version = 2024100715.02` with
   `git log -S'2024100715.02' -- version.php`. A depth-1 clone won't contain that commit;
   use a deeper clone, or fall back to the `v4.5.15` tag.
3. **Start and install.** Use `MOODLE_DOCKER_WWWROOT=./moodle MOODLE_DOCKER_DB=pgsql`, then:
   - `bin/moodle-docker-compose up -d && bin/moodle-docker-wait-for-db`
   - `bin/moodle-docker-compose exec webserver php admin/cli/install_database.php --agree-license --fullname=… --shortname=… --adminpass=… --adminemail=…`
4. **Add HTTPS.** Put a reverse proxy in `local.yml`, for example Caddy with `tls internal`
   or a mkcert certificate. In `config.php`, set an `https://` `wwwroot` and
   `$CFG->sslproxy = true`, the same pattern the template uses for Gitpod.
5. **Copy NTUST's app settings** with `php admin/cli/cfg.php`:
   - `--name=enablewebservices --set=1`
   - `--name=enablemobilewebservice --set=1`
   - `--component=tool_mobile --name=typeoflogin --set=3`
   - optionally lower `--component=tool_mobile --name=autologinmintimebetweenreq`
6. **Write a re-runnable script for test data:**
   - Non-admin students and a teacher. Use the NTUST full-name formats that the apps parse,
     for example "學號 @ 姓名"; check the app's name parser for the exact forms.
   - Courses with the activities the apps use: assignments (with due dates and
     submissions), forums with discussions, quizzes with attempts, files, folders, URLs,
     grades, calendar events and notifications.
7. **Point one app at the test server** (Android first is probably easiest) using a
   debug-only base URL override. Run through:
   - getting a token from `launch.php` (including the private token over HTTPS)
   - `core_webservice_get_site_info`
   - auto-login
   - the main screens
8. **Compare with NTUST.** The `functions` list in `core_webservice_get_site_info` shows
   every function the `moodle_mobile_app` service allows. Diff NTUST's list against the
   local one. Don't commit NTUST's response: it contains Sam's user info.

## Moodle web service functions the apps call

This list comes from a grep of the Android app, iOS app and backend code, so it may be
incomplete. Re-check before relying on it.

`core_calendar_get_action_events_by_timesort`, `core_comment_get_comments`,
`core_course_get_contents`, `core_course_get_courses_by_field`,
`core_enrol_get_enrolled_users`, `core_enrol_get_users_courses`,
`core_group_get_course_user_groups`, `core_message_get_unread_notification_count`,
`core_message_get_user_notification_preferences`,
`core_message_mark_all_notifications_as_read`, `core_message_mark_notification_read`,
`core_user_update_picture`, `core_user_update_user_preferences`,
`core_webservice_get_site_info`, `gradereport_overview_get_course_grades`,
`gradereport_user_get_grade_items`, `message_popup_get_popup_notifications`,
`message_popup_get_unread_popup_notification_count`, `mod_assign_copy_previous_attempt`,
`mod_assign_get_assignments`, `mod_assign_get_submission_status`,
`mod_assign_remove_submission`, `mod_assign_save_submission`, `mod_assign_start_submission`,
`mod_assign_submit_for_grading`, `mod_folder_view_folder`, `mod_forum_add_discussion_post`,
`mod_forum_delete_post`, `mod_forum_get_discussion_post`, `mod_forum_get_discussion_posts`,
`mod_forum_get_forum_access_information`, `mod_forum_get_forum_discussions`,
`mod_forum_get_forums_by_courses`, `mod_forum_prepare_draft_area_for_post`,
`mod_forum_update_discussion_post`, `mod_forum_view_forum_discussion`,
`mod_quiz_get_quizzes_by_courses`, `mod_quiz_get_user_attempts`,
`mod_quiz_get_user_best_grade`, `mod_quiz_get_user_quiz_attempts`,
`mod_resource_view_resource`, `mod_url_view_url`, `tool_mobile_get_autologin_key`.

## Things to know

- **Keep the server on Sam's Mac.** `moodle-docker` uses well-known passwords (admin
  password from the install command, database `moodle` / `m@0dl3ing`). It listens only on
  `127.0.0.1` unless `MOODLE_DOCKER_WEB_PORT` is changed. If you open it to the local
  network for a phone, close it again afterwards.
- **Fake mail inbox:** Mailpit catches all outgoing email at `/_/mail` on the site address.
- **Scheduled jobs don't run automatically.** Run them when needed with
  `bin/moodle-docker-compose exec webserver php admin/cli/cron.php` (needed for things like
  notifications).
- **Turnitin:** NTUST seems to run `mod_turnitintooltwo`, which is commercial. We can't
  reproduce it, so its notification types won't appear locally.
- **SSO login (optional, later):** to test the full login flow, run a local OIDC server
  such as Keycloak and install `auth_oidc`. That isn't needed for API testing.
- **Recheck the NTUST version** (see README) after school breaks. If NTUST moves to 5.x,
  move this server too.

## Open questions for Sam

- Which app first: Android, iOS, or both? Is backend testing in scope?
- Add `moodle-docker` as a submodule or as a pinned clone with a setup script?
- Which flows matter most (assignments, forums, grades, notifications, auto-login)?
