# Test data (`./moodle seed`)

`./moodle seed` fills the site with users, NTUST-style terms and courses, and activities in the
states the TigerDuck apps and backend branch on. Every item exists to hit one branch of the
apps' Moodle parsing, and its name says which case it is.

```bash
./moodle seed              # remove the earlier seed, then seed again (about 10 s)
./moodle seed --check      # seed, then check it through the apps' web service calls
./moodle seed --check-only # check the existing seed
./moodle seed --list       # print the seeded users and courses
./moodle seed --remove     # remove the seed
```

| Option | What it does |
|---|---|
| `--me=<ID>` | The main student gets this student ID: username `lower(ID)`, full name `<ID> @ 測試學生`, ID number `<ID>`. Default `B11307001` (`B11307001 @ 王小明`). |
| `--term=<code>` | The current term, e.g. `1151`, `1152` or `115H`. Default: from today in Taipei (Feb-Jun spring `(Y-1912)2`, Jul-Aug summer `(Y-1912)H`, Sep-Dec fall `(Y-1911)1`, Jan fall of the year before). |
| `--volume` | Also make the heavy data (below). About 30 s more, and the next seed takes about 25 s more to remove it. |
| `--check` | After seeding, call the web service functions the apps use, as the main student, and print one PASS or FAIL line per expectation. Exits 1 on any FAIL. |
| `--check-only` | Only the check, on the existing seed. It needs a seed under 3 days old (below). |
| `--list`, `--remove` | Print the seed; remove it. |
| `--by-markers` | With `./moodle seed` or `--remove`: remove by the seed's markers alone (below). Needed when there's no record of what the seed made. |

All dates are relative to the moment you seed, so re-seed to refresh them ("due in 1 hour" is only
true for an hour). Re-seeding removes the earlier seed first.

Before it removes anything, a seed checks the names it will take: the password on stdin is
there, every username it will make is free (`--me` may not give a username the seed uses for
another user, for example `--me=B11307002`, the name-then-ID fixture, nor one of a user the
seed didn't make), and so is every course shortname and idnumber, volume courses included (a
seed course you moved out of the seed categories stops it, for example). Other failures, such
as a Moodle error while seeding, come after the earlier seed is gone: fix the cause and seed
again.

One seed runs at a time: a Moodle lock (`tdseed`) covers those checks, removing the earlier
seed, making the new one and saving its final record; `--remove` takes it too. A second
`./moodle seed` waits 10 seconds, then gives up. With `--check`, the check runs after the lock
is released.

### What a re-seed or `--remove` removes

The seed records what it makes in its saved state (`config_plugins`, plugin `tdseed`): the ids of
its categories, courses and users, and the site setting it changed with its earlier value. It
saves the record right after it makes each of those, and again after each area. So a seed that
stops on an error, PHP's or Moodle's, leaves a complete record; a killed process (`kill -9`, a
stopped container) may miss the one object it was making, which the next seed's checks then
name (remove it with `--remove --by-markers`).

Removing deletes only recorded ids that still carry the seed's markers: categories whose
idnumber starts with `tdseed`, courses in those categories, users with an
`@seed.tigerduck.test` email. So a course you add to a seed category, or a user you give a seed
email, stays. A seed category that isn't empty afterwards is kept, with a warning, and the next
seed reuses it. Empty means none of what deleting a category takes with it: courses,
subcategories, cohorts, content bank items, question categories, role assignments, category
events. Users Moodle refuses to delete (a site admin, the guest) are kept and named.

**Without a record** (a seed from before 2026-12-13, or a lost record), the seed lists what
carries its markers and stops; nothing is removed. Add `--by-markers` (to `./moodle seed` or
`./moodle seed --remove`) to remove it: the category tree `tdseed`, the courses in it whose
shortname the seed uses (for the recorded term and every term category, volume included),
and every user with an `@seed.tigerduck.test` email. A course someone added to a seed category
stays, with its category. An old seed's email lock, which it didn't record, goes back to
Moodle's default `0` if it's still `1`. `--by-markers` with a record removes by markers too.

It also removes, by marker rather than by id: the assignments' extension events (user events,
course 0, which deleting a course leaves behind), notifications to the seed users it deleted,
main's interest tags when nothing else uses them, draft files whose author is `TigerDuck seed`,
calendar events whose uuid is `tdseed`, and the record. Custom roles
(`auditor_student`, `tdseed_visitor`) and the profile fields (`tdseed_*`) stay for reuse.

## Signing in

All seed users are non-admins with manual accounts and the same password, stored in
`secrets/seed-password` (made on the first seed, mode 600). Emails are `<username>@seed.tigerduck.test`.

```bash
./moodle token b11307001            # web service token, for curl or the backend
./moodle token b11307001 --private  # token and private token (what launch.php gives the app)
```

For the app login flow, open `launch.php` as in the [README](../README.en.md#settings-applied-after-install)
and sign in with the username and the seed password.

| Key | Username | Full name | ID number | Time zone | Notes |
|---|---|---|---|---|---|
| main | `b11307001` | `B11307001 @ 王小明` | `B11307001` | Asia/Taipei | The account to sign in as. Uploaded picture, 5 custom profile fields, interests, forum tracking on. |
| suffix | `b11307002` | `李小華 B11307002@` | ` b11307002 ` (padded) | server default | Name-then-ID form. Email hidden (`maildisplay` 0). Profile fields. |
| noid | `visitor01` | `Visiting Scholar` | (empty) | UTC | No `@` form. "Other" roles in DS: `manager` (no name) and `tdseed_visitor` (named). |
| grad | `m11201001` | `M11201001 @ 陳研究` | `M11201001` | UTC | Graduate ID, department 01. In no COLIST group. |
| phd | `d11302001` | `D11302001 @ 林博士` | `D11302001` | America/Los_Angeles | Student and TA in DS (two roles). |
| emoji | `b11399004` | `B11399004 @ 🐯 Tiger Duck` | `B11399004` | | Department 99 (not in the table). Author of the deleted post. |
| amp | `b11307005` | `B11307005 @ A&B` + 60 Chinese characters | `B11307005` | | `&` in the name. |
| mismatch | `b11307006` | `B11307006 @ 張三` | `B11307099` | | ID number disagrees with the name. |
| twoat | `b11307007` | `B11307007 @ x@y` | (empty) | | Second `@`: the ID is before the first. |
| auditor | `b11307008` | `B11307008 @ 旁聽生` | `B11307008` | | Custom role `auditor_student` in DS. |
| suspended | `b11307009` | `B11307009 @ 停修生` | `B11307009` | | Suspended enrolment in DS. |
| ta | `m11307010` | `M11307010 @ 助教小美` | `M11307010` | | Non-editing teacher (`teacher`) in DS, student in ALG. |
| teacher | `t00001` | `T00001 @ 鴨老師` | (empty) | | `editingteacher` everywhere; author of the announcements and grades. |
| teammate | `b11307011` | `B11307011 @ 組員阿德` | `B11307011` | | Main's team partner in COLIST (group 第一組). |
| disabled | `b11307012` | `B11307012 @ 通知全關` | `B11307012` | | `emailstop` = 1: "disable notifications". Enrolled in DS with no role. |

Moodle builds full names as first name + " " + last name (the site's default `fullnamedisplay`),
so `B11307001 @` / `王小明` gives `B11307001 @ 王小明`.

## Terms and courses

Term codes below are for the current term 1151 (2026-12-13); with another `--term` they shift.
The categories are `TigerDuck seed` > `115.1`, `114.H`, `114.2`, `114.1`, `115.2`, `Lifecycle`,
`Shells` (and `Volume`). The course ID number is the join key the apps use.

| Key | ID number | Full name (shortened) | Case |
|---|---|---|---|
| DS | `1151CS3005301` | `115.1 CS3005301 資料結構 Data Structures` | Happy path, `weeks` format from the term start. The showcase: assignments, forums, materials, grades, the role matrix. |
| PRIV | `1151CS5164701` | `115.1【資工系】CS5164701 隱私資訊安全 …` | Bracket form (Android takes `隱私資訊安全`, iOS the whole name). `topics` with dated section names. Assignments that take no submission. Letter grades. Summary equals the full name (hidden). Empty news forum. |
| COLIST | `1151AS5140701` | `115.1【半導體研究所】AS5140701 … / 【資工系】CS5140701 …` | Co-listed: aliases `AS5140701` and `CS5140701`. Separate groups (forced). Team assignments. Percentage grades. News with exactly 20 discussions. |
| ML | `1151CS5150701` | `115.1【資工系】CS5150701 機器學習 / 【臺大】3N1010003 機器學習` | NTU alias `3N1010003`. Real (percentage) grades. 40 news discussions, 25 pinned; a second news forum. Summary of only digits and punctuation (hidden). |
| NIGHT | `11513CS3003302` | `115.1【資工系(進修)】3CS3003302 離散數學` | Night school; no false alias `CS3003302`. Main is the only participant (no Members row). Summary is the ID number (hidden). |
| VLSI | `1151EE5428701` | `115.1 EE5428701 INTRODUCTION TO VLSI CAD FPGA ASIC HTML5 SQL92 超大型積體電路` | Alias traps; Android's course name quirk. Summary is a real HTML paragraph with emoji. |
| ALG | `1151CS2001301` | `115.1 CS2001301 演算法 Algorithms` | Main is a non-editing teacher (TA); its 3 assignments must not reach main's Home. |
| PE | `1151PE139B022` | `115.1 PE139B022 體育-羽球 Badminton` | `showgrades` = 0 (grades error path); students may not view participants (members error path). |
| SH-EMPTY | (empty) | `Department Notices` | Shell without ID number; start date 0. |
| SH-MISC | `1151MISC` | `115.1 系務公告 Misc …` | Term prefix, no course number: course number `MISC`. |
| SH-NOPREFIX | `ABCD` | `無學期代碼 No term prefix …` | Four characters: no prefix. |
| SH-BADPREFIX | `11a1CS1001001` | `錯誤學期代碼 Bad term prefix 11a1` | Letter among the year digits: no prefix. |
| SH-LOWER | `1151cs3005301` | `115.1 小寫課號 Lowercase course number` | Lowercase course number joins nothing. |
| SH-FULLWIDTH | `１１５１CS3005301` | `全形學期代碼 Fullwidth term prefix` | Fullwidth digits: no prefix on Android; iOS and the backend may accept them. |
| DS-OLD | `1142CS3005301` | `114.2 CS3005301 資料結構 … (retaken)` | Retaken course, older start date, one old graded assignment. |
| SUMMER-LOWER | `114hGD3115301` | `114.H GD3115301 暑修微積分 Summer Calculus` | Summer prefix in lowercase. |
| SUMMER-UPPER | `114HGD3115302` | `114.H GD3115302 暑修物理 Summer Physics` | Summer prefix in uppercase. |
| PAST | `1141CS1001301` | `114.1 CS1001301 計算機概論 …` | Past term. |
| NEXT | `1152CS4002301` | `115.2 CS4002301 計算機網路 …` | Next term, active enrolment. |
| NEXT-LATER | `1152CS4001301` | `115.2 CS4001301 作業系統 …` | Next term, enrolment starts in 30 days: Moodle leaves it out until then. |
| L-HIDDEN | `1151CS3009901` | `… 隱藏課程 Hidden course` | Course hidden from students. |
| L-ENDED | `1151CS3009902` | `… 選課已結束 Enrolment ended` | Enrolment ended yesterday. |
| L-SUSPENDED | `1151CS3009903` | `… 停修 Suspended enrolment` | Suspended enrolment. |
| L-NOROLE | `1151CS3009904` | `… 無角色 Enrolled, no role` | Enrolled, student role removed. |
| L-SELF | `1151CS3009905` | `… 自行選課 Self enrolment with key …` | Self enrolment with key `tdseed`; main is not enrolled. |

Each shell and lifecycle course has one assignment (due in 2 or 3 days) and the shells one news
discussion: none of them should reach main's Home, except that `1151MISC` counts as this term's
course when the class table is empty.

## Assignments

DS (main is a student; dates from the seed time; online text and file submissions on):

| Key | Name | Case and expected app state |
|---|---|---|
| A01 | `HW 1 Not open yet 尚未開放` | Opens in 1 day, due in 8: not open yet, not closed. |
| A02-A05 | `HW 2 Due in 1 hour`, `HW 3 Due in 25 hours`, `HW 4 Due in 49 hours`, `HW 5 Due in 30 days` | Pending; reminder offsets. |
| A06-A08 | `HW 9`, `HW 10`, `HW 2` | Natural sort; a title that is a prefix of another. |
| A09 | `Draft saved 草稿` | Drafts required; main saved a draft: status `draft`, not done. |
| A10 | `Submitted on time 準時繳交` | SUBMITTED. |
| A11 | `Submitted late 遲交` | Due 2 days ago, submitted 1 day ago: SUBMITTED_LATE. |
| A12 | `Overdue, late allowed 逾期可補交` | Past due, no cutoff: OVERDUE_ACCEPTABLE. |
| A13 | `Overdue, cutoff tomorrow 逾期截止明天` | Past due, cutoff tomorrow: OVERDUE_ACCEPTABLE. |
| A14 | `Closed, past cutoff 已截止` | Past the cutoff: OVERDUE_REJECTED; `canedit` false, so Android skips it for 24 h. |
| A15 | `Extension past cutoff 延期` | Extension to +2 days, after the cutoff: due and cutoff move. |
| A16 | `Extension earlier than due (ignored)` | Extension +1 day, due +4 days: ignored. Moodle refuses such an extension, so the seed writes it to the user flags. |
| A17 | `No due date 無截止日` | `duedate` 0. |
| A18 | `No due date + extension` | `duedate` 0, extension +3 days: the extension is the due date. |
| A19 | `Reopened 重新開放` | Submitted, graded 40, reopened (manual, 3 attempts): `reopened`. |
| A20 | `Locked submission 鎖定` | `locked` true: no reminders. |
| A21 | `Graded 85/100 with feedback` | `85.00 / 100.00` and a feedback comment with a link. |
| A22, A23 | `Due 23:59 tonight (Taipei)`, `Due 00:00 tomorrow (Taipei)` | Calendar day boundary in Taipei time. |
| A24 | `Due in 35 minutes` | Only the 30-minute reminder arms. |
| A25 | `Name &amp; &lt;b&gt;stress&lt;/b&gt; 🐯 名稱很長…` (115 characters) | Entities in the name; intro with a table, a 6-deep list, an `@@PLUGINFILE@@` image, an external image, `<script>`; 5 intro attachments (pdf, zip, docx, `.xyz`, Chinese name with spaces). |
| A26 | `Online text + file submitted` | Online text with an inline image, and two files (one `報告 🐯 final v2.pdf`). |
| A27 | `25 submission comments` | 25 comments by the teacher and main (pages of 15). |
| A28 | `Hidden from students 隱藏` | Hidden: must not appear. |
| A29 | `User override 個人覆寫` | Due +2 days; main's override: due +6, cutoff +8. |
| A31 | `Restricted until next week 限制存取` | Date restriction (shown greyed out on the web): not returned to main. |

PRIV (no submission plugin, so `nosubmissions` = 1): N1 `Offline exam (ungraded) 期中考`,
N2 `Offline exam graded 81` (shows as the letter `B-`), N3 `Gradebook-only grade` (77 typed in the
gradebook; the assignment says not graded), N4 `Offline, no due date`, N5 `Offline + extension`,
N6 `Offline + cutoff`, N7 `Offline graded via scale` (scale `可,良,優`, graded 優).

COLIST: T1 `Team: teammate submitted 組員已交` (team submission by the teammate for 第一組), T2
`Team: all must submit 全員需繳` (the teammate submitted, main did not: team stays draft), T3
`Team: no group 未分組` (main is in no group of its grouping, so main's team is the default group
0; nothing is submitted), A30 `Group override 群組覆寫` (due +2
days; 第一組 override +5). Main is in two groups (第一組 &amp; Friends, 第二組、測試); the team
assignments use a grouping that holds only one of them, so Moodle can pick main's team.

## Forums

| Where | What |
|---|---|
| DS Announcements | 22 discussions; main sees 21 (pages of 20 and 1): 2 pinned; `下週三(M/D)停課 補課另行通知` and `Class cancelled next Wednesday (M/D)` with next Wednesday's date; attachments (pdf, 0-byte `empty.txt`, `中文 檔名 🐯.pdf`); LaTeX; HTML stress (table, YouTube iframe, data-URI image, `<script>`, relative link); subject `Q&amp;A &lt;b&gt;`; `<p></p>` message; a timed post (shows in 3 days); a post to 甲組 Group A (main isn't in it); emoji subject; a 255-character subject (the column limit); an inline image. Every other one is marked read for main. |
| DS 討論區 General | One discussion: replies 1 to 6 deep, a sibling with attachments, an edited reply, a deleted post with two replies under it, and a second post with parent 0. |
| DS others | Q&A (main hasn't posted), each-user, single simple discussion, an empty forum (hidden by the apps), a general forum named `公告`. |
| COLIST, ML | 20 discussions; 40 with 25 pinned, plus a second news forum with one. |
| PRIV | An empty news forum (no Announcements row). |

All seed posts are marked as mailed, so `./moodle cron` sends no forum mail for them.

## Materials (DS)

Section 0: `Syllabus 課程大綱.pdf`. Section 1 (`Week &amp; Review`): pdf, pptx, xlsx, docx, zip, 7z,
csv, md, txt. Section 2: mp4, mov, mp3, heic, svg, html, no extension, `.xyz`, a resource with two
files, one whose file was removed, an HTML/emoji/long name. Section 3: a folder of 30 files with
`/week1/notes.pdf` and `/week2/notes.pdf`, an empty folder, URLs (UTF-8 path, http, ftp (named "Moodle keeps it; the apps drop it"), mailto,
javascript, YouTube, 600 characters). Section 4: only label, page, book, quiz (one question, opens
in 1 day, closes in 8), choice, glossary. Section 5: hidden, with a file. Section 6: a
date-restricted file, a hidden file, a visible file and a label. Section 7: a 255-character name
(the column limit). Section 8: the assignments. Files are small placeholders (real PDF, PNG, SVG
and ZIP; a few bytes otherwise).

PRIV's 18 sections are named `第1週 9/14 - 9/20`, `9/21 - 9/27`, `第3週`, `Quiz 1/2`,
`第5週 10月12日`, `10／19 - 10／25`, …, `12/28 - 1/3`, `1/4 - 1/10`, `期末考 Final exam`
(dates from the term's first Monday), each with one file.

## Grades

DS (Real): `期中考 Midterm` 85.5 with HTML feedback, `Quiz 0` 0, `Extra credit 加分` 5 (extra
credit), `Penalty` -3.5 (range -10 to 0), `Hidden item`, `Hidden until` (+7 days), `Ungraded`,
`Labs 實驗` category with Lab 1 and Lab 2, `Participation 參與 (scale)` 優, an item named with
entities, and the graded assignments (A19 40, A21 85). The course total shows without its hidden
items (course setting; Moodle's default would show students `-`). PRIV: Letter. COLIST:
Percentage. ML: Real (percentage). PE: gradebook hidden from students.

## Notification preferences

`b11307012` has every notification off (`emailstop` = 1). The seed locks the email processor for
assignment notifications site-wide: config `email_provider_mod_assign_assign_notification_locked`
= 1 in plugin `message`. It records the earlier value (Moodle's install default is `0`) and puts
it back on `--remove` and before a re-seed, as long as the setting still has the seed's `1`; if
someone changed it since, it stays as they left it. If it was already `1`, the seed doesn't
take it over.

## Volume (`--volume`)

A `Volume` category with 100 courses over 8 terms (main enrolled in all, ID numbers like
`1151VL1000001`), 300 assignments over 12 of them, a news forum with 1000 discussions, a course
with 200 students (`vol0001`-`vol0200`, seed password), a folder of 300 files in 6 subfolders, and
resources of 101 and 150 MiB (made on the fly; run `./moodle cron` after `--remove` to free the
disk space).

## The check

`./moodle seed --check` runs the functions the apps call (`core_enrol_get_users_courses`,
`mod_assign_get_assignments` with `capabilities[0]=mod/assign:submit`,
`mod_assign_get_submission_status`, the forum, contents, grades, members, comments and preference
functions) as the main student, in a second PHP process that runs as a web service server: a
`moodle_mobile_app` token, filters on, file URLs rewritten. It prints one line per expectation
(108 normally, 113 with `--volume`) and exits 1 on any FAIL. The expectations assert what Moodle
does, so a FAIL after a Moodle upgrade means Moodle changed, and the list below needs updating.
The functions the apps call come from `php/app-functions.php`, the list `./moodle api-check`
uses too.

The expectations are for a fresh seed: the seed's data is relative to the moment it ran, and the
first thing to move on is the timed post, which opens 3 days after seeding (then the restrictions
at 7 days). So `--check-only` on a seed 3 days old or more prints a single FAIL, "the seed is
from …; re-seed", instead of a page of misleading ones. The check writes one preference of
main's (the locked one, as the apps would), reads it back, and puts main's own value back.

## What Moodle 4.5 actually does

Checked on this server (4.5.15+, the NTUST build) with `./moodle seed --check`, as the main student.

Course list (`core_enrol_get_users_courses`):
- Leaves out a hidden course, an enrolment whose `timeend` has passed, a suspended enrolment, and
  an enrolment whose `timestart` is in the future (all through `enrol_get_users_courses` with
  "only active"). So a future-term course appears only once its enrolment starts.
- Keeps a course where the student is enrolled without any role: Moodle checks the enrolment, not
  roles.
- Returns all courses in one answer (120 with `--volume`); no paging.

Assignments (`mod_assign_get_assignments`, `capabilities[0]=mod/assign:submit`):
- A course where the student lacks `mod/assign:submit` (ALG, main is a TA) is left out of
  `courses`, with no warning.
- A hidden assignment and one restricted by date are both left out, each with a warning
  `item = module`, `itemid = cmid`.
- `duedate` and `cutoffdate` already include the user override (A29: +6/+8 days instead of +2) and
  the group override of the student's group (A30: +5 days).
- The intro is formatted with `noclean`: `<script>` comes back as written. `@@PLUGINFILE@@` becomes
  a `webservice/pluginfile.php` URL. The name keeps its entities (`Name &amp; &lt;b&gt;…`).

Submission status (`mod_assign_get_submission_status`):
- `draft`, `submitted`, `reopened` (new attempt after a manual reopen), `locked` true, and
  `extensionduedate` as stored, even when it is earlier than the due date (A16; Moodle's own
  extension API refuses that, the web service doesn't check).
- Past the cutoff: `canedit` false, `cansubmit` false.
- Online text comes back with `webservice/pluginfile.php` URLs, not `@@PLUGINFILE@@`.
- No submission plugins: a grade typed in the gradebook shows in `feedback.gradefordisplay` (`C+`
  in PRIV's letters) while `gradingstatus` stays `notgraded`. Scale grades show the scale word.
- Team submission: when the teammate submits (all-members not required), Moodle also marks each
  member's own submission submitted. With "all members must submit", the team record stays
  `draft` and main has no own record. A student in no group of the grouping gets no
  `submissiongroup` and `usergroups = []`; the group-0 team record is created on the first status
  call, and later calls show it as `new`.
- `core_comment_get_comments` pages comments 15 at a time: `count` 25, pages of 15 and 10.

Forums:
- `numdiscussions` and `unreadpostscount` don't count a timed post before its `timestart`, and
  `mod_forum_get_forum_discussions` doesn't list it (22 made, 21 counted and listed).
- In a course without group mode, a discussion posted to a group is listed to everyone, with its
  `groupid`.
- Pinned discussions come first.
- A deleted post (`deleted` = 1, as a privacy delete leaves it) comes back with `isdeleted` true,
  subject `This forum post has been removed` and message `The content of this forum post has been
  removed and can no longer be accessed.`; its replies stay in the thread.
- A second post with `parent` 0 in a discussion comes back with `hasparent` false.
- `forum_get_course_forum()` (how Moodle makes the news forum) doesn't make the module context;
  until something does, the forum functions answer "Unable to find forum". The seed makes it.

Course contents (`core_course_get_contents`):
- A module restricted by date comes back with `uservisible` false, no `contents`, and
  `availabilityinfo` "Available from …".
- A hidden module and a hidden section are left out (the course's hidden sections are "completely
  invisible", Moodle's default).
- Label, page, book, quiz, choice and glossary modules are all in the answer.
- URL modules with `javascript:` and `mailto:` come back with no `contents`; `ftp:` comes back with
  its `fileurl`.
- A resource lists its main file first; a resource whose file was removed has `contents = []`.
- Section names come back as stored: `Week &amp; Review`.

Grades (`gradereport_user_get_grade_items`):
- A graded zero is `0.00` with `graderaw` 0.
- A grade below the pass grade gets a Fail icon in `gradeformatted`:
  `<i class="icon fa fa-xmark text-danger fa-fw inline" title="Fail" …></i>-3.50`.
- A hidden item is left out of the student's report; a "hidden until" item comes back with
  `gradeishidden` true, `gradeformatted` `-` and no `graderaw`.
- A course total that contains hidden items shows `-` to students unless the course shows totals
  without them.
- Display types: Letter `A`, Percentage `92.00 %`, Real (percentage) `88.25 (88.25 %)`.
- `showgrades` = 0: error `nopermissiontoviewgrades`.

Members (`core_enrol_get_enrolled_users`):
- Participants prohibited for students: error `nopermissions`.
- Separate groups (forced): a student sees only the members of their own groups (main and the
  teammate; not the teacher).
- Suspended students and users without a role are listed; the latter with `roles = []`. Standard
  roles have an empty `name`; a custom role has its name.
- A student gets only their own `idnumber`; other rows have none (identity fields need
  `moodle/site:viewuseridentity`). So for classmates the apps fall back to the ID in the full name.
- Email follows `maildisplay` (hidden for 0, shown to course members by default). Names come back
  raw (`A&B`, not `A&amp;B`).

Notification preferences:
- `disableall` is an int (`1` for a user with `emailstop`), not a boolean.
- The locked email processor comes back with `locked` true.
- `core_user_update_user_preferences` accepts a write to the locked preference
  (`message_provider_mod_assign_assign_notification_enabled`), returns `null` and no warnings,
  and keeps the value: Moodle enforces locks when sending, not when saving. (The check restores
  main's own value.)

Removing:
- Deleting a course leaves its assignments' extension events (user events, course 0) behind; the
  seed deletes them first. Deleted users stay as `deleted = 1` rows with their user contexts, and
  Moodle keeps notifications to them; the seed deletes the seed users' notifications. Logs and
  grade history keep their rows, as with any deletion in Moodle.
- Course deletion normally goes through the recycle bin (a backup per course); the seed turns the
  bin off for its own run, so a re-seed takes seconds and leaves no backups.
