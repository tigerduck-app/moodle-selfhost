# Roadmap

Version 1 (this) runs NTUST's Moodle build over HTTPS with the app settings NTUST uses.
Next, roughly in order.

## 1. Test data seeding

A re-runnable `./moodle seed` that fills an empty site:

- Non-admin students and a teacher, with full names in the NTUST formats the apps parse
  (for example "學號 @ 姓名"; check the apps' name parsers for the exact forms).
- Courses with the activities the apps use: assignments (due dates, submissions, grades),
  forums with discussions, quizzes with attempts, files, folders, URLs, grades, calendar
  events and notifications (`./moodle cron` delivers notifications).
- Probably a PHP CLI script in `php/`, using Moodle's data generators
  (`testing_data_generator`) or `admin/tool/uploaduser/cli/uploaduser.php` for users.

Web service functions the apps call (from a grep of the Android app, iOS app and backend;
may be incomplete):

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

Then compare with NTUST: the `functions` list in `core_webservice_get_site_info` shows
what `moodle_mobile_app` allows. Diff NTUST's list against the local one (437 functions
here). Don't commit NTUST's response: it contains your user info.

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
