<?php
// Notification preferences: "disabled" has every notification turned off (emailstop), and the
// site locks the email processor for assignment notifications, so the apps' preference
// editor shows a locked switch. The lock is a site setting: the seed records its earlier
// value, and cleanup::remove() (on --remove and before a re-seed) puts that back.

namespace tdseed;

defined('MOODLE_INTERNAL') || die();

final class prefs extends area {
    /** The site setting this area turns on (plugin "message"). */
    const LOCKED = 'email_provider_mod_assign_assign_notification_locked';

    public function seed(): string {
        global $DB;
        $DB->set_field('user', 'emailstop', 1, ['id' => $this->s->user('disabled')->id]);
        $previous = get_config('message', self::LOCKED);
        if ((string) $previous !== '1') {
            set_config(self::LOCKED, 1, 'message');
            $this->s->created['config'][] = ['plugin' => 'message', 'name' => self::LOCKED, 'value' => '1',
                'previous' => $previous === false ? null : (string) $previous];
            $was = $previous === false ? 'unset' : "'$previous'";
        } else {
            $was = "already on; the seed leaves it as it finds it";
        }
        $this->s->facts['locked'] = self::LOCKED;
        return 'disableall for ' . $this->s->user('disabled')->username
            . ", email locked for mod_assign assign_notification (message/" . self::LOCKED . ", was $was)";
    }
}
