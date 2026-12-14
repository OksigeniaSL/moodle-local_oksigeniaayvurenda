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
 * Notices of late books.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_oksigeniaayvurenda\local;

use local_oksigeniaayvurenda\core\loan_rules;
use local_oksigeniaayvurenda\core\notice_rules;

/**
 * Tells about late books, as Moodle messages, so they go by whatever the site and each person use (the web, email,
 * the app, or other channels a centre adds). Each centre says when (notice_rules: so many days late, then every week, or
 * month, or on its days of the year, or only from the desk) and to whom. The reader hears kindly and with the titles,
 * which are theirs, and the family of a young one too. The tutor gets who in the group has books late and for how long,
 * without titles: the tutor sees the lateness, not what the child reads.
 */
final class notices {
    /** @var string Prefix of the plugin tables. */
    private const T = 'local_oksigeniaayvurenda_';

    /**
     * Sends what is due.
     *
     * @param int|null $now
     * @param int[]|null $centres Only these centres (those whose morning it is); all without it.
     * @return array{readers: int, tutors: int}
     */
    public static function run(?int $now = null, ?array $centres = null): array {
        $now = $now ?? time();
        return ['readers' => self::readers($now, $centres), 'tutors' => self::tutors($now, $centres)];
    }

    /**
     * The day each late book's reader next hears of it without anyone asking, as the centre's rhythm says: what Retrasos
     * tells the staff beside each book. Notices go on the centre's open weekdays, from eight in its morning.
     *
     * @param int $entityid
     * @param array $own The centre's settings, as sanctions::settings() gives them.
     * @param array $loans By any key: [timedue, when the reader was told last (0 never)].
     * @param int $now
     * @return array By the same keys: the start of that day where the centre is, or null if nothing goes by itself to the
     *     reader nor the family within a year.
     */
    public static function next_notices(int $entityid, array $own, array $loans, int $now): array {
        if (!$own['noticereaders'] && !$own['noticefamilies']) {
            return array_fill_keys(array_keys($loans), null);
        }
        $tz = zones::of($entityid);
        $local = (new \DateTimeImmutable('@' . $now))->setTimezone($tz);
        $rest = zones::rest_days($entityid);
        $closures = closures::of($entityid);
        // The days notices can go, from today if its morning has not come yet, else from tomorrow; a year ahead at most.
        $days = [];
        $day = $local->setTime(0, 0)->modify((int) $local->format('G') < 8 ? '+0 day' : '+1 day');
        for ($i = 0; $i < 370; $i++, $day = $day->modify('+1 day')) {
            $ymd = $day->format('Y-m-d');
            $shut = array_filter($closures, fn($range) => $range['from'] <= $ymd && $ymd <= $range['to']);
            if (!in_array((int) $day->format('N'), $rest, true) && !$shut) {
                $days[] = $day;
            }
        }
        $found = [];
        $next = [];
        foreach ($loans as $key => [$due, $told]) {
            $memo = (int) $due . '/' . (int) $told;
            if (!array_key_exists($memo, $found)) {
                $found[$memo] = null;
                foreach ($days as $day) {
                    $at = notice_rules::moment($own, (int) $told, $day->setTime(8, 0)->getTimestamp(), $tz);
                    // Only once it is late enough with every day counted does it need the closed ones taken off.
                    if (
                        $at !== null && loan_rules::days_late((int) $due, $at, $tz) >= $own['noticeafter']
                            && self::late_open($entityid, (int) $due, $at, $tz) >= $own['noticeafter']
                    ) {
                        $found[$memo] = $day->getTimestamp();
                        break;
                    }
                }
            }
            $next[$key] = $found[$memo];
        }
        return $next;
    }

    /**
     * Notices to readers with an account (and the families of the young), when their centre's rhythm says, with every book
     * of theirs that is late past the centre's days of grace (a reader who stopped coming but still has books hears too).
     *
     * @param int $now
     * @param int[]|null $centres Only these centres (those whose morning it is); all without it.
     * @return int Messages sent.
     */
    private static function readers(int $now, ?array $centres = null): int {
        global $DB;
        $loans = $DB->get_records_sql(
            "SELECT l.id, l.timedue, l.loanhours, l.timenotified, l.readerid, r.userid, b.name AS library, b.slug, b.entityid,
                    rec.title, rec.id AS recordid
               FROM {" . self::T . "loan} l
               JOIN {" . self::T . "reader} r ON r.id = l.readerid
               JOIN {" . self::T . "library} b ON b.id = l.libraryid
               JOIN {" . self::T . "item} i ON i.id = l.itemid
               JOIN {" . self::T . "record} rec ON rec.id = i.recordid
              WHERE l.timereturned IS NULL AND l.timedue < :now AND r.userid IS NOT NULL AND r.status IN ('active', 'left')
                    AND " . bank::reading('l.libraryid') . "
           ORDER BY l.readerid, l.timedue",
            ['now' => $now]
        );
        // The week counts by person, not by book: two books late a few days apart are one message, with both.
        $told = [];
        foreach ($loans as $loan) {
            $told[$loan->readerid] = max($told[$loan->readerid] ?? 0, (int) $loan->timenotified);
        }
        $byreader = [];
        $settings = [];
        foreach ($loans as $loan) {
            $entityid = (int) $loan->entityid;
            if ($centres !== null && !in_array($entityid, $centres, true)) {
                continue;
            }
            $settings[$entityid] ??= sanctions::settings($entityid);
            $own = $settings[$entityid];
            if (!$own['noticereaders'] && !$own['noticefamilies']) {
                continue;
            }
            // Its rhythm says whether it is time, and the moment to judge it at (one of its days, or now). Late once the
            // last day is over where its centre is, which the query cannot say, and told once the days of grace its
            // centre gives are over too.
            $tz = zones::of($entityid);
            $at = notice_rules::moment($own, $told[$loan->readerid], $now, $tz);
            if ($at !== null && self::late_open($entityid, (int) $loan->timedue, $at, $tz) >= $own['noticeafter']) {
                $byreader[$loan->readerid][] = $loan;
            }
        }
        $sent = 0;
        foreach ($byreader as $list) {
            // A centre open only to its staff tells its readers nothing yet.
            $entityid = (int) $list[0]->entityid;
            if (access::closed($entityid)) {
                continue;
            }
            $own = $settings[$entityid];
            // One reader whose message fails (a messenger down, a family's address) does not leave the rest untold.
            try {
                $sent += self::tell_reader($list, $now, $own['noticereaders'], $own['noticefamilies']) ? 1 : 0;
            } catch (\Throwable $e) {
                self::failed('reader ' . $list[0]->readerid, $e);
            }
        }
        return $sent;
    }

    /**
     * Loans by hours (a laptop, a charger) an hour past their hour: whoever has one hears it once, at any hour, not on the
     * centre's morning. Noted even where the centre tells its readers nothing, so that it is said once at most.
     *
     * @param int $now
     * @return int Messages sent.
     */
    public static function hourly(int $now): int {
        global $DB;
        $loans = $DB->get_records_sql(
            "SELECT l.id, l.timedue, l.readerid, r.userid, b.name AS library, b.slug, b.entityid, rec.title,
                    rec.id AS recordid
               FROM {" . self::T . "loan} l
               JOIN {" . self::T . "reader} r ON r.id = l.readerid
               JOIN {" . self::T . "library} b ON b.id = l.libraryid
               JOIN {" . self::T . "item} i ON i.id = l.itemid
               JOIN {" . self::T . "record} rec ON rec.id = i.recordid
              WHERE l.timereturned IS NULL AND l.loanhours > 0 AND l.timedue <= :hourago AND l.timedue > :since
                    AND (l.timenotified IS NULL OR l.timenotified < l.timedue)
                    AND r.userid IS NOT NULL AND r.status IN ('active', 'left')
           ORDER BY l.timedue",
            ['hourago' => $now - HOURSECS, 'since' => $now - 2 * DAYSECS]
        );
        $sent = 0;
        $settings = [];
        foreach ($loans as $loan) {
            $entityid = (int) $loan->entityid;
            $settings[$entityid] ??= sanctions::settings($entityid);
            $DB->set_field(self::T . 'loan', 'timenotified', $now, ['id' => $loan->id]);
            if (!$settings[$entityid]['noticereaders'] || access::closed($entityid)) {
                continue;
            }
            try {
                $sent += self::tell_hour($loan) ? 1 : 0;
            } catch (\Throwable $e) {
                self::failed('hour ' . $loan->id, $e);
            }
        }
        return $sent;
    }

    /**
     * The message about a loan by hours past its hour: what, and when it was due.
     *
     * @param \stdClass $loan
     * @return bool Whether it went.
     */
    private static function tell_hour(\stdClass $loan): bool {
        global $DB;
        $user = \core_user::get_user((int) $loan->userid);
        if (!$user || $user->deleted || $user->suspended) {
            return false;
        }
        $language = force_current_language((string) $user->lang);
        $entityid = (int) $loan->entityid;
        $library = format_string($loan->library, true, ['escape' => false]);
        $time = zones::date((int) $loan->timedue, 'strftimetime', $entityid);
        $a = (object) ['name' => $user->firstname, 'title' => $loan->title, 'time' => $time, 'library' => $library];
        $subject = get_string('noticehoursubject', 'local_oksigeniaayvurenda', $a);
        $body = get_string('noticehourbody', 'local_oksigeniaayvurenda', $a);
        $url = (new \moodle_url('/local/oksigeniaayvurenda/index.php', ['library' => $loan->slug]))->out(false);
        $reader = $DB->get_record(self::T . 'reader', ['id' => $loan->readerid]);
        $told = self::send('overdue', $user, $subject, $body, $url, $library, $library, [
            'library' => $DB->get_record(self::T . 'library', ['slug' => $loan->slug]),
            'young' => mail::young($reader ?: null),
            'hello' => get_string('mailhello', 'local_oksigeniaayvurenda', $user->firstname),
            'heading' => $subject,
            'lead' => [$body],
            'books' => [['line' => get_string('desklatehour', 'local_oksigeniaayvurenda', $time), 'urgent' => true]
                + mail::book((int) $loan->recordid, $loan->title)],
            'button' => ['url' => $url, 'text' => get_string('noticereaderbutton', 'local_oksigeniaayvurenda')],
            'sign' => mail::sign($entityid, $reader ?: null, false),
            'why' => get_string('mailwhyreader', 'local_oksigeniaayvurenda'),
            'prefs' => true,
        ]);
        force_current_language($language);
        return $told;
    }

    /**
     * The days a book is late with the library open: the days it was closed after the book was due do not count, as
     * when it is given back.
     *
     * @param int $entityid
     * @param int $due
     * @param int $at
     * @param \DateTimeZone $tz
     * @return int
     */
    private static function late_open(int $entityid, int $due, int $at, \DateTimeZone $tz): int {
        $late = loan_rules::days_late($due, $at, $tz);
        return $late > 0 ? max(0, $late - closures::between($entityid, $due, $at)) : $late;
    }

    /**
     * Notes what failed, and lets the night go on.
     *
     * @param string $who
     * @param \Throwable $e
     */
    private static function failed(string $who, \Throwable $e): void {
        global $DB;
        if ($DB->is_transaction_started()) {
            $DB->force_transaction_rollback();
        }
        if (!PHPUNIT_TEST) {
            mtrace('Ayvurenda: the notice to ' . $who . ' failed: ' . $e->getMessage());
        }
    }

    /**
     * Reminds a reader now of all their late books, as the nightly notice does (the staff's «Tell …» on late books).
     *
     * @param int $readerid
     * @param int $now
     * @param int $entityid The centre of whoever asks: nobody else's readers.
     * @return bool Whether a message went (a reader without an account, or with nothing late, gets none).
     */
    public static function remind(int $readerid, int $now, int $entityid): bool {
        global $DB;
        $today = zones::today($entityid, $now);
        $list = array_values($DB->get_records_sql(
            "SELECT l.id, l.timedue, l.readerid, r.userid, b.name AS library, b.slug, b.entityid, rec.title, rec.id AS recordid
               FROM {" . self::T . "loan} l
               JOIN {" . self::T . "reader} r ON r.id = l.readerid
               JOIN {" . self::T . "library} b ON b.id = l.libraryid
               JOIN {" . self::T . "item} i ON i.id = l.itemid
               JOIN {" . self::T . "record} rec ON rec.id = i.recordid
              WHERE l.timereturned IS NULL AND l.timedue < :today AND r.userid IS NOT NULL AND r.status = 'active'
                    AND l.readerid = :readerid AND r.entityid = :entityid
           ORDER BY l.timedue",
            ['today' => $today, 'readerid' => $readerid, 'entityid' => $entityid]
        ));
        return $list && !access::closed((int) $list[0]->entityid) && self::tell_reader($list, $now);
    }

    /**
     * Tells a reader of their late books, and the family of a young one, as the centre says, and notes when.
     *
     * @param \stdClass[] $list The reader's late loans, the oldest first.
     * @param int $now
     * @param bool $toreader The reader hears (noticereaders).
     * @param bool $tofamily The family of a young reader hears (noticefamilies).
     * @return bool Whether anything went.
     */
    private static function tell_reader(array $list, int $now, bool $toreader = true, bool $tofamily = true): bool {
        global $DB;
        $user = \core_user::get_user($list[0]->userid);
        if (!$user || $user->deleted || $user->suspended) {
            return false;
        }
        $told = $toreader && self::message_reader($user, $list, $now);
        // Noted before the family hears: if that fails, the reader is not told again tomorrow and every morning after.
        [$in, $params] = $DB->get_in_or_equal(array_map(fn($l) => (int) $l->id, $list));
        $DB->set_field_select(self::T . 'loan', 'timenotified', $now, 'id ' . $in, $params);
        // A young reader does not read these: their family hears it too, where the centre says so.
        $reader = $DB->get_record(self::T . 'reader', ['id' => $list[0]->readerid]);
        if ($tofamily && $reader && cards::look_of($reader, $now) === 'flower') {
            $told = self::tell_family($user, $list, (int) $list[0]->entityid) > 0 || $told;
        }
        return $told;
    }

    /**
     * The message to a reader with their late books, in the tone of the centre's skin (by the herald, to the young).
     *
     * @param \stdClass $user
     * @param \stdClass[] $list The reader's late loans, the oldest first.
     * @param int $now
     * @return bool Whether it went.
     */
    private static function message_reader(\stdClass $user, array $list, int $now): bool {
        global $DB;
        // In their language and at their hour, wherever the task runs; in the tone of the centre's skin.
        $language = force_current_language((string) $user->lang);
        $entityid = (int) $list[0]->entityid;
        $words = fn(string $key) => skins::words($entityid, $key);
        $str = fn(string $key, $a = null) => get_string($words($key), 'local_oksigeniaayvurenda', $a);
        $lines = [];
        $rows = [];
        foreach ($list as $loan) {
            $due = zones::due((int) $loan->timedue, $entityid, (int) ($loan->loanhours ?? 0) > 0);
            $lines[] = $str('noticereaderline', (object) ['title' => $loan->title, 'due' => $due]);
            $rows[] = ['line' => $str('noticereaderdue', $due), 'urgent' => true] + mail::book((int) $loan->recordid, $loan->title);
        }
        $a = (object) ['name' => $user->firstname, 'library' => format_string($list[0]->library, true, ['escape' => false]),
            'books' => implode("\n", $lines)];
        $subject = get_string(
            $words(count($list) === 1 ? 'noticereadersubject' : 'noticereadersubjectmany'),
            'local_oksigeniaayvurenda',
            $a
        );
        $body = get_string($words('noticereaderbody'), 'local_oksigeniaayvurenda', $a);
        $herald = characters::of($entityid)['herald'];
        $one = count($list) === 1;
        // To a young reader (the card with the flower), the herald tells it her way: the book misses its shelf.
        $reader = $DB->get_record(self::T . 'reader', ['id' => $list[0]->readerid]);
        // Where a late book costs something, it is said before it does; and with nothing to pay, a day in two the
        // message says it another way, by the reader's age and the library (jue-humor H26-H29).
        $warning = $reader ? sanctions::warning($entityid, $reader, $now) : '';
        $other = $one && $reader && $warning === '' && crc32($reader->id . '-' . date('Ymd', $now)) % 2;
        $look = $reader ? cards::look_of($reader, $now) : 'none';
        $late = (object) ['title' => $list[0]->title, 'due' => zones::date((int) $list[0]->timedue, 'strftimedateshort', $entityid),
            'days' => max(1, \local_oksigeniaayvurenda\core\loan_rules::days_late(
                (int) $list[0]->timedue,
                $now,
                zones::of($entityid)
            )), 'reader' => $user->firstname];
        if ($other && $look !== 'flower') {
            $skin = skins::of($entityid);
            $waiting = $DB->record_exists(self::T . 'hold', ['recordid' => $list[0]->recordid, 'status' => 'waiting']);
            $key = match (true) {
                $look === 'sky' && in_array($skin, ['school', 'secondary'], true) => 'noticereaderbodysecondary2',
                $skin === 'university' && $waiting => 'noticereaderbodyuniversity2',
                in_array($skin, ['public', 'mobile'], true) => 'noticereaderbodylay2',
                default => '',
            };
            $body = $key !== '' ? get_string($key, 'local_oksigeniaayvurenda', $late) : $body;
        }
        // Not where the characters are a portrait and a signature (a university, a company): there, no voice of theirs.
        $young = $herald['enabled'] && skins::lively($entityid) && $reader && cards::look_of($reader, $now) === 'flower'
            ? characters::say(
                $entityid,
                'herald',
                $one ? ($other ? 'heraldoverdueone2' : 'heraldoverdueone') : 'heraldoverdue',
                ['reader' => $user->firstname, 'books' => $a->books, 'title' => $late->title, 'days' => $late->days]
            ) : null;
        $heading = $subject;
        $after = $str('noticereaderafter');
        $body .= $warning !== '' ? ' ' . $warning : '';
        if ($young) {
            // What a late book costs is said to the young too, in the plain text as in the message.
            $body = $young['text'] . ($warning !== '' ? ' ' . $warning : '');
            $heading = $str($one ? 'heraldoverdueheading' : 'heraldoverdueheadingmany');
            // Where readers are of every age, the subject in the same voice as the message.
            if (in_array(skins::of($entityid), skins::FIGURES_YOUNG, true)) {
                $subject = $heading;
            }
            $after = '';
        } else if ($herald['enabled'] && $herald['signs']) {
            $body .= "\n\n" . characters::say($entityid, 'herald', 'heraldsign')['text'];
        }
        // The library of the oldest one, where the reader sees what they have.
        $url = (new \moodle_url('/local/oksigeniaayvurenda/index.php', ['library' => $list[0]->slug]))->out(false);
        $library = format_string($list[0]->library, true, ['escape' => false]);
        $told = self::send('overdue', $user, $subject, $body, $url, $library, $library, [
            'library' => $DB->get_record(self::T . 'library', ['slug' => $list[0]->slug]),
            'young' => mail::young($reader ?: null),
            'hello' => get_string('mailhello', 'local_oksigeniaayvurenda', $user->firstname),
            'heading' => $heading,
            'lead' => $young ? [$str($one ? 'heraldoverduelead' : 'heraldoverdueleadmany')] : [],
            'books' => $rows,
            'button' => ['url' => $url, 'text' => get_string('noticereaderbutton', 'local_oksigeniaayvurenda')],
            'after' => array_values(array_filter([$warning, $after], fn($line) => $line !== '')),
            'sign' => mail::sign($entityid, $reader ?: null, (bool) $young),
            'why' => get_string('mailwhyreader', 'local_oksigeniaayvurenda'),
            'prefs' => true,
        ]);
        force_current_language($language);
        return $told;
    }

    /**
     * Tells the family of a young reader which books are late, where the site keeps its families (Oksigenia Family):
     * through their account, or to their e-mail if they have none.
     *
     * @param \stdClass $child The reader's account.
     * @param \stdClass[] $list Their late loans (title, timedue, recordid, library, slug).
     * @param int $entityid
     * @return int How many adults were told.
     */
    public static function tell_family(\stdClass $child, array $list, int $entityid): int {
        global $DB;
        if (!class_exists('\\local_oksigeniafamily\\api') || !$list || practice::is($entityid) || access::closed($entityid)) {
            return 0;
        }
        $library = $DB->get_record(self::T . 'library', ['slug' => $list[0]->slug]);
        $url = (new \moodle_url('/local/oksigeniaayvurenda/index.php', ['library' => $list[0]->slug]))->out(false);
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
            // One message each, even if they are in the family twice.
            $key = $user ? 'u' . $user->id : 'e' . \core_text::strtolower($email);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $language = force_current_language((string) ($user->lang ?? ''));
            $one = count($list) === 1;
            $lines = [];
            $rows = [];
            foreach ($list as $loan) {
                $due = zones::date((int) $loan->timedue, 'strftimedateshort', $entityid);
                $lines[] = get_string('noticereaderline', 'local_oksigeniaayvurenda', (object) ['title' => $loan->title,
                    'due' => $due]);
                $rows[] = ['line' => get_string('noticereaderdue', 'local_oksigeniaayvurenda', $due), 'urgent' => true]
                    + mail::book((int) $loan->recordid, $loan->title);
            }
            $a = (object) ['child' => $child->firstname, 'books' => implode("\n", $lines),
                'library' => format_string($list[0]->library, true, ['escape' => false])];
            $str = fn(string $key) => get_string($key, 'local_oksigeniaayvurenda', $a);
            $subject = $str($one ? 'noticefamilysubject' : 'noticefamilysubjectmany');
            $hello = get_string('mailhello', 'local_oksigeniaayvurenda', $adult->firstname);
            $design = [
                'library' => $library,
                'entityid' => $entityid,
                'hello' => $hello,
                'heading' => $subject,
                'lead' => [$str($one ? 'noticefamilylead' : 'noticefamilyleadmany')],
                'books' => $rows,
                'button' => ['url' => $url, 'text' => get_string('noticereaderbutton', 'local_oksigeniaayvurenda')],
                'after' => [$str($one ? 'noticefamilyafter' : 'noticefamilyaftermany')],
                'why' => get_string('mailwhyfamily', 'local_oksigeniaayvurenda'),
            ];
            $text = $hello . "\n\n" . $str($one ? 'noticefamilylead' : 'noticefamilyleadmany') . "\n" . $a->books . "\n\n"
                . $str($one ? 'noticefamilyafter' : 'noticefamilyaftermany');
            // The library's pages are for its readers: an adult who is not one found there (or in the app) only «you are not
            // a reader», and without an account, Moodle's login. The message itself says the books and their dates; the
            // way to the library goes only to an adult who reads there too.
            $reads = $user && $DB->record_exists(self::T . 'reader', ['entityid' => $entityid, 'userid' => $user->id,
                'status' => 'active']);
            if (!$reads) {
                $design['button'] = null;
                $design['outsider'] = true;
            }
            if ($user) {
                $sent = self::send('overdue', $user, $subject, $text, $reads ? $url : '', $a->library, $a->library, $design
                    + ['prefs' => true]);
            } else {
                $sent = mailstop::send(
                    $entityid,
                    $email,
                    (string) $adult->firstname,
                    (string) $adult->lastname,
                    $a->library,
                    $subject,
                    $text,
                    $design
                );
            }
            force_current_language($language);
            $told += $sent ? 1 : 0;
        }
        return $told;
    }

    /**
     * Summaries to tutors: who in their group has books late, without titles, when their centre's rhythm says.
     *
     * @param int $now
     * @param int[]|null $centres Only these centres (those whose morning it is); all without it.
     * @return int Messages sent.
     */
    private static function tutors(int $now, ?array $centres = null): int {
        global $DB;
        $tutors = $DB->get_records_sql(
            "SELECT t.id, t.yearid, t.groupname, t.userid, t.timenotified, y.entityid
               FROM {" . self::T . "tutor} t
               JOIN {" . self::T . "year} y ON y.id = t.yearid
              WHERE y.timestart <= :a AND y.timeend > :b",
            ['a' => $now, 'b' => $now]
        );
        $sent = 0;
        $settings = [];
        foreach ($tutors as $tutor) {
            $entityid = (int) $tutor->entityid;
            if (($centres !== null && !in_array($entityid, $centres, true)) || access::closed($entityid)) {
                continue;
            }
            $settings[$entityid] ??= sanctions::settings($entityid);
            $at = $settings[$entityid]['noticetutors']
                ? notice_rules::moment($settings[$entityid], (int) $tutor->timenotified, $now, zones::of($entityid)) : null;
            if ($at !== null) {
                try {
                    $sent += self::tell_tutor($tutor, $now, true, $at) ? 1 : 0;
                } catch (\Throwable $e) {
                    self::failed('tutor ' . $tutor->id, $e);
                }
            }
        }
        return $sent;
    }

    /**
     * Tells a tutor now who in the group has books to bring back, without their titles.
     *
     * @param \stdClass $tutor With id, yearid, groupname, userid and entityid.
     * @param int $now
     * @param bool $patient The nightly summary: only the books past the centre's days of grace before a notice.
     * @param int|null $at The moment to judge the lateness at, when patient (one of the centre's days); now without it.
     * @return bool Whether a message went.
     */
    public static function tell_tutor(\stdClass $tutor, int $now, bool $patient = false, ?int $at = null): bool {
        global $DB;
        $entityid = (int) $DB->get_field(self::T . 'year', 'entityid', ['id' => $tutor->yearid]);
        $tz = zones::of($entityid);
        $today = zones::today($entityid, $now);
        $late = $DB->get_records_sql(
            "SELECT l.id, l.timedue, l.readerid, r.firstname, r.lastname, r.userid, b.name AS library, b.slug
               FROM {" . self::T . "loan} l
               JOIN {" . self::T . "reader} r ON r.id = l.readerid
               JOIN {" . self::T . "member} m ON m.readerid = r.id AND m.yearid = :yearid AND m.groupname = :groupname
               JOIN {" . self::T . "library} b ON b.id = l.libraryid
              WHERE l.timereturned IS NULL AND l.timedue < :today AND r.status IN ('active', 'left')
                    AND " . bank::reading('l.libraryid') . "
           ORDER BY r.lastname, r.firstname, l.timedue",
            ['yearid' => $tutor->yearid, 'groupname' => $tutor->groupname, 'today' => $today]
        );
        if ($patient) {
            $after = sanctions::settings($entityid)['noticeafter'];
            $late = array_filter($late, fn($loan) => self::late_open($entityid, (int) $loan->timedue, $at ?? $now, $tz) >= $after);
        }
        if (!$late) {
            return false;
        }
        $user = \core_user::get_user($tutor->userid);
        if (!$user || $user->deleted || $user->suspended) {
            return false;
        }
        $language = force_current_language((string) $user->lang);
        $readers = [];
        foreach ($late as $loan) {
            $days = loan_rules::days_late((int) $loan->timedue, $now, $tz);
            $entry = $readers[$loan->readerid] ?? ['name' => self::name($loan), 'books' => 0, 'days' => 0];
            $entry['books']++;
            $entry['days'] = max($entry['days'], $days);
            $readers[$loan->readerid] = $entry;
        }
        $lines = [];
        $people = [];
        foreach ($readers as $entry) {
            $row = get_string(
                'noticetutorrow' . ($entry['books'] === 1 ? 'one' : '') . ($entry['days'] === 1 ? 'day' : ''),
                'local_oksigeniaayvurenda',
                (object) $entry
            );
            $line = (object) ['name' => $entry['name'], 'row' => $row];
            $lines[] = get_string('noticetutorline', 'local_oksigeniaayvurenda', $line);
            $people[] = ['name' => $entry['name'], 'line' => $row];
        }
        $a = (object) ['name' => $user->firstname, 'group' => $tutor->groupname,
            'library' => format_string(reset($late)->library, true, ['escape' => false]), 'readers' => implode("\n", $lines)];
        $url = (new \moodle_url('/local/oksigeniaayvurenda/class.php', ['library' => reset($late)->slug,
            'group' => $tutor->groupname]))->out(false);
        $subject = get_string('noticetutorsubject', 'local_oksigeniaayvurenda', $a);
        $told = self::send(
            'overduetutor',
            $user,
            $subject,
            get_string('noticetutorbody', 'local_oksigeniaayvurenda', $a),
            $url,
            $tutor->groupname,
            $a->library,
            [
                'library' => $DB->get_record(self::T . 'library', ['slug' => reset($late)->slug]),
                'hello' => get_string('mailhello', 'local_oksigeniaayvurenda', $user->firstname),
                'heading' => $subject,
                'lead' => [get_string('noticetutorlead', 'local_oksigeniaayvurenda')],
                'people' => $people,
                'button' => ['url' => $url, 'text' => get_string('noticetutorbutton', 'local_oksigeniaayvurenda')],
                'after' => [get_string('noticetutorafter', 'local_oksigeniaayvurenda')],
                'why' => get_string('mailwhytutor', 'local_oksigeniaayvurenda'),
                'prefs' => true,
            ]
        );
        force_current_language($language);
        $DB->set_field(self::T . 'tutor', 'timenotified', $now, ['id' => $tutor->id]);
        return $told;
    }

    /**
     * A reader's name for a tutor: the account's when there is one.
     *
     * @param \stdClass $loan With firstname, lastname and userid of the reader.
     * @return string
     */
    private static function name(\stdClass $loan): string {
        if ($loan->userid) {
            $user = \core_user::get_user($loan->userid);
            if ($user) {
                return fullname($user);
            }
        }
        return trim($loan->firstname . ' ' . $loan->lastname);
    }

    /**
     * Sends a message from the library.
     *
     * @param string $provider
     * @param \stdClass $user
     * @param string $subject
     * @param string $body Plain text.
     * @param string $url The exact page the message is about, which Moodle and its app open from it.
     * @param string $urlname What that page is.
     * @param string $from The library that speaks: in a site that is only a library, it signs the message.
     * @param array|null $design What the e-mail shows, for mail::html(); without it, the words as they are.
     * @return bool
     */
    public static function send(
        string $provider,
        \stdClass $user,
        string $subject,
        string $body,
        string $url = '',
        string $urlname = '',
        string $from = '',
        ?array $design = null
    ): bool {
        global $OUTPUT;
        // While every centre is getting ready, only its staff hear from the library.
        if (access::shut_for((int) $user->id)) {
            return false;
        }
        // A practice library is a rehearsal: what the guided help leaves in it waits for nobody.
        $entityid = (int) ($design['entityid'] ?? (isset($design['library']->entityid) ? $design['library']->entityid : 0));
        if ($entityid && practice::is($entityid)) {
            return false;
        }
        // A centre open only to its staff tells nobody else anything yet, whoever sends it (bank, purchases, formats,
        // other libraries, voices).
        if ($entityid && access::closed($entityid) && !access::is_staff($entityid, (int) $user->id)) {
            return false;
        }
        $message = new \core\message\message();
        $message->component = 'local_oksigeniaayvurenda';
        $message->name = $provider;
        $message->userfrom = mail::from($from);
        $message->userto = $user;
        $message->subject = $subject;
        $message->fullmessage = $body;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = mail::html(($design ?? mail::plain($subject, $body)) + ['userid' => (int) $user->id]);
        $message->smallmessage = $subject;
        $message->notification = 1;
        // The app draws its own icon only beside notices of activities; anyone else's, it takes from the notice itself.
        // The coloured one, not the monologo: one ink would go black on the dark theme.
        $message->customdata = ['notificationiconurl' => $OUTPUT->image_url('icon', 'local_oksigeniaayvurenda')->out(false)];
        if ($url !== '') {
            $message->contexturl = $url;
            $message->contexturlname = $urlname;
        }
        return (bool) message_send($message);
    }
}
