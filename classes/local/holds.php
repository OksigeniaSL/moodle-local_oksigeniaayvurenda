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
 * Reservations: a reader waiting for a book, then a copy set aside.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_oksigeniaayvurenda\local;

use local_oksigeniaayvurenda\core\hold_rules;
use local_oksigeniaayvurenda\core\loan_rules;
use local_oksigeniaayvurenda\core\group_order;

/**
 * A reader asks for a book that is out, online if their stage may or at the desk. When a copy comes back, the desk says
 * to set it aside, and the reader hears it by a Moodle message (by any channel the centre has, Marandu too). The copy
 * waits a few school days; then it goes to the next in the queue, or back to the shelf. A copy set aside has the status
 * «held», so the catalogue does not show it as free.
 */
final class holds {
    /** @var string Prefix of the plugin tables. */
    private const T = 'local_oksigeniaayvurenda_';

    /** @var string[] Reservations still alive. */
    public const OPEN = ['waiting', 'ready'];

    /**
     * The reservation settings of a library's entity.
     *
     * @param int $entityid
     * @return array online, stages, days, max, renew.
     */
    public static function settings(int $entityid): array {
        global $DB;
        $entity = json_decode((string) $DB->get_field(self::T . 'entity', 'settings', ['id' => $entityid]), true) ?: [];
        return hold_rules::settings($entity['holds'] ?? []);
    }

    /**
     * Saves the reservation settings.
     *
     * @param int $entityid
     * @param array $settings
     */
    public static function save_settings(int $entityid, array $settings): void {
        global $DB;
        $entity = json_decode((string) $DB->get_field(self::T . 'entity', 'settings', ['id' => $entityid]), true) ?: [];
        $entity['holds'] = hold_rules::settings($settings);
        $DB->set_field(self::T . 'entity', 'settings', json_encode($entity), ['id' => $entityid]);
        \local_oksigeniaayvurenda\event\hold_settings_changed::fire($entityid);
    }

    /**
     * The stages of this year's readers, to choose those who reserve online.
     *
     * @param int $entityid
     * @param int $now
     * @return string[]
     */
    public static function stages(int $entityid, int $now): array {
        global $DB;
        $year = years::around($entityid, $now);
        $stages = $DB->get_fieldset_select(
            self::T . 'member',
            'DISTINCT stage',
            'yearid = :yearid AND stage IS NOT NULL',
            ['yearid' => $year->id]
        );
        $stages = array_values(array_filter(array_map('strval', $stages), fn($s) => trim($s) !== ''));
        return group_order::stages($stages);
    }

    /**
     * Whether a reader may reserve online in this library.
     *
     * @param \stdClass $library
     * @param int $readerid
     * @param int $now
     * @return bool
     */
    public static function online(\stdClass $library, int $readerid, int $now): bool {
        global $DB;
        $reader = $DB->get_record(self::T . 'reader', ['id' => $readerid, 'status' => 'active']);
        if (!$reader) {
            return false;
        }
        // Whoever may not borrow now, may not line up from home either: the desk is where that gets talked over.
        if (sanctions::stop((int) $library->entityid, $readerid, $now)) {
            return false;
        }
        $year = years::around((int) $library->entityid, $now);
        $stage = $DB->get_field(self::T . 'member', 'stage', ['readerid' => $readerid, 'yearid' => $year->id], IGNORE_MULTIPLE);
        return hold_rules::online(self::settings((int) $library->entityid), $reader->readertype, $stage ?: null);
    }

    /**
     * Whether a reader may renew their own loans online in this library (never in a textbook bank).
     *
     * @param \stdClass $library
     * @param int $readerid
     * @param int $now
     * @return bool
     */
    public static function renew_online(\stdClass $library, int $readerid, int $now): bool {
        global $DB;
        $reader = $DB->get_record(self::T . 'reader', ['id' => $readerid, 'status' => 'active']);
        if (!$reader || $library->kind === bank::KIND || sanctions::stop((int) $library->entityid, $readerid, $now)) {
            return false;
        }
        $year = years::around((int) $library->entityid, $now);
        $stage = $DB->get_field(self::T . 'member', 'stage', ['readerid' => $readerid, 'yearid' => $year->id], IGNORE_MULTIPLE);
        return hold_rules::renew_online(self::settings((int) $library->entityid), $reader->readertype, $stage ?: null);
    }

    /**
     * A reader's open reservation of a book in any library of their centre: one is enough (int-aty-pixel 1).
     *
     * @param int $recordid
     * @param int $readerid
     * @return \stdClass|null
     */
    public static function open_anywhere(int $recordid, int $readerid): ?\stdClass {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal(self::OPEN, SQL_PARAMS_NAMED);
        $hold = $DB->get_record_select(
            self::T . 'hold',
            "recordid = :recordid AND readerid = :readerid AND status $in",
            $params + ['recordid' => $recordid, 'readerid' => $readerid],
            '*',
            IGNORE_MULTIPLE
        );
        return $hold ?: null;
    }

    /**
     * A reservation of any library of a centre, or null.
     *
     * @param int $holdid
     * @param int $entityid
     * @return \stdClass|null
     */
    public static function of_centre(int $holdid, int $entityid): ?\stdClass {
        global $DB;
        $hold = $DB->get_record_sql(
            "SELECT h.*
               FROM {" . self::T . "hold} h
               JOIN {" . self::T . "library} b ON b.id = h.libraryid
              WHERE h.id = :id AND b.entityid = :entityid",
            ['id' => $holdid, 'entityid' => $entityid]
        );
        return $hold ?: null;
    }

    /**
     * A reader's open reservation of a book here.
     *
     * @param int $libraryid
     * @param int $recordid
     * @param int $readerid
     * @return \stdClass|null
     */
    public static function open(int $libraryid, int $recordid, int $readerid): ?\stdClass {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal(self::OPEN, SQL_PARAMS_NAMED);
        $hold = $DB->get_record_select(self::T . 'hold', "libraryid = :libraryid AND recordid = :recordid
            AND readerid = :readerid AND status $in", $params + ['libraryid' => $libraryid, 'recordid' => $recordid,
            'readerid' => $readerid], '*', IGNORE_MULTIPLE);
        return $hold ?: null;
    }

    /**
     * How many wait before a reservation.
     *
     * @param \stdClass $hold
     * @return int
     */
    public static function ahead(\stdClass $hold): int {
        global $DB;
        return hold_rules::ahead(self::waiting((int) $hold->libraryid, (int) $hold->recordid), (int) $hold->id);
    }

    /**
     * Reserves a book for a reader. It is not reserved when a copy is free here (it is on the shelf), when the reader
     * has it already, has it reserved, or has as many reservations as the library allows, or when the library has no
     * copy of it to take home.
     *
     * @param \stdClass $library
     * @param int $recordid
     * @param int $readerid
     * @param int|null $createdby
     * @param int|null $now
     * @return array ok, reason (free, has, max, nocopies) and the hold.
     */
    public static function add(\stdClass $library, int $recordid, int $readerid, ?int $createdby, ?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $items = $DB->get_records_select(
            self::T . 'item',
            "libraryid = :libraryid AND recordid = :recordid
            AND itemtype <> 'reference' AND status IN ('available', 'onloan', 'held')",
            ['libraryid' => $library->id, 'recordid' => $recordid]
        );
        if (!$items) {
            return ['ok' => false, 'reason' => 'nocopies', 'hold' => null];
        }
        if (array_filter($items, fn($i) => $i->status === 'available')) {
            return ['ok' => false, 'reason' => 'free', 'hold' => null];
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($items), SQL_PARAMS_NAMED);
        if (
            self::open_anywhere($recordid, $readerid) || $DB->record_exists_select(
                self::T . 'loan',
                "readerid = :readerid AND timereturned IS NULL AND itemid $in",
                $params + ['readerid' => $readerid]
            )
        ) {
            return ['ok' => false, 'reason' => 'has', 'hold' => null];
        }
        [$open, $oparams] = $DB->get_in_or_equal(self::OPEN, SQL_PARAMS_NAMED);
        $count = $DB->count_records_select(
            self::T . 'hold',
            "readerid = :readerid AND status $open",
            $oparams + ['readerid' => $readerid]
        );
        if ($count >= self::settings((int) $library->entityid)['max']) {
            return ['ok' => false, 'reason' => 'max', 'hold' => null];
        }
        $id = $DB->insert_record(self::T . 'hold', ['libraryid' => $library->id, 'recordid' => $recordid,
            'readerid' => $readerid, 'status' => 'waiting', 'createdby' => $createdby ?: null, 'timecreated' => $now,
            'timemodified' => $now]);
        return ['ok' => true, 'reason' => '', 'hold' => $DB->get_record(self::T . 'hold', ['id' => $id])];
    }

    /**
     * Cancels a reservation; a copy set aside for it goes to the next, or back to the shelf.
     *
     * @param int $holdid
     * @param int|null $now
     */
    public static function cancel(int $holdid, ?int $now = null): void {
        global $DB;
        $now = $now ?? time();
        $hold = $DB->get_record(self::T . 'hold', ['id' => $holdid]);
        if (!$hold || !in_array($hold->status, self::OPEN, true)) {
            return;
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->update_record(self::T . 'hold', (object) ['id' => $hold->id, 'status' => 'cancelled', 'timeclosed' => $now,
            'timemodified' => $now]);
        if ($hold->status === 'ready' && $hold->itemid) {
            self::release((int) $hold->itemid, $now, $hold->timesetaside ? (int) $hold->timesetaside : null);
        }
        $transaction->allow_commit();
    }

    /**
     * A copy is free again: it is set aside for the first who waits for its book in its library, who is told by a
     * message; if nobody waits, it goes back to the shelf. Set aside on the screen, it is really apart only when someone
     * has it in hand (at the desk, or a tutor at the classroom's shelf); otherwise it waits in «Reservations» and in «Your
     * work» for someone to fetch it.
     *
     * @param \stdClass $item
     * @param int $now
     * @param int|null $apart Since when the copy is apart, in someone's hands or on the shelf of what is set aside; null
     *     when it is still where it was (on its shelf, found in a stocktake).
     * @return \stdClass|null The reservation it is set aside for.
     */
    public static function place(\stdClass $item, int $now, ?int $apart = null): ?\stdClass {
        global $DB;
        if ($item->itemtype === 'reference') {
            return null;
        }
        $first = self::waiting((int) $item->libraryid, (int) $item->recordid, $now)[0] ?? null;
        if (!$first) {
            return null;
        }
        $entityid = (int) $DB->get_field(self::T . 'library', 'entityid', ['id' => $item->libraryid]);
        $days = self::settings($entityid)['days'];
        $DB->update_record(self::T . 'hold', (object) ['id' => $first->id, 'status' => 'ready', 'itemid' => $item->id,
            'timeready' => $now, 'timeexpires' => loan_rules::due(
                $now,
                $days,
                zones::of($entityid),
                true,
                closures::days($entityid, $now),
                zones::rest_days($entityid)
            ),
            'timenotified' => null, 'timesetaside' => $apart, 'timemodified' => $now]);
        $DB->update_record(self::T . 'item', (object) ['id' => $item->id, 'status' => 'held', 'timemodified' => $now]);
        // The message waits a little: an «Undo» at the desk right after takes it back before it goes.
        $task = new \local_oksigeniaayvurenda\task\notify_hold();
        $task->set_custom_data(['holdid' => (int) $first->id]);
        $task->set_next_run_time($now + 2 * MINSECS);
        \core\task\manager::queue_adhoc_task($task);
        return $DB->get_record(self::T . 'hold', ['id' => $first->id]);
    }

    /**
     * The reservation a copy is set aside for, if it is.
     *
     * @param int $itemid
     * @return \stdClass|null
     */
    public static function ready_for(int $itemid): ?\stdClass {
        global $DB;
        return $DB->get_record(self::T . 'hold', ['itemid' => $itemid, 'status' => 'ready'], '*', IGNORE_MULTIPLE) ?: null;
    }

    /**
     * «Already set aside»: the copy of a reservation is apart now, fetched by hand from «Reservations».
     *
     * @param int $holdid
     * @param int $libraryid Only a reservation of this library.
     * @param int|null $now
     * @return bool Whether it was still to be fetched.
     */
    public static function set_aside(int $holdid, int $libraryid, ?int $now = null): bool {
        global $DB;
        $now = $now ?? time();
        $hold = $DB->get_record(self::T . 'hold', ['id' => $holdid, 'libraryid' => $libraryid, 'status' => 'ready']);
        if (!$hold || $hold->timesetaside) {
            return false;
        }
        $DB->update_record(self::T . 'hold', (object) ['id' => $hold->id, 'timesetaside' => $now, 'timemodified' => $now]);
        return true;
    }

    /**
     * A copy set aside only on the screen passes through the desk: whoever has it in hand is told whom it is for, and it
     * is apart from then on.
     *
     * @param int $itemid
     * @param int $now
     */
    public static function in_hand(int $itemid, int $now): void {
        global $DB;
        $DB->set_field_select(
            self::T . 'hold',
            'timesetaside',
            $now,
            "itemid = :itemid AND status = 'ready' AND timesetaside IS NULL",
            ['itemid' => $itemid]
        );
    }

    /**
     * The copies set aside for a reservation that nobody has fetched yet: on the screen they wait for their reader,
     * on the shelf they are still where they were.
     *
     * @param \stdClass $library
     * @return array count, and since: when the oldest was set aside (0 without any).
     */
    public static function to_set_aside(\stdClass $library): array {
        global $DB;
        $row = $DB->get_record_sql(
            "SELECT COUNT(1) AS n, MIN(timeready) AS since
               FROM {" . self::T . "hold}
              WHERE libraryid = :libraryid AND status = 'ready' AND timesetaside IS NULL",
            ['libraryid' => $library->id]
        );
        return ['count' => (int) ($row->n ?? 0), 'since' => (int) ($row->since ?? 0)];
    }

    /**
     * After a loan: the reader's reservation of that book is fulfilled; a copy set aside for someone else and lent
     * anyway leaves that reservation waiting again, first in the queue.
     *
     * @param \stdClass $item
     * @param int $readerid
     * @param int $loanid
     * @param int $now
     * @return bool Whether a reservation of this reader was fulfilled.
     */
    public static function after_loan(\stdClass $item, int $readerid, int $loanid, int $now): bool {
        global $DB;
        $set = self::ready_for((int) $item->id);
        if ($set && (int) $set->readerid !== $readerid) {
            $DB->update_record(self::T . 'hold', (object) ['id' => $set->id, 'status' => 'waiting', 'itemid' => null,
                'timeready' => null, 'timeexpires' => null, 'timesetaside' => null, 'timemodified' => $now]);
        }
        $mine = self::open((int) $item->libraryid, (int) $item->recordid, $readerid);
        if (!$mine) {
            return false;
        }
        if ($mine->status === 'ready' && (int) $mine->itemid !== (int) $item->id) {
            // They took another copy of the same book: the one set aside for them is free again.
            self::release((int) $mine->itemid, $now, $mine->timesetaside ? (int) $mine->timesetaside : null);
        }
        $DB->update_record(self::T . 'hold', (object) ['id' => $mine->id, 'status' => 'done', 'itemid' => $item->id,
            'loanid' => $loanid, 'timeclosed' => $now, 'timemodified' => $now]);
        return true;
    }

    /**
     * Undoing a loan: the reservation it fulfilled is set aside again with that copy.
     *
     * @param int $loanid
     * @param int $now
     * @return bool Whether the copy is set aside again.
     */
    public static function undo_loan(int $loanid, int $now): bool {
        global $DB;
        $hold = $DB->get_record(self::T . 'hold', ['loanid' => $loanid, 'status' => 'done']);
        if (!$hold) {
            return false;
        }
        // The desk has it in hand: apart again.
        $DB->update_record(self::T . 'hold', (object) ['id' => $hold->id, 'status' => 'ready', 'loanid' => null,
            'timeclosed' => null, 'timesetaside' => $now, 'timemodified' => $now]);
        $DB->update_record(self::T . 'item', (object) ['id' => $hold->itemid, 'status' => 'held', 'timemodified' => $now]);
        return true;
    }

    /**
     * Undoing a return: the reservation the copy was set aside for waits again.
     *
     * @param int $itemid
     * @param int $now
     */
    public static function undo_return(int $itemid, int $now): void {
        global $DB;
        $hold = self::ready_for($itemid);
        if ($hold) {
            $DB->update_record(self::T . 'hold', (object) ['id' => $hold->id, 'status' => 'waiting', 'itemid' => null,
                'timeready' => null, 'timeexpires' => null, 'timesetaside' => null, 'timemodified' => $now]);
        }
    }

    /**
     * Whether a loan cannot be renewed because others wait for the book (unless the library allows it), or because the
     * copy was just set aside for someone.
     *
     * @param \stdClass $item
     * @return bool
     */
    public static function blocks_renewal(\stdClass $item): bool {
        global $DB;
        if (self::ready_for((int) $item->id)) {
            return true;
        }
        $entityid = (int) $DB->get_field(self::T . 'library', 'entityid', ['id' => $item->libraryid]);
        return !self::settings($entityid)['renew'] && (bool) self::waiting((int) $item->libraryid, (int) $item->recordid);
    }

    /**
     * Copies set aside past their date: the reservation expires and the copy goes to the next, or back to the shelf.
     *
     * @param int|null $now
     * @param int[]|null $centres Only these centres (those whose morning it is); all without it.
     * @return int How many expired.
     */
    public static function expire(?int $now = null, ?array $centres = null): int {
        global $DB;
        $now = $now ?? time();
        $late = $DB->get_records_select(self::T . 'hold', "status = 'ready' AND timeexpires < :now", ['now' => $now]);
        if ($centres !== null) {
            // What expires is closed, and told, in its centre's morning.
            $of = $DB->get_records_menu(self::T . 'library', null, '', 'id, entityid');
            $late = array_filter($late, fn($hold) => in_array((int) ($of[$hold->libraryid] ?? 0), $centres, true));
        }
        foreach ($late as $hold) {
            $DB->update_record(self::T . 'hold', (object) ['id' => $hold->id, 'status' => 'expired', 'timeclosed' => $now,
                'timemodified' => $now]);
            if ($hold->itemid) {
                self::release((int) $hold->itemid, $now, $hold->timesetaside ? (int) $hold->timesetaside : null);
            }
            // Whoever was told it was set aside hears it is not any more, and how to ask again.
            if ($hold->timenotified) {
                self::tell_expired($hold);
            }
        }
        return count($late);
    }

    /**
     * Tells a reader that what was set aside for them is not kept any more.
     *
     * @param \stdClass $hold
     * @return bool Whether it went.
     */
    public static function tell_expired(\stdClass $hold): bool {
        global $DB;
        $reader = $DB->get_record(self::T . 'reader', ['id' => $hold->readerid]);
        $user = $reader && $reader->userid ? \core_user::get_user($reader->userid) : null;
        $library = $DB->get_record(self::T . 'library', ['id' => $hold->libraryid]);
        if (!$user || !empty($user->deleted) || !empty($user->suspended) || !$library) {
            return false;
        }
        $language = force_current_language((string) $user->lang);
        $a = (object) [
            'title' => (string) $DB->get_field(self::T . 'record', 'title', ['id' => $hold->recordid]),
            'library' => format_string($library->name, true, ['escape' => false]),
            'until' => zones::date((int) $hold->timeexpires, 'strftimedateshort', $library),
        ];
        $str = fn(string $key) => get_string(skins::words((int) $library->entityid, $key), 'local_oksigeniaayvurenda', $a);
        $url = (new \moodle_url('/local/oksigeniaayvurenda/record.php', ['library' => $library->slug, 'id' => $hold->recordid]))
            ->out(false);
        $sent = notices::send(
            'holdready',
            $user,
            $str('holdexpiredsubject'),
            $str('holdexpiredbody'),
            $url,
            $a->title,
            $a->library,
            [
                'library' => $library,
                'young' => mail::young($reader),
                'hello' => get_string('mailhello', 'local_oksigeniaayvurenda', $user->firstname),
                'heading' => $str('holdexpiredheading'),
                'lead' => [$str('holdexpiredlead')],
                'book' => mail::book((int) $hold->recordid, $a->title, catalogue::authors_of((int) $hold->recordid)),
                'button' => ['url' => $url, 'text' => get_string('holdexpiredbutton', 'local_oksigeniaayvurenda')],
                'sign' => mail::sign((int) $library->entityid, $reader, true, $library),
                'why' => get_string('mailwhyreader', 'local_oksigeniaayvurenda'),
                'prefs' => true,
            ]
        );
        force_current_language($language);
        return $sent;
    }

    /**
     * What is set aside and nobody was told yet (its centre was getting ready): told now, while it is still kept.
     *
     * @param int|null $now
     * @param int[]|null $centres Only these centres (those whose morning it is); all without it.
     * @return int How many went.
     */
    public static function pending(?int $now = null, ?array $centres = null): int {
        global $DB;
        $now = $now ?? time();
        $sent = 0;
        $rows = $DB->get_records_select_menu(
            self::T . 'hold',
            "status = 'ready' AND timenotified IS NULL AND timeexpires > ?",
            [$now],
            'id',
            'id, libraryid'
        );
        $of = $centres !== null ? $DB->get_records_menu(self::T . 'library', null, '', 'id, entityid') : [];
        $ids = array_keys(array_filter($rows, fn($libraryid) => $centres === null
            || in_array((int) ($of[$libraryid] ?? 0), $centres, true)));
        foreach ($ids as $id) {
            $sent += self::notify((int) $id) ? 1 : 0;
        }
        return $sent;
    }

    /**
     * Sends the message of a copy set aside, once, if the reader has an account and it is still set aside.
     *
     * @param int $holdid
     * @return bool Whether it went.
     */
    public static function notify(int $holdid): bool {
        global $DB;
        $hold = $DB->get_record(self::T . 'hold', ['id' => $holdid, 'status' => 'ready']);
        if (!$hold || $hold->timenotified) {
            return false;
        }
        $reader = $DB->get_record(self::T . 'reader', ['id' => $hold->readerid]);
        $user = $reader && $reader->userid ? \core_user::get_user($reader->userid) : null;
        $library = $DB->get_record(self::T . 'library', ['id' => $hold->libraryid], '*', MUST_EXIST);
        // A centre still getting ready says it when it opens (pending()), not never.
        if (access::closed((int) $library->entityid)) {
            return false;
        }
        $DB->set_field(self::T . 'hold', 'timenotified', time(), ['id' => $hold->id]);
        if (!$user || !empty($user->deleted) || !empty($user->suspended)) {
            return false;
        }
        // In their language and at their hour, wherever the task runs; in the tone of the centre's skin.
        $language = force_current_language((string) $user->lang);
        $a = (object) [
            'title' => (string) $DB->get_field(self::T . 'record', 'title', ['id' => $hold->recordid]),
            'library' => format_string($library->name, true, ['escape' => false]),
            'until' => zones::date((int) $hold->timeexpires, 'strftimedateshort', $library),
        ];
        $str = fn(string $key) => get_string(skins::words((int) $library->entityid, $key), 'local_oksigeniaayvurenda', $a);
        $sign = mail::sign((int) $library->entityid, $reader, true, $library);
        $url = (new \moodle_url('/local/oksigeniaayvurenda/record.php', ['library' => $library->slug, 'id' => $hold->recordid]))
            ->out(false);
        $sent = notices::send(
            'holdready',
            $user,
            $str('holdreadysubject'),
            $str('holdreadybody') . ($sign ? "\n\n" . $sign['text'] : ''),
            $url,
            $a->title,
            $a->library,
            [
                'library' => $library,
                'young' => mail::young($reader),
                'preheader' => $str('holdreadypreheader'),
                'hello' => get_string('mailhello', 'local_oksigeniaayvurenda', $user->firstname),
                'heading' => $str('holdreadyheading'),
                'lead' => [$str('holdreadylead')],
                'book' => mail::book((int) $hold->recordid, $a->title, catalogue::authors_of((int) $hold->recordid)),
                'stamp' => ['label' => $str('holdreadyuntil'), 'value' => $a->until],
                'place' => ['label' => get_string('mailwhere', 'local_oksigeniaayvurenda'), 'value' => $a->library],
                'button' => ['url' => $url, 'text' => get_string('holdreadybutton', 'local_oksigeniaayvurenda')],
                'sign' => $sign,
                'why' => get_string('mailwhyreader', 'local_oksigeniaayvurenda'),
                'prefs' => true,
            ]
        );
        force_current_language($language);
        // A young reader does not read it: their family hears it too, where the centre tells families of late books.
        if (cards::look_of($reader) === 'flower' && sanctions::settings((int) $library->entityid)['noticefamilies']) {
            $sent = self::tell_family($hold, $user, $library) > 0 || $sent;
        }
        // Taken as told when it went; one that did not go (the mail failed) is tried again in the next morning.
        if (!$sent) {
            $DB->set_field(self::T . 'hold', 'timenotified', null, ['id' => $hold->id]);
        }
        return $sent;
    }

    /**
     * Tells the family of a young reader that the book they reserved is set aside, where the site keeps its families
     * (Oksigenia Family): through their account, or to their e-mail if they have none (unless they asked for no more).
     *
     * @param \stdClass $hold
     * @param \stdClass $child The reader's account.
     * @param \stdClass $library
     * @return int How many adults were told.
     */
    public static function tell_family(\stdClass $hold, \stdClass $child, \stdClass $library): int {
        global $DB;
        $entityid = (int) $library->entityid;
        if (!class_exists('\\local_oksigeniafamily\\api') || practice::is($entityid)) {
            return 0;
        }
        $title = (string) $DB->get_field(self::T . 'record', 'title', ['id' => $hold->recordid]);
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
            $a = (object) [
                'child' => $child->firstname,
                'title' => $title,
                'library' => format_string($library->name, true, ['escape' => false]),
                'until' => zones::date((int) $hold->timeexpires, 'strftimedateshort', $library),
            ];
            $str = fn(string $key) => get_string($key, 'local_oksigeniaayvurenda', $a);
            $subject = $str('holdfamilysubject');
            $hello = get_string('mailhello', 'local_oksigeniaayvurenda', $adult->firstname);
            $design = [
                'library' => $library,
                'entityid' => $entityid,
                'hello' => $hello,
                'heading' => $subject,
                'lead' => [$str('holdfamilylead')],
                'book' => mail::book((int) $hold->recordid, $title, catalogue::authors_of((int) $hold->recordid)),
                'stamp' => ['label' => $str('holdfamilyuntil'), 'value' => $a->until],
                'place' => ['label' => get_string('mailwhere', 'local_oksigeniaayvurenda'), 'value' => $a->library],
                'after' => [$str('holdfamilyafter')],
                'sign' => mail::library_sign($library),
                'why' => get_string('mailwhyfamily', 'local_oksigeniaayvurenda'),
                // The library's pages are for its readers: the message itself says the book, the day and the place.
                'outsider' => true,
            ];
            $text = $hello . "\n\n" . $str('holdfamilylead') . "\n\n" . $str('holdfamilyafter');
            if ($user) {
                $sent = notices::send('holdready', $user, $subject, $text, '', $title, $a->library, $design + ['prefs' => true]);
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
     * A reader's open reservations, for the desk and their card.
     *
     * @param int $readerid
     * @param int $now
     * @return array[] id, title, ready, until (for those set aside), ahead (for those waiting).
     */
    public static function of_reader(int $readerid, int $now): array {
        global $DB;
        $entityid = (int) $DB->get_field(self::T . 'reader', 'entityid', ['id' => $readerid]);
        $rows = $DB->get_records_sql(
            "SELECT h.*, r.title, b.slug
               FROM {" . self::T . "hold} h
               JOIN {" . self::T . "record} r ON r.id = h.recordid
               JOIN {" . self::T . "library} b ON b.id = h.libraryid
              WHERE h.readerid = :readerid AND h.status IN ('waiting', 'ready')
           ORDER BY h.status DESC, h.timecreated, h.id",
            ['readerid' => $readerid]
        );
        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'id' => (int) $row->id,
                'recordid' => (int) $row->recordid,
                // The library it waits at: its record opens there, where the hold is (int-aty-pixel 1).
                'libraryid' => (int) $row->libraryid,
                'slug' => (string) $row->slug,
                'title' => $row->title,
                'ready' => $row->status === 'ready',
                'until' => $row->status === 'ready' ? zones::date((int) $row->timeexpires, 'strftimedateshort', $entityid) : '',
                'expires' => (int) $row->timeexpires,
                'ahead' => $row->status === 'waiting' ? self::ahead($row) : 0,
            ];
        }
        return $list;
    }

    /**
     * A library's reservations: copies set aside, with their date, and the queues.
     *
     * @param \stdClass $library
     * @param int $now
     * @return array ready and waiting: lists with id, title, recordid, readerid, name, group, until or since, ahead, fetch
     *     (set aside only on the screen, to be fetched) and shelf (its label and place, or '').
     */
    public static function lists(\stdClass $library, int $now): array {
        global $DB;
        // What is still to be fetched goes first: its reader was already told to come.
        $rows = $DB->get_records_sql(
            "SELECT h.*, r.title, i.barcode, i.callnumber1, i.callnumber2, i.callnumber3, pl.label AS placelabel
               FROM {" . self::T . "hold} h
               JOIN {" . self::T . "record} r ON r.id = h.recordid
          LEFT JOIN {" . self::T . "item} i ON i.id = h.itemid
          LEFT JOIN {" . self::T . "authority} pl ON pl.id = i.locationid
              WHERE h.libraryid = :libraryid AND h.status IN ('waiting', 'ready')
           ORDER BY CASE WHEN h.status = 'ready' AND h.timesetaside IS NULL THEN 0 ELSE 1 END,
                    h.timeexpires, h.timecreated, h.id",
            ['libraryid' => $library->id]
        );
        $desk = new desk($library, 0, $now);
        $lists = ['ready' => [], 'waiting' => []];
        $format = get_string('strftimedateshort', 'langconfig');
        foreach ($rows as $row) {
            $who = $desk->reader((int) $row->readerid);
            $lists[$row->status][] = [
                'id' => (int) $row->id,
                'title' => $row->title,
                'recordid' => (int) $row->recordid,
                'readerid' => (int) $row->readerid,
                'name' => $who['name'],
                'group' => $who['group'],
                'barcode' => (string) $row->barcode,
                'until' => $row->timeexpires ? zones::date((int) $row->timeexpires, $format, $library) : '',
                'since' => zones::date((int) $row->timecreated, $format, $library),
                'ahead' => $row->status === 'waiting' ? self::ahead($row) : 0,
                'fetch' => $row->status === 'ready' && !$row->timesetaside,
                // Where to fetch it from: its label and the place it stands in.
                'shelf' => implode(', ', array_filter([
                    trim(implode(' ', array_filter([(string) $row->callnumber1, (string) $row->callnumber2,
                        (string) $row->callnumber3], fn($l) => trim($l) !== ''))),
                    catalogue::tidy_label((string) $row->placelabel),
                ], fn($part) => $part !== '')),
            ];
        }
        return $lists;
    }

    /**
     * The reservations waiting for a book in a library, in order.
     *
     * @param int $libraryid
     * @param int $recordid
     * @param int|null $now
     * @return \stdClass[]
     */
    private static function waiting(int $libraryid, int $recordid, ?int $now = null): array {
        global $DB;
        // One put off («Not yet») keeps its place but is skipped, and nobody waits behind it meanwhile (MER-03).
        return hold_rules::queue(array_values($DB->get_records_select(
            self::T . 'hold',
            "libraryid = :libraryid AND recordid = :recordid AND status = 'waiting'
             AND (timesuspended IS NULL OR timesuspended <= :now)",
            ['libraryid' => $libraryid, 'recordid' => $recordid, 'now' => $now ?? time()]
        )));
    }

    /**
     * A reservation back in the queue finds the copy that came back while it was put off: free on the shelf, it is set
     * aside now (before, the reader read «you are first» with the book free on the shelf).
     *
     * @param \stdClass $hold
     * @param int $now
     * @return \stdClass|null The reservation the copy went to.
     */
    private static function wake(\stdClass $hold, int $now): ?\stdClass {
        global $DB;
        $item = $DB->get_record_select(
            self::T . 'item',
            "libraryid = :libraryid AND recordid = :recordid AND status = 'available' AND itemtype <> 'reference'",
            ['libraryid' => $hold->libraryid, 'recordid' => $hold->recordid],
            '*',
            IGNORE_MULTIPLE
        );
        return $item && !reserves::active((int) $item->id, $now) ? self::place($item, $now) : null;
    }

    /**
     * The reservations whose «Not yet» ended: back in the queue, and with the copy that is free, if there is one.
     *
     * @param int $now
     * @return int How many came back.
     */
    public static function wake_due(int $now): int {
        global $DB;
        $back = $DB->get_records_select(
            self::T . 'hold',
            "status = 'waiting' AND timesuspended IS NOT NULL AND timesuspended <= :now",
            ['now' => $now]
        );
        foreach ($back as $hold) {
            $DB->set_field(self::T . 'hold', 'timesuspended', null, ['id' => $hold->id]);
            self::wake($hold, $now);
        }
        return count($back);
    }

    /**
     * «Not yet»: puts a reservation off until a day, keeping its place in the queue. One set aside goes back to waiting,
     * and its copy to the next, or to the shelf.
     *
     * @param int $holdid
     * @param int $until
     * @param int|null $now
     */
    public static function suspend(int $holdid, int $until, ?int $now = null): void {
        global $DB;
        $now = $now ?? time();
        $hold = $DB->get_record(self::T . 'hold', ['id' => $holdid]);
        if (!$hold || !in_array($hold->status, self::OPEN, true) || $until <= $now) {
            return;
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->update_record(self::T . 'hold', (object) ['id' => $hold->id, 'status' => 'waiting', 'itemid' => null,
            'timeready' => null, 'timeexpires' => null, 'timenotified' => null, 'timesuspended' => $until,
            'timesetaside' => null, 'timemodified' => $now]);
        if ($hold->status === 'ready' && $hold->itemid) {
            self::release((int) $hold->itemid, $now, $hold->timesetaside ? (int) $hold->timesetaside : null);
        }
        $transaction->allow_commit();
    }

    /**
     * Back in the queue, in its place, before the day the reader had put it off to.
     *
     * @param int $holdid
     * @param int|null $now
     */
    public static function resume(int $holdid, ?int $now = null): void {
        global $DB;
        $now = $now ?? time();
        $DB->set_field_select(
            self::T . 'hold',
            'timesuspended',
            null,
            "id = :id AND status = 'waiting'",
            ['id' => $holdid]
        );
        $DB->set_field(self::T . 'hold', 'timemodified', $now, ['id' => $holdid]);
        $hold = $DB->get_record(self::T . 'hold', ['id' => $holdid, 'status' => 'waiting']);
        if ($hold) {
            self::wake($hold, $now);
        }
    }

    /**
     * A copy no longer set aside: to the next who waits, or back to the shelf. One that was apart stays apart for the
     * next.
     *
     * @param int $itemid
     * @param int $now
     * @param int|null $apart Since when it is apart, if it is.
     */
    private static function release(int $itemid, int $now, ?int $apart = null): void {
        global $DB;
        $item = $DB->get_record(self::T . 'item', ['id' => $itemid]);
        if (!$item || $item->status !== 'held') {
            return;
        }
        if (!self::place($item, $now, $apart)) {
            $DB->update_record(self::T . 'item', (object) ['id' => $item->id, 'status' => 'available', 'timemodified' => $now]);
        }
    }
}
