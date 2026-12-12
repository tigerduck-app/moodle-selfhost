<?php
// The seed run: holds what the areas made (keyed the way docs/seed.md names the cases) and
// runs the areas in order. Each area is a class in php/seed/<area>.php.

namespace tdseed;

defined('MOODLE_INTERNAL') || die();

final class seeder {
    public \testing_data_generator $gen;

    /** Current term code (e.g. 1151) and the terms around it. */
    public string $cur;
    public string $next;
    /** @var string[] the three previous terms, newest first (1151: 114H, 1142, 1141) */
    public array $prev;

    /** @var \stdClass[] users by key (main, suffix, noid, ...) */
    public array $users = [];
    /** @var \stdClass[] courses by key (DS, PRIV, ...) */
    public array $courses = [];
    /** @var int[] category ids by key */
    public array $categories = [];
    /** @var int[] role ids by shortname */
    public array $roles = [];
    /** @var int[] group and grouping ids by key */
    public array $groups = [];
    /** @var \stdClass[] assignment instances (with cmid) by key (A01, N1, T1, ...) */
    public array $assigns = [];
    /** @var \stdClass[] forums by key (DS-news, ML-news2, ...) */
    public array $forums = [];
    /** @var int[] discussion ids by key */
    public array $discussions = [];
    /** @var int[] course module ids by key (materials) */
    public array $cms = [];
    /** @var int[] grade item ids by key */
    public array $items = [];
    /** @var array extra facts the check needs (expected values) */
    public array $facts = [];
    /**
     * @var array what the seed made, by kind, for cleanup::remove(): 'category', 'course' and
     *      'user' ids, and 'config' (site settings it changed, with their earlier values)
     */
    public array $created = ['category' => [], 'course' => [], 'user' => [], 'config' => []];
    /** Set once run() has saved its final record: the shutdown save then does nothing. */
    private bool $complete = false;

    public function __construct(
        public string $password,
        public int $now,
        public string $me,
        string $term,
        public bool $volume
    ) {
        $this->gen = \phpunit_util::get_data_generator();
        $this->cur = $term;
        $this->next = term::next($term);
        $this->prev = [term::prev($term)];
        $this->prev[] = term::prev($this->prev[0]);
        $this->prev[] = term::prev($this->prev[1]);
    }

    public function run(): void {
        global $CFG;
        // No welcome messages or submission receipts (this run only; the site settings are unchanged).
        $CFG->forced_plugin_settings['enrol_manual']['sendcoursewelcomemessage'] = 0;
        $CFG->forced_plugin_settings['assign']['submissionreceipts'] = 0;
        $areas = [
            new users($this),
            new courses($this),
            new assignments($this),
            new forums($this),
            new contents($this),
            new grades($this),
            new prefs($this),
        ];
        if ($this->volume) {
            $areas[] = new volume($this);
        }
        // Each made() saves the record at once, so an exception or a fatal error loses nothing,
        // and a killed process (SIGKILL, a stopped container) at most the object being made.
        // run() is called under the seed lock, so its final save is too. The shutdown save is
        // for fatal errors only (they skip the finally below); it does nothing after a full run.
        \core_shutdown_manager::register_function(function () {
            if (!$this->complete) {
                $this->save_state();
            }
        });
        try {
            foreach ($areas as $area) {
                $start = microtime(true);
                $summary = $area->seed();
                printf("  %-12s %s (%.1f s)\n", $area->name(), $summary, microtime(true) - $start);
                $this->save_state();
            }
            files::clear_drafts();
        } finally {
            $this->save_state();
            $this->complete = true;
        }
    }

    /** Records something the seed made (a 'category', 'course' or 'user' id) and saves the record. */
    public function made(string $kind, int $id): void {
        $this->created[$kind][] = $id;
        $this->save_state();
    }

    /** Records a site setting the seed changed, with its earlier value (null: unset), and saves. */
    public function changed_config(string $plugin, string $name, string $value, ?string $previous): void {
        $this->created['config'][] = ['plugin' => $plugin, 'name' => $name, 'value' => $value, 'previous' => $previous];
        $this->save_state();
    }

    /** Seconds from the seed time. */
    public function at(int $seconds): int {
        return $this->now + $seconds;
    }

    /** Days from the seed time. */
    public function days(float $days): int {
        return $this->now + (int) round($days * DAYSECS);
    }

    /** A wall-clock time in Taipei relative to the seed time, e.g. "today 23:59" or "tomorrow 00:00". */
    public function taipei(string $modify): int {
        $date = new \DateTime('@' . $this->now);
        $date->setTimezone(new \DateTimeZone(term::TZ));
        $date->modify($modify);
        return $date->getTimestamp();
    }

    /** Runs $fn as $user (a fresh session, as Moodle's generators do), then switches back. */
    public function as_user(\stdClass $user, callable $fn) {
        global $USER;
        $previous = $USER;
        $acting = clone($user);
        unset($acting->description, $acting->access, $acting->preference);
        \core\session\manager::init_empty_session();
        \core\session\manager::set_user($acting);
        try {
            return $fn();
        } finally {
            \core\session\manager::init_empty_session();
            \core\session\manager::set_user($previous);
        }
    }

    public function user(string $key): \stdClass {
        return $this->users[$key] ?? throw new \coding_exception("No seed user '$key'");
    }

    public function course(string $key): \stdClass {
        return $this->courses[$key] ?? throw new \coding_exception("No seed course '$key'");
    }

    /** Saves what the seed made and the ids by key (cleanup, --check). Removed with the seed. */
    public function save_state(): void {
        $ids = fn(array $records) => array_map(fn($r) => is_object($r) ? (int) $r->id : (int) $r, $records);
        $state = [
            'time' => $this->now,
            'term' => $this->cur,
            'volume' => $this->volume,
            'users' => $ids($this->users),
            'courses' => $ids($this->courses),
            'groups' => $this->groups,
            'assigns' => array_map(fn($a) => ['id' => (int) $a->id, 'cmid' => (int) $a->cmid], $this->assigns),
            'forums' => $ids($this->forums),
            'discussions' => $this->discussions,
            'cms' => $this->cms,
            'items' => $this->items,
            'facts' => $this->facts,
            'created' => $this->created,
        ];
        set_config('state', json_encode($state), marker::CONFIG);
    }

    /** The state an earlier seed saved, or null. */
    public static function state(): ?array {
        $json = get_config(marker::CONFIG, 'state');
        return $json === false ? null : json_decode($json, true);
    }
}

/** One area of the seed (users, courses, ...). */
abstract class area {
    public function __construct(protected seeder $s) {
    }

    /** Makes this area's data and returns a one-line summary. */
    abstract public function seed(): string;

    public function name(): string {
        return (new \ReflectionClass($this))->getShortName();
    }
}
