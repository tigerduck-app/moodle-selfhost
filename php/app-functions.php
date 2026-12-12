<?php
// The Moodle web service functions the TigerDuck apps and backend call, with who calls them:
// A = Android, I = iOS, B = backend. The one list: php/app-api.php (./moodle api-check) and the
// seed's check (php/seed/check.php) both read it. Keep it in step with docs/app-api.md.
//
//   $functions = require('/opt/tdmoodle/app-functions.php');

return [
    'core_webservice_get_site_info' => 'AIB',
    'core_enrol_get_users_courses' => 'AIB',
    'core_enrol_get_enrolled_users' => 'AI',
    'core_course_get_contents' => 'AI',
    'core_course_get_courses_by_field' => 'AI',
    'core_group_get_course_user_groups' => 'AI',
    'core_comment_get_comments' => 'AI',
    'core_user_update_picture' => 'AI',
    'core_user_update_user_preferences' => 'AI',
    'core_message_get_user_notification_preferences' => 'AI',
    'gradereport_user_get_grade_items' => 'AI',
    'mod_assign_get_assignments' => 'AIB',
    'mod_assign_get_submission_status' => 'AIB',
    'mod_forum_get_forums_by_courses' => 'AIB',
    'mod_forum_get_forum_discussions' => 'AIB',
    'mod_forum_get_discussion_posts' => 'AI',
    'mod_forum_view_forum_discussion' => 'AI',
    'mod_resource_view_resource' => 'AI',
    'mod_folder_view_folder' => 'AI',
    'mod_url_view_url' => 'AI',
    'tool_mobile_get_autologin_key' => 'AI',
];
