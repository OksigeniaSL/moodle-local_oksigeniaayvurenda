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
 * The afternoon of a loan: the family of a young reader hears what went home in the bag, with one idea to talk about it.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_oksigeniaayvurenda\local;

/**
 * The day a reader of the first two courses of the flower takes a book home, their family hears of it that afternoon:
 * its cover, one idea to talk about it, and «Listen» when the library has it read aloud. A short note with something to
 * do helps a child read; reminders to read do the opposite, so it never says what was not read, nor reminds of anything,
 * and the days without a book say nothing. The day of the very first book, the postcard goes instead. Where the site
 * keeps its families (Oksigenia Family), and only once the centre turned it on.
 */
final class loanday {
    /** @var string Prefix of the tables. */
    private const T = 'local_oksigeniaayvurenda_';

    /** @var int The hour of the centre it goes at: after school, before supper and the story at bedtime. */
    public const HOUR = 17;

    /** @var int How many ideas there are to talk about a book: one each day, a different one the next. */
    public const IDEAS = 8;

    /** @var int[] The courses it is for: the first two, where reading is still being learnt. */
    public const COURSES = [1, 2];

    /**
     * Whether a centre sends it: only once it turned it on, since it writes to families who never heard from the library
     * this way.
     *
     * @param int $entityid
     * @return bool
     */
    public static function on(int $entityid): bool {
        global $DB;
        $entity = json_decode((string) $DB->get_field(self::T . 'entity', 'settings', ['id' => $entityid]), true) ?: [];
        return !empty($entity['loanday']);
    }

    /**
     * Saves whether a centre sends it.
     *
     * @param int $entityid
     * @param bool $on
     */
    public static function save(int $entityid, bool $on): void {
        global $DB;
        $entity = json_decode((string) $DB->get_field(self::T . 'entity', 'settings', ['id' => $entityid]), true) ?: [];
        $entity['loanday'] = $on;
        $DB->set_field(self::T . 'entity', 'settings', json_encode($entity), ['id' => $entityid]);
        // Turned on (again), it starts from the day before: not from an afternoon of long ago.
        unset_config('told_loanday_' . $entityid, 'local_oksigeniaayvurenda');
    }

    /**
     * Whether a reader is one it is for: a reader of the flower in one of the first two courses of their stage, by the
     * number in the name of their class this year (or in its stage).
     *
     * @param \stdClass $reader
     * @param int $now
     * @return bool
     */
    public static function young(\stdClass $reader, int $now): bool {
        global $DB;
        if (cards::look_of($reader, $now) !== 'flower') {
            return false;
        }
        $member = $DB->get_record(
            self::T . 'member',
            ['readerid' => $reader->id, 'yearid' => years::around((int) $reader->entityid, $now)->id],
            'id, groupname, stage',
            IGNORE_MULTIPLE
        );
        if (!$member) {
            return false;
        }
        $course = classboxes::course((string) $member->stage, (string) $member->groupname);
        return in_array($course['number'], self::COURSES, true);
    }

    /**
     * The books the readers of these centres took home between since and now and still have, of a library and not of a
     * textbook bank, by reader.
     *
     * @param int $now
     * @param int $since
     * @param int[]|null $centres Only these centres.
     * @return array[] By reader: the loans (id, recordid, title, timeloaned, libraryid, readerid, entityid).
     */
    public static function due(int $now, int $since, ?array $centres = null): array {
        global $DB;
        if ($centres === null) {
            $libraries = $DB->get_fieldset_select(self::T . 'library', 'id', '1 = 1');
        } else if ($centres) {
            [$incentre, $centreparams] = $DB->get_in_or_equal(array_map('intval', $centres), SQL_PARAMS_NAMED, 'ce');
            $libraries = $DB->get_fieldset_select(self::T . 'library', 'id', "entityid $incentre", $centreparams);
        } else {
            $libraries = [];
        }
        if (!$libraries) {
            return [];
        }
        [$inlib, $libparams] = $DB->get_in_or_equal($libraries, SQL_PARAMS_NAMED, 'li');
        $rows = $DB->get_records_sql(
            "SELECT l.id, l.readerid, l.libraryid, l.timeloaned, i.recordid, rec.title, r.entityid
               FROM {" . self::T . "loan} l
               JOIN {" . self::T . "reader} r ON r.id = l.readerid
               JOIN {" . self::T . "item} i ON i.id = l.itemid
               JOIN {" . self::T . "record} rec ON rec.id = i.recordid
              WHERE l.libraryid $inlib AND l.timeloaned >= :since AND l.timeloaned < :now AND l.timereturned IS NULL
                    AND r.userid IS NOT NULL AND r.status = 'active' AND r.readertype = 'student'
                    AND " . bank::reading('l.libraryid') . "
           ORDER BY l.timeloaned, l.id",
            ['since' => $since, 'now' => $now] + $libparams
        );
        $byreader = [];
        foreach ($rows as $row) {
            $byreader[(int) $row->readerid][] = $row;
        }
        return $byreader;
    }

    /**
     * Tells the families of the young readers who took books home since their centres' last afternoon.
     *
     * @param int $now
     * @param int[]|null $centres Only these centres (those whose afternoon it is).
     * @return int Adults told.
     */
    public static function run(int $now, ?array $centres = null): int {
        global $DB;
        if (!class_exists('\\local_oksigeniafamily\\api')) {
            return 0;
        }
        $telling = fn(int $id) => self::on($id) && !practice::is($id) && !access::closed($id);
        $centres = array_values(array_filter(array_map(
            'intval',
            $centres ?? $DB->get_fieldset_select(self::T . 'entity', 'id', '1 = 1')
        ), $telling));
        if (!$centres) {
            return 0;
        }
        // Each centre from its last afternoon, noted before telling: a run that stops halfway leaves a family without
        // one note rather than with two.
        $since = [];
        foreach ($centres as $id) {
            $since[$id] = zones::told_since('loanday', $id, $now);
        }
        zones::told('loanday', $centres, $now);
        $told = 0;
        foreach (self::due($now, min($since), $centres) as $readerid => $loans) {
            $entityid = (int) $loans[0]->entityid;
            $loans = array_values(array_filter($loans, fn($l) => (int) $l->timeloaned >= ($since[$entityid] ?? $now)));
            $reader = $loans ? $DB->get_record(self::T . 'reader', ['id' => $readerid]) : null;
            if (!$reader || !self::young($reader, $now) || self::first_day($reader, $loans, $entityid)) {
                continue;
            }
            // One family whose message fails does not leave the others untold.
            try {
                $told += self::tell($reader, $loans, $now);
            } catch (\Throwable $e) {
                debugging('Ayvurenda: the books of reader ' . $reader->id . ' were not told: ' . $e->getMessage());
            }
        }
        return $told;
    }

    /**
     * Whether these are the reader's very first books here and the centre sends the postcard of the first book: then the
     * postcard tells it, the next morning, and this says nothing.
     *
     * @param \stdClass $reader
     * @param \stdClass[] $loans
     * @param int $entityid
     * @return bool
     */
    private static function first_day(\stdClass $reader, array $loans, int $entityid): bool {
        global $DB;
        if (!firstbook::on($entityid)) {
            return false;
        }
        $first = min(array_map(fn($l) => (int) $l->timeloaned, $loans));
        return !$DB->record_exists_sql(
            "SELECT 1
               FROM {" . self::T . "loan} o
               JOIN {" . self::T . "library} ob ON ob.id = o.libraryid
              WHERE o.readerid = :readerid AND ob.kind <> :bank AND o.timeloaned < :first",
            ['readerid' => $reader->id, 'bank' => bank::KIND, 'first' => $first]
        );
    }

    /**
     * The idea to talk about a book that a reader's family gets on a day: a different one each day, and brothers on the
     * same day do not get the same.
     *
     * @param int $readerid
     * @param int $time
     * @return int From 1 to IDEAS.
     */
    public static function idea(int $readerid, int $time): int {
        return (($readerid + intdiv($time, DAYSECS)) % self::IDEAS) + 1;
    }

    /**
     * A reading aloud of a book that a family may hear from home without an account: published, for families or for
     * everyone, not only for one class, and, when a minor recorded it, with their family's permission. The opening of a
     * reading in parts, and the most heard first.
     *
     * @param int $recordid
     * @param int $entityid
     * @return \stdClass|null
     */
    public static function voice(int $recordid, int $entityid): ?\stdClass {
        global $DB;
        $voices = $DB->get_records_select(
            self::T . 'digital',
            "recordid = :recordid AND entityid = :entityid AND kind = 'voice' AND status = 'published' AND accessformat = 0
                AND (part IS NULL OR part = 0) AND (classgroup IS NULL OR classgroup = '')",
            ['recordid' => $recordid, 'entityid' => $entityid],
            'listens DESC, id ASC'
        );
        foreach ($voices as $voice) {
            if (self::for_families($voice) && voices::may_share($voice) && digital::file($voice)) {
                return $voice;
            }
        }
        return null;
    }

    /**
     * Whether a voice is meant for families or for everyone.
     *
     * @param \stdClass $voice
     * @return bool
     */
    private static function for_families(\stdClass $voice): bool {
        return (bool) array_intersect(['families', 'public'], array_map('trim', explode(',', (string) $voice->audience)));
    }

    /**
     * The address a family hears a book read aloud at, sealed: without an account, only that reading.
     *
     * @param int $digitalid
     * @return string
     */
    public static function url(int $digitalid): string {
        return (new \moodle_url('/local/oksigeniaayvurenda/hear.php', ['i' => $digitalid,
            's' => mail::seal('hearbook', $digitalid, 'k')]))->out(false);
    }

    /**
     * The reading a sealed address opens, if it is still there to hear as voice() would choose it.
     *
     * @param int $digitalid
     * @param string $seal
     * @return array|null voice, record, library (the centre's main one) and reader (null for the staff's).
     */
    public static function heard(int $digitalid, string $seal): ?array {
        global $DB;
        if (!hash_equals(mail::seal('hearbook', $digitalid, 'k'), $seal)) {
            return null;
        }
        $voice = $DB->get_record(self::T . 'digital', ['id' => $digitalid, 'kind' => 'voice', 'status' => 'published',
            'accessformat' => 0]);
        if (!$voice || trim((string) $voice->classgroup) !== '' || !self::for_families($voice)) {
            return null;
        }
        $record = $DB->get_record(self::T . 'record', ['id' => $voice->recordid]);
        $library = mail::main_library((int) $voice->entityid);
        if (!$record || !$library || !voices::may_share($voice) || !digital::file($voice)) {
            return null;
        }
        $reader = $voice->readerid ? ($DB->get_record(self::T . 'reader', ['id' => $voice->readerid]) ?: null) : null;
        return ['voice' => $voice, 'record' => $record, 'library' => $library, 'reader' => $reader];
    }

    /**
     * Tells a young reader's family what they took home: one message to each adult of the family.
     *
     * @param \stdClass $reader
     * @param \stdClass[] $loans As due() gives them, of this reader.
     * @param int $now
     * @return int Adults told.
     */
    public static function tell(\stdClass $reader, array $loans, int $now): int {
        $child = \core_user::get_user((int) $reader->userid);
        if (!$child || !$loans) {
            return 0;
        }
        $entityid = (int) $reader->entityid;
        $told = 0;
        $seen = [];
        foreach (\local_oksigeniafamily\api::adults_of_child((int) $child->id) as $adult) {
            $user = $adult->userid ? \core_user::get_user((int) $adult->userid) : null;
            if ($user && (!empty($user->deleted) || !empty($user->suspended))) {
                continue;
            }
            $email = trim((string) $adult->email);
            if (!$user && !validate_email($email)) {
                continue;
            }
            $key = $user ? 'u' . $user->id : 'e' . \core_text::strtolower($email);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $language = force_current_language((string) ($user->lang ?? ''));
            $note = self::compose($reader, (string) $child->firstname, $loans, (string) $adult->firstname, $now);
            if (!$note) {
                force_current_language($language);
                return $told;
            }
            if ($user) {
                $sent = notices::send(
                    'loanday',
                    $user,
                    $note['subject'],
                    $note['text'],
                    $note['url'],
                    $note['urltext'],
                    $note['from'],
                    $note['design']
                );
            } else {
                $sent = mailstop::send(
                    $entityid,
                    $email,
                    (string) $adult->firstname,
                    (string) $adult->lastname,
                    $note['from'],
                    $note['subject'],
                    $note['text'],
                    $note['design']
                );
            }
            force_current_language($language);
            $told += $sent ? 1 : 0;
        }
        return $told;
    }

    /**
     * What one adult of the family reads, in the language in force: the books that went home, one idea to talk about
     * them and «Listen» if the library has one read aloud.
     *
     * @param \stdClass $reader
     * @param string $child The child's first name.
     * @param \stdClass[] $loans As due() gives them, of this reader.
     * @param string $adult The adult's first name.
     * @param int $now
     * @return array|null subject, text, url and urltext (the reading aloud, or empty), from, design (for mail::html()).
     */
    public static function compose(\stdClass $reader, string $child, array $loans, string $adult, int $now): ?array {
        global $DB;
        $library = $loans ? $DB->get_record(self::T . 'library', ['id' => $loans[0]->libraryid]) : null;
        if (!$library) {
            return null;
        }
        $entityid = (int) $reader->entityid;
        // A classroom's shelf signs as the centre's library: the family knows the library, not the shelf.
        $signer = $library->kind === 'classroom' ? (mail::main_library($entityid) ?? $library) : $library;
        // The first of the books with a reading aloud, to hear it at home.
        $voice = null;
        foreach ($loans as $loan) {
            $voice = $voice ?? (($found = self::voice((int) $loan->recordid, $entityid)) ? [$found, $loan] : null);
        }
        $first = min(array_map(fn($l) => (int) $l->timeloaned, $loans));
        $earlier = $first < zones::today($library, $now);
        $titles = array_map(fn($l) => format_string($l->title, true, ['escape' => false]), $loans);
        $a = (object) ['child' => $child, 'title' => $titles[0], 'count' => count($loans),
            'library' => format_string($signer->name, true, ['escape' => false]),
            // The day of the week when it was this week; the date when it was longer ago.
            'day' => zones::date($first, $now - $first < 6 * DAYSECS ? '%A' : 'strftimedateshort', $entityid)];
        $str = fn(string $key, $more = null) => get_string($key, 'local_oksigeniaayvurenda', $more ?? $a);
        $one = count($loans) === 1;
        // Two and three in words: a figure in a heading sounds like a machine.
        $subject = $str(match (count($loans)) {
            1 => 'loandaysubject',
            2 => 'loandaysubjecttwo',
            3 => 'loandaysubjectthree',
            default => 'loandaysubjectmany',
        });
        // The idea first, under what went home; the day only when it was not today (a book taken after the hour of the
        // note goes the next afternoon).
        $idea = $str($one ? 'loandayideaone' : 'loandayideamany', $str('loandayidea' . self::idea((int) $reader->id, $now)));
        $lead = array_merge($earlier ? [$str($one ? 'loandaywhen' : 'loandaywhenmany', $a->day)] : [], [$idea]);
        $after = $str($one ? 'loandayafter' : 'loandayaftermany');
        $listen = $voice ? self::url((int) $voice[0]->id) : '';
        $listentext = $voice ? $str('loandaylisten', format_string($voice[1]->title, true, ['escape' => false])) : '';
        $hello = get_string('mailhello', 'local_oksigeniaayvurenda', $adult);
        return [
            'subject' => $subject,
            'text' => $hello . "\n\n" . $subject . "\n\n" . implode("\n\n", $lead) . "\n\n" . $after
                . ($listen !== '' ? "\n\n" . $listentext . "\n" . $listen : ''),
            'url' => $listen,
            'urltext' => $listentext,
            'from' => $a->library,
            'design' => [
                'library' => $signer,
                'entityid' => $entityid,
                'young' => true,
                'hello' => $hello,
                'heading' => $subject,
                'lead' => $lead,
                'books' => array_map(fn($l, $title) => mail::book((int) $l->recordid, $title), $loans, $titles),
                'button' => $listen !== '' ? ['url' => $listen, 'text' => $listentext] : null,
                'after' => [$after],
                'sign' => mail::memory_sign($entityid),
                'why' => get_string('mailwhyfamily', 'local_oksigeniaayvurenda'),
            ],
        ];
    }
}
