<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * The challenges of a class: one each term, cooperative and anonymous, measured at the desk; the ones done are the
 * class's garden.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_oksigeniaayvurenda\local;

/**
 * Three kinds, all from what happens at the desk, never from what a child says: books from six different corners
 * between them all; twenty returns with their one-tap note; everyone in the class takes a book home. The progress is
 * marks that light up; nobody is named, nobody is ranked, and what is done stays for the whole school year.
 */
final class challenges {
    /** @var string Prefix of the plugin tables. */
    private const T = 'local_oksigeniaayvurenda_';

    /** @var array Kinds of challenge and their target; «everyone» is the size of the group. */
    public const KINDS = ['corners' => 6, 'notes' => 20, 'everyone' => 0];

    /**
     * @var string[] The turn of the flower's classes: everyone takes a book home, every term, and the others come after it
     *     once it is met. The youngest take few books home and nearly all from one corner (six classes of six-year-olds,
     *     three months into a year: two corners of six each), and a class of six sees «everyone» flower by flower.
     */
    public const FLOWER = ['everyone', 'notes', 'corners'];

    /** @var int The terms that began before 5 December 2026 keep the turn they had: no class sees its challenge change. */
    private const FLOWER_FROM = 1796428800;

    /**
     * @var int The corners a class of the flower looks for: picture books fall in one or two, and six could not be met
     *     (classes of six- and seven-year-olds, three months into a year: two corners of six).
     */
    public const FLOWER_CORNERS = 3;

    /** @var int How long the herald celebrates a challenge met: two weeks. */
    public const CHEER = 14 * DAYSECS;

    /** @var int The months of classes a school year has, everywhere near enough: the terms are thirds of them. */
    private const CLASSMONTHS = 10;

    /**
     * When each term of a school year ends, worked out alone: nobody sets it by hand, this year or any other. A year that
     * starts between July and October ends its first term on the last weekday before 23 December and its second on the
     * Friday before Palm Sunday; any other year, in thirds. The last one ends where the classes ended the year before, as
     * the desk saw it (classend()); with no such year, ten months after the start.
     *
     * @param \stdClass $year
     * @return int[] Three moments, in order, each at the end of its day.
     */
    public static function ends(\stdClass $year): array {
        $start = (int) $year->timestart;
        $zone = !empty($year->entityid) ? zones::of((int) $year->entityid) : \core_date::get_server_timezone_object();
        $last = self::classend($year, $zone)
            ?? $start + (int) round(min(max(1, (int) $year->timeend - $start), self::CLASSMONTHS * 30.44 * DAYSECS));
        $begin = (new \DateTimeImmutable('@' . $start))->setTimezone($zone);
        $month = (int) $begin->format('n');
        if ($month >= 7 && $month <= 10) {
            $first = self::weekday_before(new \DateTimeImmutable($begin->format('Y') . '-12-23 23:59:59', $zone));
            $second = self::easter((int) $begin->format('Y') + 1, $zone)->modify('-9 days')->setTime(23, 59, 59)
                ->getTimestamp();
            if ($start < $first && $first < $second && $second < $last) {
                return [$first, $second, $last];
            }
        }
        $span = $last - $start;
        return [$start + intdiv($span, 3), $start + intdiv(2 * $span, 3), $last];
    }

    /** @var int Days without a book going out or coming back that make the summer after the classes. */
    private const SUMMER = 30;

    /** @var int Days a year needs with books moving at the desk to say when its classes ended. */
    private const KNOWN = 40;

    /**
     * When the classes of a year end, from the year before at the centre's desk: its last day with books going out or
     * coming back, at least seven months in, before thirty days or more without any (and the odd book of the days just
     * after it); the same day of the calendar this year, the weekday before the first day off (classes that ended on
     * Monday 22 June 2026 end on Tuesday 22 June 2027, and the day after it is the first day off in both). Null without
     * such a year. Worked out once a day.
     *
     * @param \stdClass $year
     * @param \DateTimeZone $zone
     * @return int|null At the end of that day.
     */
    public static function classend(\stdClass $year, \DateTimeZone $zone): ?int {
        global $DB;
        if (empty($year->entityid)) {
            return null;
        }
        $cache = \cache::make('local_oksigeniaayvurenda', 'classend');
        $key = (int) $year->entityid . '_' . (int) $year->timestart;
        $kept = $cache->get($key);
        if ($kept !== false) {
            return $kept ?: null;
        }
        $begin = (new \DateTimeImmutable('@' . (int) $year->timestart))->setTimezone($zone);
        $from = $begin->modify('-1 year')->getTimestamp();
        $to = $begin->getTimestamp();
        // Days of the year before with at least two books moving: a single book brought back in August is no class day.
        $moves = [];
        $rows = $DB->get_recordset_sql(
            "SELECT l.id, l.timeloaned, l.timereturned
               FROM {" . self::T . "loan} l
               JOIN {" . self::T . "library} b ON b.id = l.libraryid
              WHERE b.entityid = :entityid
                    AND ((l.timeloaned >= :a AND l.timeloaned < :b) OR (l.timereturned >= :c AND l.timereturned < :d))",
            ['entityid' => $year->entityid, 'a' => $from, 'b' => $to, 'c' => $from, 'd' => $to]
        );
        foreach ($rows as $row) {
            foreach ([(int) $row->timeloaned, (int) $row->timereturned] as $time) {
                if ($time >= $from && $time < $to) {
                    $day = (new \DateTimeImmutable('@' . $time))->setTimezone($zone)->format('Y-m-d');
                    $moves[$day] = ($moves[$day] ?? 0) + 1;
                }
            }
        }
        $rows->close();
        ksort($moves);
        $days = array_keys(array_filter($moves, fn($n) => $n >= 2));
        $found = null;
        if (count($days) >= self::KNOWN) {
            $after = $begin->modify('-5 months')->format('Y-m-d');
            $end = $begin->format('Y-m-d');
            $gap = fn(string $a, string $b) => (new \DateTimeImmutable($a))->diff(new \DateTimeImmutable($b))->days;
            foreach ($days as $i => $day) {
                if ($day >= $after && $gap($day, $days[$i + 1] ?? $end) - 1 >= self::SUMMER) {
                    // The last books of the last days count too, while they come less than a week apart.
                    foreach (array_keys($moves) as $one) {
                        if ($one > $day && $gap($day, $one) <= 7) {
                            $day = $one;
                        }
                    }
                    // The first day off, a year on, and the weekday before it.
                    $off = new \DateTimeImmutable($day . ' 23:59:59', $zone);
                    do {
                        $off = $off->modify('+1 day');
                    } while ((int) $off->format('N') >= 6);
                    $found = self::weekday_before($off->modify('+1 year'));
                    break;
                }
            }
        }
        // Somewhere between seven and twelve months after the start, or it is not a summer.
        $soonest = $begin->modify('+7 months')->getTimestamp();
        if ($found !== null && ($found < $soonest || $found > (int) $year->timestart + YEARSECS)) {
            $found = null;
        }
        $cache->set($key, $found ?? 0);
        return $found;
    }

    /**
     * The end of the last weekday (Monday to Friday) before a day.
     *
     * @param \DateTimeImmutable $day
     * @return int
     */
    private static function weekday_before(\DateTimeImmutable $day): int {
        do {
            $day = $day->modify('-1 day');
        } while ((int) $day->format('N') >= 6);
        return $day->setTime(23, 59, 59)->getTimestamp();
    }

    /**
     * Easter Sunday of a year in the Gregorian calendar (the anonymous algorithm), at noon in a zone: PHP's easter_date()
     * needs an extension a server may not have.
     *
     * @param int $y
     * @param \DateTimeZone $zone
     * @return \DateTimeImmutable
     */
    public static function easter(int $y, \DateTimeZone $zone): \DateTimeImmutable {
        $a = $y % 19;
        $b = intdiv($y, 100);
        $c = $y % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;
        return new \DateTimeImmutable(sprintf('%04d-%02d-%02d 12:00:00', $y, $month, $day), $zone);
    }

    /**
     * The term a moment falls in, of a school year.
     *
     * @param \stdClass $year
     * @param int $time
     * @return int 1, 2 or 3.
     */
    public static function term(\stdClass $year, int $time): int {
        $ends = self::ends($year);
        foreach ($ends as $i => $end) {
            if ($time <= $end) {
                return $i + 1;
            }
        }
        return 3;
    }

    /** @var int Pennants a garland shows one for each step; past this many, ten, each a tenth. */
    public const GARLAND = 12;

    /** @var int On the board, one for each step up to this many: «everyone» in a class of 25 reads well there. */
    public const GARLAND_BOARD = 30;

    /** @var string[] The herald's pose on the board, by the ship's state. */
    private const POSES = ['quedan' => 'senala', 'ultima' => 'senala', 'hecho' => 'celebra', 'zarpa-hecho' => 'celebra',
        'zarpa-sin' => 'piensa'];

    /**
     * A challenge's garland: a pennant for each step, coloured when done; with more steps than fit, ten, each a
     * tenth of the way (18 of 25 lights 7), and the words beside it say the number.
     *
     * @param int $done
     * @param int $target
     * @param int $most The most pennants shown one for each step.
     * @return array[] lit, for each pennant.
     */
    public static function garland(int $done, int $target, int $most = self::GARLAND): array {
        $target = max(1, $target);
        if ($target <= $most) {
            return array_map(fn($i) => ['lit' => $i < $done], range(0, $target - 1));
        }
        $lit = (int) floor(min($done, $target) * 10 / $target);
        return array_map(fn($i) => ['lit' => $i < $lit], range(0, 9));
    }

    /**
     * The voyage of a class's ship this term (P5): how its challenge goes against the term's days.
     *
     * @param \stdClass|null $challenge This term's, as of() gives it.
     * @param int $entityid
     * @param int $now
     * @return array|null state (quedan, ultima, hecho, zarpa-hecho, zarpa-sin), days left (1 is the last day) and end;
     *     null without a challenge, or with its term over.
     */
    public static function voyage(?\stdClass $challenge, int $entityid, int $now): ?array {
        if (!$challenge) {
            return null;
        }
        $end = self::classes_end(years::around($entityid, $now), (int) $challenge->term);
        $days = (int) ceil(($end - $now) / DAYSECS);
        if ($days < 1) {
            return null;
        }
        $last = $days === 1;
        $open = $last ? 'zarpa-sin' : ($days <= 7 ? 'ultima' : 'quedan');
        $state = $challenge->complete ? ($last ? 'zarpa-hecho' : 'hecho') : $open;
        return ['state' => $state, 'days' => $days, 'end' => $end];
    }

    /**
     * The day a ship sails, as a sentence says it: the weekday in its last week («el martes», or «el martes 22» on the
     * board), the date when it is further off («el 22 de diciembre»), so a Tuesday weeks away never reads as the next.
     *
     * @param array $voyage As voyage() gives it.
     * @param int $entityid
     * @param bool $number The day of the month after the weekday.
     * @return string
     */
    private static function sailday(array $voyage, int $entityid, bool $number): string {
        if ($voyage['days'] > 7) {
            return zones::date($voyage['end'] - 1, 'strftimedateshort', $entityid);
        }
        return trim(preg_replace('/\s+/', ' ', zones::date($voyage['end'] - 1, $number ? '%A %e' : '%A', $entityid)));
    }

    /**
     * How far a class is, in words: «5 of 6 corners», «18 of 25», «12 of 20 books with their note».
     *
     * @param \stdClass $challenge
     * @param bool $bold The number done in bold (HTML), for the board.
     * @return string
     */
    public static function march(\stdClass $challenge, bool $bold = false): string {
        $done = (int) $challenge->done;
        $flower = $challenge->kind === 'notes' && !empty($challenge->flower) ? 'flower' : '';
        return get_string('boardmarch' . $challenge->kind . $flower, 'local_oksigeniaayvurenda', (object) [
            'done' => $bold ? '<b>' . $done . '</b>' : (string) $done, 'target' => (int) $challenge->target]);
    }

    /**
     * «Enseñar a la clase»: the class's board, for the whiteboard of the classroom. The island, the class with
     * its challenge, its garland and how far it is, the harbour's board with the days, and the herald with a sentence
     * to hear. Never a pupil's name.
     *
     * @param \stdClass $challenge This term's.
     * @param string $group
     * @param int $entityid
     * @param int $now
     * @return array|null null without a voyage this term.
     */
    public static function board(\stdClass $challenge, string $group, int $entityid, int $now): ?array {
        $voyage = self::voyage($challenge, $entityid, $now);
        if (!$voyage) {
            return null;
        }
        $str = fn(string $key, $a = null) => get_string($key, 'local_oksigeniaayvurenda', $a);
        $state = $voyage['state'];
        $day = self::sailday($voyage, $entityid, true);
        $text = self::phrase($challenge->kind, (int) $challenge->target, !empty($challenge->flower));
        $sex = (characters::of($entityid)['herald']['sex'] ?? 'm') === 'f' ? 'f' : 'm';
        $voice = screens::listen(['herald-' . $sex . '/{lang}/barco-' . $state]);
        $key = str_replace('-', '', $state);
        return [
            'state' => $state,
            'group' => $group,
            'challenge' => $text,
            'marks' => self::garland((int) $challenge->done, (int) $challenge->target, self::GARLAND_BOARD),
            'progresslabel' => self::march($challenge),
            'march' => self::march($challenge, true),
            // The harbour's board: the days, or the day it sails.
            'days' => in_array($state, ['quedan', 'ultima'], true) ? ['pre' => $str('boardleftpre'),
                'number' => $voyage['days'], 'post' => $str('boardleftpost')] : null,
            'note' => $state === 'ultima' ? $str('boardwaiting') : '',
            'phrase' => match ($state) {
                'hecho' => $str('boardmet'),
                'zarpa-hecho', 'zarpa-sin' => $str('boardsails'),
                default => '',
            },
            'small' => match ($state) {
                'hecho' => $str('boardsailson', $day),
                'zarpa-hecho' => $str('boardsailsmet'),
                default => '',
            },
            'herald' => characters::figure('herald', self::POSES[$state], characters::step($entityid)),
            'says' => $str('boardsays' . $key, $day),
            'voice' => $voice ? $voice['urls'] : '',
        ];
    }

    /**
     * The line of a reader's card about their class's ship: how far the class is and when it sails.
     *
     * A young reader (the flower) does not read «3 of 79»: the herald says it instead, as on the class's board, with
     * its voice.
     *
     * @param \stdClass|null $challenge The class's, this term.
     * @param int $entityid
     * @param int $now
     * @param bool $young
     * @return array|null state, line (HTML: the numbers in bold), marks, progresslabel and listen (the herald's voice, or
     *     false); null without a voyage.
     */
    public static function card_line(?\stdClass $challenge, int $entityid, int $now, bool $young = false): ?array {
        $voyage = self::voyage($challenge, $entityid, $now);
        if (!$voyage) {
            return null;
        }
        $state = $voyage['state'];
        $a = (object) ['march' => s(self::march($challenge)), 'days' => $voyage['days'],
            'day' => s(self::sailday($voyage, $entityid, false))];
        $key = match ($state) {
            'quedan' => 'cardshipleft',
            'ultima' => 'cardshipsoon',
            'hecho' => 'cardshipmet',
            default => 'cardshiptoday',
        };
        $line = get_string($key, 'local_oksigeniaayvurenda', $a);
        $listen = false;
        if ($young) {
            $line = s(get_string(
                'boardsays' . str_replace('-', '', $state),
                'local_oksigeniaayvurenda',
                self::sailday($voyage, $entityid, true)
            ));
            $sex = (characters::of($entityid)['herald']['sex'] ?? 'm') === 'f' ? 'f' : 'm';
            $listen = screens::listen(['herald-' . $sex . '/{lang}/barco-' . $state]) ?: false;
        }
        return ['state' => $state, 'line' => $line, 'listen' => $listen,
            'marks' => self::garland((int) $challenge->done, (int) $challenge->target), 'progresslabel' => self::march($challenge)];
    }

    /**
     * Where the ship of the term is (P5): off the beach of the class island the last week of the term, waiting with its
     * sail furled, and setting sail its last day; the rest of the term, it is not there. The days are counted as the
     * challenge's clock counts them.
     *
     * @param int $entityid
     * @param int|null $now
     * @return string wait, sail, or nothing.
     */
    public static function ship(int $entityid, ?int $now = null): string {
        $now = $now ?? time();
        $year = years::around($entityid, $now);
        for ($term = 1; $term <= 3; $term++) {
            [$start] = self::bounds($year, $term);
            $end = self::classes_end($year, $term);
            if ($now >= $start && $now < $end) {
                $days = (int) ceil(($end - $now) / DAYSECS);
                return $days <= 1 ? 'sail' : ($days <= 7 ? 'wait' : '');
            }
        }
        return '';
    }

    /**
     * When a term's classes end: what its clock counts down to and when its ship sails. The third term's loans count
     * until the school year ends (bounds()), but its classes end before the summer.
     *
     * @param \stdClass $year
     * @param int $term
     * @return int
     */
    public static function classes_end(\stdClass $year, int $term): int {
        return self::ends($year)[max(1, min(3, $term)) - 1];
    }

    /**
     * When a term starts and ends.
     *
     * @param \stdClass $year
     * @param int $term
     * @return int[] start and end.
     */
    public static function bounds(\stdClass $year, int $term): array {
        $ends = self::ends($year);
        $term = max(1, min(3, $term));
        $start = $term === 1 ? (int) $year->timestart : $ends[$term - 2];
        return [$start, $term === 3 ? max($ends[2], (int) $year->timeend) : $ends[$term - 1]];
    }

    /**
     * The challenge of a group this term: the one chosen, or the next in turn; null when its tutor turned them off.
     *
     * @param int $entityid
     * @param string $group
     * @param int|null $now
     * @return \stdClass|null With kind, target, term, done (marks lit), complete and the record if there is one.
     */
    public static function of(int $entityid, string $group, ?int $now = null): ?\stdClass {
        global $DB;
        if (skins::no_classes($entityid)) {
            return null;
        }
        $now = $now ?? time();
        $year = years::around($entityid, $now);
        if (self::stage_off($entityid, (int) $year->id, $group) !== null) {
            return null;
        }
        $term = self::term($year, $now);
        $row = self::last((int) $year->id, $group, $term);
        if ($row && $row->kind === 'off') {
            return null;
        }
        [$start, $end] = self::bounds($year, $term);
        $flower = self::flower($entityid, (int) $year->id, $group);
        $young = $start >= self::FLOWER_FROM && $flower;
        $kinds = array_keys(self::KINDS);
        $kind = $row ? $row->kind : ($young ? self::FLOWER[0] : $kinds[($term - 1) % count($kinds)]);
        // Another one after the first was met counts from the day it started, not from the start of the term.
        $seq = $row ? max(1, (int) $row->seq) : 1;
        if ($seq > 1) {
            $start = max($start, (int) $row->timecreated);
        }
        // Those of the class who are here: one who stopped coming keeps their row (the year's history) but is no one to
        // wait for, or «Everyone» would miss one for ever.
        $members = $DB->get_fieldset_sql(
            'SELECT m.readerid FROM {' . self::T . 'member} m
               JOIN {' . self::T . "reader} r ON r.id = m.readerid AND r.status = 'active'
              WHERE m.yearid = :yearid AND m.groupname = :groupname",
            ['yearid' => $year->id, 'groupname' => $group]
        );
        $target = self::target($kind, $entityid, count($members), $flower);
        $done = $members ? self::progress($kind, array_map('intval', $members), $start, min($end, $now), $flower) : 0;
        $challenge = (object) ['yearid' => (int) $year->id, 'group' => $group, 'term' => $term, 'kind' => $kind,
            'target' => $target, 'done' => min($done, $target), 'complete' => $target > 0 && $done >= $target,
            'chosen' => (bool) $row, 'id' => $row ? (int) $row->id : 0, 'seq' => $seq, 'young' => $young,
            'flower' => $flower];
        // A challenge met is kept, with when: it is the class's garden.
        if ($challenge->complete) {
            $challenge->id = self::keep($challenge, $row, $now);
            $challenge->timecompleted = $row && $row->timecompleted ? (int) $row->timecompleted : $now;
        }
        return $challenge;
    }

    /**
     * How many steps a challenge has for a class. «Everyone» is the class. Corners: as many as the library shows, six at
     * most and three at least, so a classroom's four can be met (D16); three for the flower. Counting: twenty.
     *
     * @param string $kind
     * @param int $entityid
     * @param int $members Those of the class who are here.
     * @param bool $flower Whether the class plays with the flower.
     * @return int
     */
    public static function target(string $kind, int $entityid, int $members, bool $flower): int {
        if ($kind === 'everyone') {
            return $members;
        }
        if ($kind === 'corners') {
            return $flower ? self::FLOWER_CORNERS : max(3, min(self::KINDS['corners'], garden::corners_shown($entityid)));
        }
        return self::KINDS[$kind] ?? 0;
    }

    /**
     * What a challenge asks, in a sentence: «Books from 3 different corners, between you all».
     *
     * @param string $kind
     * @param int $target
     * @param bool $flower Counting, for the flower, is books brought back: the note waits for someone to ask it.
     * @return string
     */
    public static function phrase(string $kind, int $target, bool $flower): string {
        return match ($kind) {
            'corners' => get_string('challengecorners', 'local_oksigeniaayvurenda', $target),
            'notes' => get_string($flower ? 'challengenotesflower' : 'challengenotes', 'local_oksigeniaayvurenda', $target),
            default => get_string('challengeeveryone', 'local_oksigeniaayvurenda'),
        };
    }

    /**
     * Whether a class plays with the flower: its stage and its name say it, or the centre chose the flower for its stage.
     *
     * @param int $entityid
     * @param int $yearid
     * @param string $group
     * @return bool
     */
    public static function flower(int $entityid, int $yearid, string $group): bool {
        global $DB;
        $stage = (string) $DB->get_field_sql(
            'SELECT MAX(stage) FROM {' . self::T . 'member} WHERE yearid = :yearid AND groupname = :groupname',
            ['yearid' => $yearid, 'groupname' => $group]
        );
        $settings = json_decode((string) $DB->get_field(self::T . 'entity', 'settings', ['id' => $entityid]), true) ?: [];
        $guess = \local_oksigeniaayvurenda\core\card_look::guess('student', $stage, $group, skins::unknown_look($entityid));
        return \local_oksigeniaayvurenda\core\card_look::resolve($guess, $settings['cardlooks'][$stage] ?? null, null) === 'flower';
    }

    /**
     * The stages of an entity that play no class challenge, from its settings.
     *
     * @param int $entityid
     * @return string[]
     */
    public static function stages_off(int $entityid): array {
        global $DB;
        $settings = json_decode((string) $DB->get_field(self::T . 'entity', 'settings', ['id' => $entityid]), true) ?: [];
        return array_values(array_map('strval', (array) ($settings['challengesoff'] ?? [])));
    }

    /**
     * The stage of a group (that of most of its members this school year), if the centre turned its challenges off.
     *
     * @param int $entityid
     * @param int $yearid
     * @param string $group
     * @return string|null The stage, or null when the group plays.
     */
    public static function stage_off(int $entityid, int $yearid, string $group): ?string {
        global $DB;
        $off = self::stages_off($entityid);
        if (!$off) {
            return null;
        }
        $rows = $DB->get_records_sql('SELECT stage, COUNT(1) AS members
               FROM {' . self::T . 'member}
              WHERE yearid = :yearid AND groupname = :groupname AND stage IS NOT NULL
           GROUP BY stage
           ORDER BY members DESC, stage', ['yearid' => $yearid, 'groupname' => $group], 0, 1);
        $row = reset($rows);
        return $row && in_array((string) $row->stage, $off, true) ? (string) $row->stage : null;
    }

    /**
     * The groups someone is tutor of in an entity this school year. It only looks: it never opens a year.
     *
     * @param int $entityid
     * @param int $userid
     * @param int|null $now
     * @return string[]
     */
    public static function tutored(int $entityid, int $userid, ?int $now = null): array {
        global $DB;
        if (!$userid || skins::no_classes($entityid)) {
            return [];
        }
        $now = $now ?? time();
        $groups = $DB->get_fieldset_sql('SELECT t.groupname
               FROM {' . self::T . 'tutor} t
               JOIN {' . self::T . 'year} y ON y.id = t.yearid
              WHERE t.userid = :userid AND y.entityid = :entityid AND y.timestart <= :a AND y.timeend > :b
           ORDER BY t.groupname', ['userid' => $userid, 'entityid' => $entityid, 'a' => $now, 'b' => $now]);
        return array_values(array_unique(array_map('strval', $groups)));
    }

    /**
     * How far a group has got.
     *
     * @param string $kind
     * @param int[] $readers
     * @param int $start
     * @param int $end
     * @param bool $flower Counting, for the flower, is every book brought back: at six the book is often left at the desk
     *     with nobody there to say what they thought, and almost none comes back with its note.
     * @return int
     */
    private static function progress(string $kind, array $readers, int $start, int $end, bool $flower = false): int {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($readers, SQL_PARAMS_NAMED);
        $params += ['start' => $start, 'end' => $end];
        if ($kind === 'everyone') {
            return (int) $DB->count_records_sql("SELECT COUNT(DISTINCT l.readerid) FROM {" . self::T . "loan} l
                WHERE l.readerid $in AND l.timeloaned >= :start AND l.timeloaned < :end
                  AND " . bank::reading('l.libraryid'), $params);
        }
        if ($kind === 'notes') {
            $noted = $flower ? '' : "AND l.returnnote IS NOT NULL AND l.returnnote <> ''";
            return (int) $DB->count_records_sql("SELECT COUNT(1) FROM {" . self::T . "loan} l
                WHERE l.readerid $in AND l.timereturned >= :start AND l.timereturned < :end
                  $noted AND " . bank::reading('l.libraryid'), $params);
        }
        $codes = $DB->get_fieldset_sql("SELECT DISTINCT a.code
               FROM {" . self::T . "loan} l
               JOIN {" . self::T . "item} i ON i.id = l.itemid
               JOIN {" . self::T . "recauth} ra ON ra.recordid = i.recordid
               JOIN {" . self::T . "authority} a ON a.id = ra.authorityid AND a.kind = 'class'
              WHERE l.readerid $in AND l.timeloaned >= :start AND l.timeloaned < :end
                AND " . bank::reading('l.libraryid'), $params);
        $tops = [];
        foreach ($codes as $code) {
            if (preg_match('/^\s*(\d)/', (string) $code, $m)) {
                $tops[$m[1]] = true;
            }
        }
        return count($tops);
    }

    /**
     * Keeps a challenge met, once.
     *
     * @param \stdClass $challenge
     * @param \stdClass|false $row
     * @param int $now
     * @return int Its id.
     */
    private static function keep(\stdClass $challenge, $row, int $now): int {
        global $DB;
        if ($row) {
            if (!$row->timecompleted) {
                $DB->set_field(self::T . 'challenge', 'timecompleted', $now, ['id' => $row->id]);
            }
            return (int) $row->id;
        }
        return (int) $DB->insert_record(self::T . 'challenge', (object) ['yearid' => $challenge->yearid,
            'groupname' => $challenge->group, 'term' => $challenge->term, 'seq' => $challenge->seq ?? 1,
            'kind' => $challenge->kind, 'timecompleted' => $now, 'timecreated' => $now, 'timemodified' => $now]);
    }

    /**
     * Chooses the challenge of a group this term, or none («off»).
     *
     * @param int $entityid
     * @param string $group
     * @param string $kind One of KINDS, or off.
     * @param int|null $now
     */
    public static function choose(int $entityid, string $group, string $kind, ?int $now = null): void {
        global $DB;
        if ($kind !== 'off' && !isset(self::KINDS[$kind])) {
            throw new \coding_exception('Unknown challenge');
        }
        $now = $now ?? time();
        $year = years::around($entityid, $now);
        $term = self::term($year, $now);
        $row = self::last((int) $year->id, $group, $term);
        if ($row && $row->timecompleted) {
            // Met: the class may play another one this term, counted from today (JV-D5); «none» leaves it as it is.
            if ($kind !== 'off') {
                $DB->insert_record(self::T . 'challenge', (object) ['yearid' => $year->id, 'groupname' => $group,
                    'term' => $term, 'seq' => (int) $row->seq + 1, 'kind' => $kind, 'timecreated' => $now,
                    'timemodified' => $now]);
            }
            return;
        }
        if ($row && (int) $row->seq > 1 && $kind === 'off') {
            // No other one after all: the class is back to the one it met.
            $DB->delete_records(self::T . 'challenge', ['id' => $row->id]);
            return;
        }
        if ($row) {
            $DB->update_record(self::T . 'challenge', (object) ['id' => $row->id, 'kind' => $kind, 'timemodified' => $now]);
            return;
        }
        $DB->insert_record(self::T . 'challenge', (object) ['yearid' => $year->id, 'groupname' => $group, 'term' => $term,
            'seq' => 1, 'kind' => $kind, 'timecreated' => $now, 'timemodified' => $now]);
    }

    /**
     * The last challenge of a group in a term: the first one, or another one played after it was met.
     *
     * @param int $yearid
     * @param string $group
     * @param int $term
     * @return \stdClass|null
     */
    private static function last(int $yearid, string $group, int $term): ?\stdClass {
        global $DB;
        $rows = $DB->get_records(
            self::T . 'challenge',
            ['yearid' => $yearid, 'groupname' => $group, 'term' => $term],
            'seq DESC',
            '*',
            0,
            1
        );
        return $rows ? reset($rows) : null;
    }

    /**
     * What the staff choose from: the kinds, or, once the challenge is met, another one for the term.
     *
     * @param \stdClass|null $challenge As of() gives it.
     * @return array kinds (value, label, checked), again, byturn (who put it, if nobody chose it), choose, choosehint and save.
     */
    public static function choices(?\stdClass $challenge): array {
        $str = fn(string $key) => get_string($key, 'local_oksigeniaayvurenda');
        $all = array_keys(self::KINDS);
        // The next in turn: the flower's go from everyone to counting and corners.
        $turn = $challenge && !empty($challenge->young) ? self::FLOWER : $all;
        $again = $challenge && $challenge->complete;
        $kinds = [];
        if ($again) {
            // The next in turn after the one met, ready.
            $next = $turn[((int) array_search($challenge->kind, $turn, true) + 1) % count($turn)];
            foreach ($all as $kind) {
                $kinds[] = ['value' => $kind, 'label' => $str('challengekind' . $kind), 'checked' => $kind === $next];
            }
        } else {
            $followup = $challenge && ($challenge->seq ?? 1) > 1;
            foreach (array_merge($all, ['off']) as $kind) {
                $kinds[] = ['value' => $kind, 'checked' => $challenge ? $challenge->kind === $kind : $kind === 'off',
                    'label' => $str('challengekind' . $kind . ($kind === 'off' && $followup ? 'again' : ''))];
            }
        }
        // Who put it: a tutor who did not choose it would not know where it came from (a tutor of six-year-olds, 4 December 2026).
        $byturn = $challenge && !$again && empty($challenge->chosen)
            ? $str(!empty($challenge->young) ? 'challengebyturnflower' : 'challengebyturn') : '';
        return ['kinds' => $kinds, 'again' => $again, 'byturn' => $byturn,
            'choose' => $str($again ? 'challengeagain' : 'challengechoose'),
            'choosehint' => $str($again ? 'challengeagainhint' : 'challengechoosehint'),
            'save' => $str($again ? 'challengeagainsave' : 'challengesave')];
    }

    /**
     * What a challenge shows: its words and its marks; and when met, what the herald says.
     *
     * @param \stdClass $challenge
     * @param int $entityid
     * @param bool $staff For the staff: the term, not «your class».
     * @return array heading, text, marks (lit), progresslabel, left, complete, herald.
     */
    public static function view(\stdClass $challenge, int $entityid, bool $staff = false): array {
        $str = fn(string $key, $a = null) => get_string($key, 'local_oksigeniaayvurenda', $a);
        $text = self::phrase($challenge->kind, (int) $challenge->target, !empty($challenge->flower));
        // The garland: a pennant a step, or ten tenths for a long one.
        $marks = self::garland((int) $challenge->done, (int) $challenge->target);
        // What is still missing, said with what it counts: «Faltan 81 por llevarse su libro», and one alone in the singular.
        $missing = (int) $challenge->target - (int) $challenge->done;
        $left = $challenge->kind === 'everyone' && !$challenge->complete && $missing > 0
            ? $str($missing === 1 ? 'challengeeveryoneleftone' : 'challengeeveryoneleft', $missing) : '';
        // Its clock, in sight (P5 of the review: the challenge had a deadline nobody saw): the days left in the term.
        $clock = '';
        $urgent = false;
        if (!$challenge->complete) {
            $now = time();
            $end = self::classes_end(years::around($entityid, $now), (int) $challenge->term);
            $days = (int) ceil(($end - $now) / DAYSECS);
            if ($days > 0) {
                $clock = $days === 1 ? $str('challengeclockone') : $str('challengeclock', (object) ['days' => $days,
                    'date' => zones::date($end - 1, 'strftimedaydate', $entityid)]);
                $urgent = $days <= 7;
            }
        }
        return [
            'heading' => $staff ? $str('challengeterm', $challenge->term) : $str('challengeheading'),
            'text' => $text,
            'marks' => $marks,
            'progresslabel' => $str('challengeprogress', (object) ['done' => $challenge->done, 'target' => $challenge->target]),
            'left' => $left,
            'clock' => $clock,
            'urgent' => $urgent,
            'complete' => $challenge->complete,
            'listen' => null,
            // The herald celebrates for two weeks, not every day until the next term (D5).
            'herald' => $challenge->complete && time() - (int) ($challenge->timecompleted ?? time()) <= self::CHEER
                ? characters::say($entityid, 'herald', 'challengeherald', ['group' => $challenge->group], 'celebra') : null,
            'meton' => $challenge->complete && time() - (int) ($challenge->timecompleted ?? time()) > self::CHEER
                ? $str('challengemeton', zones::date((int) $challenge->timecompleted, 'strftimedate', $entityid)) : '',
        ];
    }

    /**
     * The class's garden: the challenges it met this school year.
     *
     * @param int $entityid
     * @param string $group
     * @param int|null $now
     * @return array[] term, kind, time.
     */
    public static function garden(int $entityid, string $group, ?int $now = null): array {
        global $DB;
        if (skins::no_classes($entityid)) {
            return [];
        }
        $year = years::around($entityid, $now ?? time());
        $rows = $DB->get_records_select(self::T . 'challenge', 'yearid = :yearid AND groupname = :groupname
            AND timecompleted IS NOT NULL', ['yearid' => $year->id, 'groupname' => $group], 'term, seq');
        return array_values(array_map(fn($r) => ['term' => (int) $r->term, 'kind' => $r->kind,
            'time' => (int) $r->timecompleted], $rows));
    }
}
