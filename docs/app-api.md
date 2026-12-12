# The Moodle API the apps use

What TigerDuck's Android app, iOS app and backend call on Moodle, and whether this server
offers it. Keep this file in step with the function list in `php/app-functions.php` (read by
both `./moodle api-check` and `./moodle seed --check`) and the page list in `php/app-api.php`.

Checked on 2026-12-13 against Android `dev` (029be1e6d and later), iOS `dev` (the
`ios-dev-ref` copy) and the backend's `main`. Moodle here: 4.5.15+ (2024100715.02), the
same build as NTUST.

```bash
./moodle api-check            # as the seed's main student
./moodle api-check b11307002  # as another seed user
```

It checks, for every function, that it exists and is in the `moodle_mobile_app` service:
the service's own function list (`external_services_functions`) is the authority, as it's
what site info lists and what the server lets a token call. For every page, it checks that
the script is there. Then it asks `core_webservice_get_site_info` over HTTPS with a seed
student's token, as the apps do (the token in the POST body, handed to curl on standard
input so it never shows in the process list; `--cacert` with the local CA in `local` mode),
requires HTTP 200, and parses the JSON in PHP to compare its `functions` names with the list.
It never prints the answer, which holds the user's private access key: a refusal shows its
`errorcode` only. The Android app hides a feature whose function is missing from that list
(`data/moodle/MoodleCourseStore.kt`).

## Web service functions (21)

All go to `/webservice/rest/server.php` with `moodlewsrestformat=json`. The apps POST the
token in the body; the backend sends a GET with the token in the query. All 21 are in
`moodle_mobile_app` by default, here and in any 4.5 site.

| Function | Android | iOS | Backend | Used for |
|---|---|---|---|---|
| `core_webservice_get_site_info` | `network/moodle/MoodleWebservice.kt` | `MoodleSiteInfoService.swift` | `auth/moodle.py`, `syncjobs/moodle_client.py` | user id, username, full name, the functions list (feature gating), `userprivateaccesskey` for files. The backend's sign-in checks `username` equals the student ID |
| `core_enrol_get_users_courses` | `network/MoodleService.kt`, `network/moodle/MoodleCourseApi.kt` | `MoodleEnrolledCoursesService.swift` | `syncjobs/moodle_client.py` | the student's courses; `idnumber` (term + course number) joins them to the class table |
| `core_enrol_get_enrolled_users` | `network/moodle/MoodleCourseApi.kt` | `MoodleCourseMembersService.swift` | | course members and roles |
| `core_course_get_contents` | `network/moodle/MoodleCourseApi.kt` | `MoodleCourseContentsService.swift` | | materials: resources, folders, URLs |
| `core_course_get_courses_by_field` | `network/moodle/MoodleCourseApi.kt` | `MoodleCourseSummaryService.swift` | | course summary, format and start date (current week) |
| `core_group_get_course_user_groups` | `network/moodle/MoodleCourseApi.kt` | `MoodleAssignmentService.swift` | | team assignment group names |
| `core_comment_get_comments` | `network/moodle/MoodleCourseApi.kt` | `MoodleAssignmentService.swift` | | submission comments |
| `core_user_update_picture` | `network/moodle/MoodleCourseApi.kt` | `MoodleProfilePictureService.swift` | | profile picture (after `/webservice/upload.php`) |
| `core_user_update_user_preferences` | `network/moodle/MoodleNotificationPreferences.kt` | `MoodleNotificationPreferencesService.swift` | | writes a notification preference |
| `core_message_get_user_notification_preferences` | `network/moodle/MoodleNotificationPreferences.kt` | `MoodleNotificationPreferencesService.swift` | | the notification preferences matrix (asked in `zh_tw` or `en`) |
| `gradereport_user_get_grade_items` | `network/moodle/MoodleCourseApi.kt` | `MoodleGradeService.swift` | | grades |
| `mod_assign_get_assignments` | `network/MoodleService.kt` | `MoodleAssignmentService.swift` | `syncjobs/moodle_client.py` | assignments, with `capabilities[0]=mod/assign:submit` so a TA's courses return none |
| `mod_assign_get_submission_status` | `network/MoodleService.kt`, `network/moodle/MoodleCourseApi.kt` | `MoodleAssignmentService.swift` | `syncjobs/moodle_client.py` | submitted or not, extension, grade, feedback |
| `mod_forum_get_forums_by_courses` | `network/moodle/MoodleCourseApi.kt` | `MoodleForumService.swift` | `syncjobs/moodle_client.py` | forums; `type=news` is Announcements |
| `mod_forum_get_forum_discussions` | `network/moodle/MoodleCourseApi.kt` | `MoodleForumService.swift` | `syncjobs/moodle_client.py`, `course_announcements/history.py` | discussions, 20 a page |
| `mod_forum_get_discussion_posts` | `network/moodle/MoodleCourseApi.kt` | `MoodleForumService.swift` | | a discussion's posts |
| `mod_forum_view_forum_discussion` | `network/moodle/MoodleCourseApi.kt` | `MoodleForumService.swift` | | marks a discussion read |
| `mod_resource_view_resource` | `data/moodle/MoodleLogic.kt` | `MoodleCourseContentsService.swift` | | logs a file view |
| `mod_folder_view_folder` | `data/moodle/MoodleLogic.kt` | `MoodleCourseContentsService.swift` | | logs a folder view |
| `mod_url_view_url` | `data/moodle/MoodleLogic.kt` | `MoodleCourseContentsService.swift` | | logs a link view |
| `tool_mobile_get_autologin_key` | `network/moodle/MoodleAutologin.kt` | `MoodleAutologinService.swift` | | the browser's auto-login key; needs the private token, HTTPS and a `MoodleMobile` user agent |

Android paths are under `app/src/main/java/org/ntust/app/tigerduck/`. iOS paths are under
`swift/TigerDuck/School/Moodle/`. Backend paths are under `server/`.

**Not used by any shipped code:**
- `mod_quiz_*`, `core_calendar_*` and `message_popup_*`;
- the assignment write functions (`mod_assign_save_submission`, `submit_for_grading` and others);
- the forum write functions.

The iOS repo's `api-poc/` probes some of them; it doesn't ship. Quizzes and calendar
events reach the apps only as grade items and assignment due dates.

### Testing the apps without a function

`./moodle token <user> --without=<function>,...` gives a token for the service
`tdmoodle_without`: `moodle_mobile_app` less those functions. Its site info leaves them out,
and calling one answers `accessexception`, as a site that took it out of the service would.
`./moodle app android --without=<function>,...` puts such a token in the Android debug
build. For example, without `mod_forum_get_discussion_posts` the app should keep the
Announcements row and hide general forums. The service is shared, so the last `--without`
sets its list for all its tokens; a normal token (no `--without`) is unaffected.

- The functions to leave out must be in `moodle_mobile_app`'s own function list.
- The command only touches a `tdmoodle_without` service it made (that short name, its name
  `TigerDuck test: moodle_mobile_app without some functions`, no plugin component); it
  refuses any other. It rebuilds the function list in one transaction under a lock, and
  copies `moodle_mobile_app`'s download and upload settings.
- It refuses the users the normal path refuses (suspended, deleted, unconfirmed, `nologin`)
  and site admins. It reuses the user's valid token for the service; a new one lasts 30 days
  (it says until when on stderr). Expired ones are deleted, and so are ones without an end
  date (an earlier version of the command made those).

Checked 2026-12-13: with `--without=mod_forum_get_discussion_posts,core_comment_get_comments`
site info lists 435 functions without those two, and the private access key is still there.

## Pages and endpoints (12)

| Path | Who | What for |
|---|---|---|
| `/webservice/rest/server.php` | Android, iOS, backend | every web service call |
| `/webservice/upload.php` | Android, iOS | the profile picture upload |
| `/webservice/pluginfile.php` | Android, iOS | files, with the token |
| `/tokenpluginfile.php` | Android, iOS | files, with `userprivateaccesskey` |
| `/pluginfile.php` | Android, iOS | files in a browser session, member pictures (`/user/icon/`) |
| `/admin/tool/mobile/launch.php` | Android, iOS | sign-in: hands back `moodlemobile://token=<base64>` |
| `/admin/tool/mobile/autologin.php` | Android, iOS | the browser's auto-login with a key |
| `/user/edit.php` | Android, iOS | the website sign-in check (its edit form means signed in) |
| `/login/logout.php` | Android, iOS | the in-app browser hides links to it |
| `/course/view.php` | Android, iOS | open a course |
| `/mod/assign/view.php` | Android, iOS, backend | open an assignment (the backend stores the link) |
| `/mod/forum/view.php` | Android, iOS | open a forum |

NTUST also sends the apps through `/auth/oidc/` and the school's SSO
(`ssoam2.ntust.edu.tw`). This server has no SSO, on purpose: the apps' SSO automation
only posts to NTUST's sign-in host, so a local SSO would never be used. It signs in with
Moodle's own form at `launch.php`, and the Android debug build takes the token pair
instead (devices.md).

## Settings the apps depend on

| Setting | Value | Why |
|---|---|---|
| `enablewebservices`, `enablemobilewebservice` | 1 | the REST server and `moodle_mobile_app` |
| `tool_mobile` `typeoflogin` | 3 | `launch.php` in an embedded browser |
| HTTPS | required | `tool_mobile_get_autologin_key` throws `httpsrequired`; `launch.php` gives the private token only over HTTPS |
| `lang` | zh_tw (pack installed) | the notification preferences are asked in `zh_tw` |
| `timezone` | Asia/Taipei | the apps convert epoch seconds themselves; Taipei matches NTUST |

## Keeping this up to date

**When an app or the backend starts calling a new function or page:**

1. Find every name:
   ```bash
   git -C tigerduck-app-android grep -hoP '"\K(core|mod|gradereport|tool|message)_[a-z0-9_]+(?=")' origin/dev -- app/src/main | sort -u
   grep -rhoE '"(core|mod|gradereport|tool|message)_[a-z0-9_]+"' tigerduck-app/swift/TigerDuck --include='*.swift' | sort -u
   git -C tigerduck-backend grep -hoP "(core|mod|gradereport|tool)_[a-z0-9_]+" origin/main -- server | sort -u
   ```
   iOS's list also holds notification preference keys (`mod_assign_assign_notification` and similar), which aren't functions. The backend's holds names from comments.
2. Add each new one to `php/app-functions.php` (or a page to `$pages` in `php/app-api.php`), and to the tables above.
3. Run `./moodle api-check`. Add seed data for the new feature to `./moodle seed` (docs/seed.md).

**After an NTUST upgrade:** follow ntust-version.md to move this server to NTUST's new
build, then run `./moodle api-check`. A function can be removed or renamed upstream
(check Moodle's `lib/upgrade.txt` and `*/upgrade.txt` for "deprecated" and "removed").

**Comparing with NTUST:** a developer can call `core_webservice_get_site_info` with their
own NTUST token and compare its `functions` names with the list above. Only the names
matter. The answer contains your name, user id and private access key, so never commit
or share it. Without a token, NTUST's public config (`tool_mobile_get_public_config`,
no login) only shows that `enablemobilewebservice` is on; an admin can still take single
functions out of the service, which only a token's site info would show.
