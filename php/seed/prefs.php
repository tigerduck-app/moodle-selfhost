<?php
// Notification preferences: "disabled" has every notification turned off (emailstop), and the
// site locks the email processor for assignment notifications, so the apps' preference
// editor shows a locked switch and a write to it is declined.

namespace tdseed;

defined('MOODLE_INTERNAL') || die();

final class prefs extends area {
    /** The site setting this area turns on and leaves on (plugin "message"). */
    const LOCKED = 'email_provider_mod_assign_assign_notification_locked';

    public function seed(): string {
        global $DB;
        $DB->set_field('user', 'emailstop', 1, ['id' => $this->s->user('disabled')->id]);
        if (!get_config('message', self::LOCKED)) {
            set_config(self::LOCKED, 1, 'message');
        }
        $this->s->facts['locked'] = self::LOCKED;
        return 'disableall for b11307012, email locked for mod_assign assign_notification (message/' . self::LOCKED . ')';
    }
}
