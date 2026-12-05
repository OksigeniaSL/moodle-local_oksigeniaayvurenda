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
 * «A class comes»: the desk when a whole class comes to the library, run by the library staff or by its tutor.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_oksigeniaayvurenda\local;

use local_oksigeniaayvurenda\core\group_order;

/**
 * At six and seven, what goes through the desk is what the centre organises: the class comes once a week, hears a story,
 * chooses, and whoever brings it lends. The desk shows that class as faces: tap a child, pass the book. A tutor may do it
 * at any library of the centre that takes classes, for the children of their own groups only, unless the centre says the
 * tutors do not lend; whatever else the desk does stays with the library staff.
 */
final class classvisit {
    /** @var string Prefix of the plugin tables. */
    private const T = 'local_oksigeniaayvurenda_';

    /** @var string[] What a tutor may ask the desk for, with the class: lend, bring back, look and undo. */
    public const TUTOR_ACTIONS = ['scan', 'lendrecord', 'giveback', 'reader', 'renew', 'note', 'condition', 'undo', 'class',
        'find'];

    /**
     * Whether a library takes classes at its desk: not a classroom's shelf, which has its own two taps, nor a bank of
     * textbooks.
     *
     * @param \stdClass $library
     * @return bool
     */
    public static function takes(\stdClass $library): bool {
        return !in_array((string) $library->kind, ['classroom', 'bank'], true);
    }

    /**
     * Whether the tutors of a centre lend to their class at its desks: yes, unless the centre said no.
     *
     * @param int $entityid
     * @return bool
     */
    public static function tutors_lend(int $entityid): bool {
        global $DB;
        $settings = json_decode((string) $DB->get_field(self::T . 'entity', 'settings', ['id' => $entityid]), true) ?: [];
        return !array_key_exists('tutorslend', $settings) || !empty($settings['tutorslend']);
    }

    /**
     * Saves whether the tutors of a centre lend to their class.
     *
     * @param int $entityid
     * @param bool $on
     */
    public static function set_tutors_lend(int $entityid, bool $on): void {
        global $DB;
        $settings = json_decode((string) $DB->get_field(self::T . 'entity', 'settings', ['id' => $entityid]), true) ?: [];
        $settings['tutorslend'] = $on ? 1 : 0;
        $DB->set_field(self::T . 'entity', 'settings', json_encode($settings), ['id' => $entityid]);
    }

    /**
     * The groups someone tutors this year, when they may bring them to this library's desk: empty for anyone else, at a
     * library that takes no classes, or where the centre's tutors do not lend.
     *
     * @param \stdClass $library
     * @param int $userid
     * @param int|null $now
     * @return string[]
     */
    public static function tutor_groups(\stdClass $library, int $userid, ?int $now = null): array {
        global $DB;
        if (!$userid || isguestuser($userid) || !self::takes($library) || !self::tutors_lend((int) $library->entityid)) {
            return [];
        }
        $year = years::around((int) $library->entityid, $now ?? time());
        $groups = array_values(array_unique(array_map('strval', $DB->get_fieldset_select(
            self::T . 'tutor',
            'groupname',
            'yearid = :yearid AND userid = :userid',
            ['yearid' => $year->id, 'userid' => $userid]
        ))));
        usort($groups, [group_order::class, 'compare']);
        return $groups;
    }

    /**
     * Whether someone may bring a class to this library's desk: the staff of the desk, any class of the centre; a tutor,
     * theirs.
     *
     * @param \stdClass $library
     * @param int $userid
     * @param string $group
     * @param int|null $now
     * @return bool
     */
    public static function may(\stdClass $library, int $userid, string $group, ?int $now = null): bool {
        if ($group === '' || !self::takes($library)) {
            return false;
        }
        if (access::can('local/oksigeniaayvurenda:desk', $library, $userid)) {
            return true;
        }
        return in_array($group, self::tutor_groups($library, $userid, $now), true);
    }

    /**
     * The classes someone may bring to this library's desk this year, the flower ones first: for the staff, every group
     * with children; for a tutor, theirs.
     *
     * @param \stdClass $library
     * @param int $userid
     * @param int|null $now
     * @return array[] name, flower (bool) and children (how many).
     */
    public static function groups(\stdClass $library, int $userid, ?int $now = null): array {
        global $DB;
        if (!self::takes($library)) {
            return [];
        }
        $now = $now ?? time();
        $entityid = (int) $library->entityid;
        $year = years::around($entityid, $now);
        $staff = access::can('local/oksigeniaayvurenda:desk', $library, $userid);
        $theirs = $staff ? null : self::tutor_groups($library, $userid, $now);
        if ($theirs === []) {
            return [];
        }
        $where = 'm.yearid = :yearid AND r.status = :active AND r.readertype NOT IN (:classroom, :library)';
        $params = ['yearid' => $year->id, 'active' => 'active', 'classroom' => 'classroom', 'library' => 'library'];
        if ($theirs !== null) {
            [$in, $more] = $DB->get_in_or_equal($theirs, SQL_PARAMS_NAMED, 'tg');
            $where .= " AND m.groupname $in";
            $params += $more;
        }
        $rows = $DB->get_records_sql(
            "SELECT m.groupname, COUNT(DISTINCT m.readerid) AS children
               FROM {" . self::T . "member} m
               JOIN {" . self::T . "reader} r ON r.id = m.readerid
              WHERE $where
           GROUP BY m.groupname",
            $params
        );
        $groups = [];
        foreach ($rows as $row) {
            $name = (string) $row->groupname;
            if ($name === '') {
                continue;
            }
            $groups[] = ['name' => $name, 'flower' => challenges::flower($entityid, (int) $year->id, $name),
                'children' => (int) $row->children];
        }
        usort($groups, fn($a, $b) => [!$a['flower']] <=> [!$b['flower']] ?: group_order::compare($a['name'], $b['name']));
        return $groups;
    }

    /**
     * A class at the desk: each child with their face, the books of this library they still have, to bring back, those
     * they took today and those they brought back today. In the order of their first names, which is how a child of six
     * is called.
     *
     * @param \stdClass $library
     * @param string $group
     * @param int|null $now
     * @return array[] id, name, firstname, photo, initial, out, today and back (lists of loanid, title and cover; out with
     *     late and when, since when they have it).
     */
    public static function children(\stdClass $library, string $group, ?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $entityid = (int) $library->entityid;
        $year = years::around($entityid, $now);
        $readers = $DB->get_records_sql(
            "SELECT DISTINCT r.id, r.entityid, r.userid, r.firstname, r.lastname, r.cardcode, r.creature
               FROM {" . self::T . "member} m
               JOIN {" . self::T . "reader} r ON r.id = m.readerid
              WHERE m.yearid = :yearid AND m.groupname = :groupname AND r.status = 'active'
                    AND r.readertype NOT IN ('classroom', 'library')",
            ['yearid' => $year->id, 'groupname' => $group]
        );
        if (!$readers) {
            return [];
        }
        $people = self::people($readers, $entityid, (int) $year->id, $group);
        [$in, $params] = $DB->get_in_or_equal(array_keys($readers), SQL_PARAMS_NAMED);
        $today = zones::today($library, $now);
        $loans = $DB->get_records_sql(
            "SELECT l.id, l.readerid, l.timeloaned, l.timedue, l.timereturned, i.recordid, rec.title
               FROM {" . self::T . "loan} l
               JOIN {" . self::T . "item} i ON i.id = l.itemid
               JOIN {" . self::T . "record} rec ON rec.id = i.recordid
              WHERE l.libraryid = :libraryid AND l.readerid $in
                    AND (l.timereturned IS NULL OR l.timeloaned >= :today OR l.timereturned >= :backtoday)
           ORDER BY l.timeloaned, l.id",
            $params + ['libraryid' => $library->id, 'today' => $today, 'backtoday' => $today]
        );
        $covers = covers::urls(array_values(array_unique(array_map(fn($l) => (int) $l->recordid, $loans))));
        $books = [];
        foreach ($loans as $loan) {
            $book = ['loanid' => (int) $loan->id, 'title' => format_string($loan->title, true, ['escape' => false]),
                'cover' => $covers[(int) $loan->recordid] ?? null];
            if ((int) $loan->timeloaned >= $today) {
                $books[(int) $loan->readerid]['today'][] = $book;
            } else if ($loan->timereturned === null) {
                $books[(int) $loan->readerid]['out'][] = $book + ['late' => (int) $loan->timedue < $now,
                    'when' => get_string('deskclasssince', 'local_oksigeniaayvurenda', zones::date(
                        (int) $loan->timeloaned,
                        'strftimedateshort',
                        $library
                    ))];
            } else {
                $books[(int) $loan->readerid]['back'][] = $book;
            }
        }
        $children = [];
        foreach ($people as $id => $person) {
            $children[] = $person + [
                'out' => $books[$id]['out'] ?? [],
                'today' => $books[$id]['today'] ?? [],
                'back' => $books[$id]['back'] ?? [],
            ];
        }
        return $children;
    }

    /**
     * Who of a class has not taken a book home yet this term, for their tutor alone, never for the board nor the class: to
     * bring them to the library at its hour or lend them one from the class's box. Any library of the centre counts,
     * the classroom's shelf too; a bank of textbooks does not. With the book a child still has from before, if any: it
     * may be why.
     *
     * @param \stdClass $library A library of the centre.
     * @param string $group
     * @param int|null $now
     * @return array[] id, name, firstname, photo, initial and still (the title they have at home since before, or '').
     */
    public static function not_yet(\stdClass $library, string $group, ?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $entityid = (int) $library->entityid;
        $year = years::around($entityid, $now);
        [$start] = challenges::bounds($year, challenges::term($year, $now));
        $readers = $DB->get_records_sql(
            "SELECT DISTINCT r.id, r.entityid, r.userid, r.firstname, r.lastname, r.cardcode, r.creature
               FROM {" . self::T . "member} m
               JOIN {" . self::T . "reader} r ON r.id = m.readerid
              WHERE m.yearid = :yearid AND m.groupname = :groupname AND r.status = 'active'
                    AND r.readertype NOT IN ('classroom', 'library')
                    AND NOT EXISTS (SELECT 1
                                      FROM {" . self::T . "loan} l
                                     WHERE l.readerid = r.id AND l.timeloaned >= :start AND l.timeloaned <= :now
                                           AND " . bank::reading('l.libraryid') . ")",
            ['yearid' => $year->id, 'groupname' => $group, 'start' => $start, 'now' => $now]
        );
        if (!$readers) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($readers), SQL_PARAMS_NAMED);
        $still = [];
        foreach (
            $DB->get_records_sql(
                "SELECT l.id, l.readerid, l.timeloaned, rec.title
                   FROM {" . self::T . "loan} l
                   JOIN {" . self::T . "item} i ON i.id = l.itemid
                   JOIN {" . self::T . "record} rec ON rec.id = i.recordid
                  WHERE l.readerid $in AND l.timereturned IS NULL AND " . bank::reading('l.libraryid') . "
               ORDER BY l.timeloaned DESC, l.id DESC",
                $params
            ) as $loan
        ) {
            $still[(int) $loan->readerid] ??= get_string('classmissingstill', 'local_oksigeniaayvurenda', (object) [
                'title' => format_string($loan->title, true, ['escape' => false]),
                'day' => zones::date((int) $loan->timeloaned, 'strftimedateshort', $entityid)]);
        }
        $children = [];
        foreach (self::people($readers, $entityid, (int) $year->id, $group) as $id => $person) {
            $children[] = $person + ['still' => $still[$id] ?? ''];
        }
        return $children;
    }

    /**
     * The children of a class as the desk and their tutor see them: the name they are called by, their photo or their
     * bichito (theirs alone in the class, the same every day) or their first letter. In the order of their first names,
     * which is how a child of six is called.
     *
     * @param \stdClass[] $readers Readers of the class, by id.
     * @param int $entityid
     * @param int $yearid
     * @param string $group
     * @return array[] By reader: id, name, firstname, photo and initial.
     */
    private static function people(array $readers, int $entityid, int $yearid, string $group): array {
        global $DB;
        $kept = profile::creatures_on($entityid) ? creatures::give($yearid, [$group]) : [];
        $users = $DB->get_records_list('user', 'id', array_values(array_filter(array_map(
            fn($r) => (int) $r->userid,
            $readers
        ))));
        $people = [];
        foreach ($readers as $reader) {
            $user = $reader->userid ? ($users[$reader->userid] ?? null) : null;
            $first = trim((string) ($user ? $user->firstname : $reader->firstname));
            $name = $user ? fullname($user) : trim($reader->firstname . ' ' . $reader->lastname);
            $name = $name !== '' ? $name : (string) $reader->cardcode;
            if (isset($kept[(int) $reader->id])) {
                $reader->creature = $kept[(int) $reader->id];
            }
            $people[(int) $reader->id] = [
                'id' => (int) $reader->id,
                'name' => $name,
                'firstname' => $first !== '' ? $first : $name,
                'photo' => profile::photo($reader, $user),
                'initial' => profile::initial($first !== '' ? $first : $name),
            ];
        }
        uasort($people, fn($a, $b) => strcoll($a['firstname'], $b['firstname']) ?: strcoll($a['name'], $b['name']));
        return $people;
    }
}
