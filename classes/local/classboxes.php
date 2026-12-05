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
 * A box for each class, in one step: the classroom shelves of the classes chosen and a box for each, filled with books of
 * their age.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_oksigeniaayvurenda\local;

use local_oksigeniaayvurenda\core\group_order;

/**
 * Where it works with the youngest, each class has twenty-five or thirty books in the classroom, changed every term. Done
 * by hand it is an afternoon per class; here, one step. The library chooses the classes and how many books; each class
 * gets its classroom shelf (if it had none) and a box being filled, with books that children of that age took home in
 * other years, from as many corners as there are, never the same title in two boxes, nor what the class had before
 * this year. The library looks, changes what it wants, prints the list to take them from the shelves in one walk, and
 * sends them all. What the boxes are and do is lots's: this only fills them.
 */
final class classboxes {
    /** @var string Prefix of the plugin tables. */
    private const T = 'local_oksigeniaayvurenda_';

    /** @var int[] How many books a box may take. */
    public const SIZES = [20, 25, 30];

    /** @var int How many, unless the library says otherwise. */
    public const SIZE = 25;

    /**
     * The classes of this year, in the order of the school, each with its course, its classroom shelf (if it has one)
     * and whether a box of this library is with it or being filled for it.
     *
     * @param \stdClass $library
     * @param int|null $now
     * @return array[] name, stage, course (its number, or null), flower, children, shelfid (0 without one) and box (open,
     *     out or '').
     */
    public static function classes(\stdClass $library, ?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $year = years::around((int) $library->entityid, $now);
        $rows = $DB->get_records_sql(
            "SELECT m.groupname, MAX(m.stage) AS stage, COUNT(DISTINCT m.readerid) AS children
               FROM {" . self::T . "member} m
               JOIN {" . self::T . "reader} r ON r.id = m.readerid
              WHERE m.yearid = :yearid AND r.status = 'active' AND r.readertype NOT IN ('classroom', 'library')
           GROUP BY m.groupname",
            ['yearid' => $year->id]
        );
        $shelves = self::shelves((int) $library->entityid);
        $boxes = [];
        foreach (
            $DB->get_records_select(
                self::T . 'lot',
                "libraryid = :libraryid AND status IN ('open', 'out')",
                ['libraryid' => $library->id],
                'timecreated',
                'id, tolibraryid, status'
            ) as $lot
        ) {
            // Being filled says more than sent: it is what is to be done.
            $boxes[(int) $lot->tolibraryid] = ($boxes[(int) $lot->tolibraryid] ?? '') === 'open' ? 'open' : $lot->status;
        }
        $classes = [];
        foreach ($rows as $row) {
            $name = (string) $row->groupname;
            if ($name === '') {
                continue;
            }
            $shelfid = $shelves[$name] ?? 0;
            $classes[] = ['name' => $name, 'stage' => (string) $row->stage,
                'course' => self::course((string) $row->stage, $name)['number'],
                'flower' => challenges::flower((int) $library->entityid, (int) $year->id, $name),
                'children' => (int) $row->children, 'shelfid' => $shelfid, 'box' => $shelfid ? ($boxes[$shelfid] ?? '') : ''];
        }
        usort($classes, fn($a, $b) => group_order::compare($a['name'], $b['name'], $a['stage'], $b['stage']));
        return $classes;
    }

    /**
     * The books for the boxes of some classes, without making anything: for each class, up to $size copies of this
     * library, free and in no box, of books that children of its age took home before (the most taken first), dealt so
     * that every box gets of the best and of every corner; never one title in two boxes, nor what the class had in a box
     * this year.
     *
     * @param \stdClass $library
     * @param string[] $groups
     * @param int $size
     * @param int|null $now
     * @return array Group => itemid, recordid, title and corner (its code, '' without one).
     */
    public static function propose(\stdClass $library, array $groups, int $size, ?int $now = null): array {
        $now = $now ?? time();
        $entityid = (int) $library->entityid;
        $year = years::around($entityid, $now);
        $size = in_array($size, self::SIZES, true) ? $size : self::SIZE;
        $groups = array_values(array_unique(array_filter(array_map('strval', $groups), fn($g) => $g !== '')));
        $proposal = array_fill_keys($groups, []);
        if (!$groups) {
            return $proposal;
        }
        $copies = self::free_copies($library);
        $corners = self::corners($library, array_keys($copies));
        $used = [];
        // The classes of one course share a ranking; those of another, theirs.
        $courses = self::courses($entityid);
        $bycourse = [];
        foreach ($groups as $group) {
            $course = $courses[$year->id . '|' . $group] ?? self::course('', $group);
            $bycourse[$course['stage'] . '|' . $course['number']][] = $group;
        }
        foreach ($bycourse as $classes) {
            $course = $courses[$year->id . '|' . $classes[0]] ?? self::course('', $classes[0]);
            $ranked = self::ranked($entityid, $course, $courses, $copies, $corners);
            $had = [];
            foreach ($classes as $group) {
                $had[$group] = self::had($library, $group, (int) $year->id);
            }
            foreach ($ranked as $recordid) {
                if (isset($used[$recordid])) {
                    continue;
                }
                // To the box with fewest books that can take it, the first of them on a tie.
                $to = null;
                foreach ($classes as $group) {
                    if (
                        count($proposal[$group]) < $size && !isset($had[$group][$recordid])
                            && ($to === null || count($proposal[$group]) < count($proposal[$to]))
                    ) {
                        $to = $group;
                    }
                }
                if ($to === null) {
                    continue;
                }
                $used[$recordid] = true;
                $proposal[$to][] = $copies[$recordid] + ['corner' => $corners[$recordid] ?? ''];
            }
        }
        return $proposal;
    }

    /**
     * The books children of a class's course take most that are free now in this library, for the desk when the class
     * comes: the same order as its box would have.
     *
     * @param \stdClass $library
     * @param string $group
     * @param int $limit
     * @param int|null $now
     * @return array[] recordid, title, cover and free (1).
     */
    public static function suggest(\stdClass $library, string $group, int $limit = 9, ?int $now = null): array {
        $now = $now ?? time();
        $entityid = (int) $library->entityid;
        $year = years::around($entityid, $now);
        $courses = self::courses($entityid);
        $course = $courses[$year->id . '|' . $group] ?? self::course('', $group);
        $copies = self::free_copies($library);
        $corners = self::corners($library, array_keys($copies));
        $chosen = array_slice(self::ranked($entityid, $course, $courses, $copies, $corners), 0, $limit);
        $covers = covers::urls($chosen);
        return array_map(fn($recordid) => ['recordid' => $recordid, 'title' => format_string(
            $copies[$recordid]['title'],
            true,
            ['escape' => false]
        ), 'cover' => $covers[$recordid] ?? null, 'free' => 1], $chosen);
    }

    /**
     * Makes the boxes of some classes: a classroom shelf for each class without one, and a box being filled for each,
     * with what propose() gives, back by the end of this term. A class that has a box being filled keeps it as it is.
     *
     * @param \stdClass $library
     * @param string[] $groups
     * @param int $size
     * @param int $userid
     * @param int|null $now
     * @return array Group => its box (the one it had, if it had one being filled).
     */
    public static function prepare(\stdClass $library, array $groups, int $size, int $userid, ?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $entityid = (int) $library->entityid;
        $year = years::around($entityid, $now);
        $ends = challenges::ends($year);
        $due = $ends[challenges::term($year, $now) - 1] ?? null;
        $shelves = self::shelves($entityid);
        $boxes = [];
        $todo = [];
        foreach (array_unique(array_map('strval', $groups)) as $group) {
            if ($group === '') {
                continue;
            }
            $shelfid = $shelves[$group] ?? 0;
            $open = $shelfid ? $DB->get_field_select(self::T . 'lot', 'id', "libraryid = :libraryid AND tolibraryid = :to
                AND status = 'open'", ['libraryid' => $library->id, 'to' => $shelfid], IGNORE_MULTIPLE) : false;
            if ($open) {
                $boxes[$group] = (int) $open;
                continue;
            }
            $todo[] = $group;
        }
        $proposal = self::propose($library, $todo, $size, $now);
        $transaction = $DB->start_delegated_transaction();
        foreach ($todo as $group) {
            $shelfid = $shelves[$group] ?? 0;
            if (!$shelfid) {
                $shelfid = (int) libraries::create_library($entityid, ['name' => get_string(
                    'classboxesshelf',
                    'local_oksigeniaayvurenda',
                    $group
                ), 'kind' => 'classroom', 'parentid' => $library->id, 'groups' => [$group]], $now)->id;
            }
            $lotid = lots::create(
                $library,
                get_string('classboxesbox', 'local_oksigeniaayvurenda', $group),
                $shelfid,
                $due,
                $userid,
                $now
            );
            foreach ($proposal[$group] as $copy) {
                $DB->insert_record(self::T . 'lotitem', ['lotid' => $lotid, 'itemid' => $copy['itemid']]);
            }
            $boxes[$group] = $lotid;
        }
        $transaction->allow_commit();
        return $boxes;
    }

    /**
     * Changes a book of a box being filled for another of its corner that is free and that the class has not had; if
     * the corner has none left, for any other.
     *
     * @param \stdClass $lot
     * @param int $itemid
     * @param int|null $now
     * @return array|null The new one (itemid, recordid, title, corner), or null if there is none to give.
     */
    public static function swap(\stdClass $lot, int $itemid, ?int $now = null): ?array {
        global $DB;
        if ($lot->status !== 'open' || !$DB->record_exists(self::T . 'lotitem', ['lotid' => $lot->id, 'itemid' => $itemid])) {
            return null;
        }
        $now = $now ?? time();
        $library = $DB->get_record(self::T . 'library', ['id' => $lot->libraryid], '*', MUST_EXIST);
        $shelf = $DB->get_record(self::T . 'library', ['id' => $lot->tolibraryid], '*', MUST_EXIST);
        $group = shelf::groups($shelf)[0] ?? '';
        $year = years::around((int) $library->entityid, $now);
        $old = (int) $DB->get_field(self::T . 'item', 'recordid', ['id' => $itemid]);
        $copies = self::free_copies($library);
        $corners = self::corners($library, array_merge(array_keys($copies), [$old]));
        $had = $group !== '' ? self::had($library, $group, (int) $year->id) : [];
        $courses = self::courses((int) $library->entityid);
        $course = $courses[$year->id . '|' . $group] ?? self::course('', $group);
        $ranked = array_values(array_filter(
            self::ranked((int) $library->entityid, $course, $courses, $copies, $corners),
            fn($recordid) => !isset($had[$recordid]) && $recordid !== $old
        ));
        $corner = $corners[$old] ?? '';
        $same = array_values(array_filter($ranked, fn($recordid) => ($corners[$recordid] ?? '') === $corner));
        $new = $same[0] ?? $ranked[0] ?? null;
        if ($new === null) {
            return null;
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records(self::T . 'lotitem', ['lotid' => $lot->id, 'itemid' => $itemid]);
        $DB->insert_record(self::T . 'lotitem', ['lotid' => $lot->id, 'itemid' => $copies[$new]['itemid']]);
        $transaction->allow_commit();
        return $copies[$new] + ['corner' => $corners[$new] ?? ''];
    }

    /**
     * The list to take the books of the boxes being filled for classrooms from the shelves, in one walk: in the order of
     * the shelf, with the box of each.
     *
     * @param \stdClass $library
     * @return array[] lotid, box (its name), title, callnumber, barcode.
     */
    public static function walk(\stdClass $library): array {
        global $DB;
        $rows = $DB->get_records_sql(
            "SELECT li.id, l.id AS lotid, l.name AS box, rec.title, i.barcode, i.callnumber1, i.callnumber2, i.callnumber3,
                    i.shelfkey
               FROM {" . self::T . "lot} l
               JOIN {" . self::T . "library} b ON b.id = l.tolibraryid
               JOIN {" . self::T . "lotitem} li ON li.lotid = l.id
               JOIN {" . self::T . "item} i ON i.id = li.itemid
               JOIN {" . self::T . "record} rec ON rec.id = i.recordid
              WHERE l.libraryid = :libraryid AND l.status = 'open' AND b.kind = 'classroom'",
            ['libraryid' => $library->id]
        );
        $list = array_map(fn($r) => ['lotid' => (int) $r->lotid, 'box' => $r->box, 'title' => $r->title,
            'callnumber' => trim(implode(' ', array_filter([$r->callnumber1, $r->callnumber2, $r->callnumber3]))),
            'barcode' => $r->barcode, 'key' => (string) $r->shelfkey], array_values($rows));
        usort($list, fn($a, $b) => strcmp($a['key'], $b['key']) ?: strcoll($a['title'], $b['title']));
        return array_map(function ($row) {
            unset($row['key']);
            return $row;
        }, $list);
    }

    /**
     * The boxes being filled for classrooms, in the order of the school, each with its books and their corners: what the
     * library looks at before sending them.
     *
     * @param \stdClass $library
     * @return array[] lot, group (the shelf's classes) and items (itemid, recordid, title, corner).
     */
    public static function open_boxes(\stdClass $library): array {
        global $DB;
        $lots = $DB->get_records_sql(
            "SELECT l.*
               FROM {" . self::T . "lot} l
               JOIN {" . self::T . "library} b ON b.id = l.tolibraryid
              WHERE l.libraryid = :libraryid AND l.status = 'open' AND b.kind = 'classroom'",
            ['libraryid' => $library->id]
        );
        $boxes = [];
        $records = [];
        foreach ($lots as $lot) {
            $shelf = $DB->get_record(self::T . 'library', ['id' => $lot->tolibraryid]);
            $items = array_values(array_map(fn($r) => ['itemid' => (int) $r->itemid, 'recordid' => (int) $r->recordid,
                'title' => $r->title], $DB->get_records_sql(
                    "SELECT li.id, li.itemid, i.recordid, rec.title
                       FROM {" . self::T . "lotitem} li
                       JOIN {" . self::T . "item} i ON i.id = li.itemid
                       JOIN {" . self::T . "record} rec ON rec.id = i.recordid
                      WHERE li.lotid = :lotid
                   ORDER BY li.id",
                    ['lotid' => $lot->id]
                )));
            $records = array_merge($records, array_column($items, 'recordid'));
            $boxes[] = ['lot' => $lot, 'group' => implode(', ', shelf::groups($shelf)), 'items' => $items];
        }
        $corners = self::corners($library, array_values(array_unique($records)));
        foreach ($boxes as $i => $box) {
            foreach ($box['items'] as $j => $item) {
                $boxes[$i]['items'][$j]['corner'] = $corners[$item['recordid']] ?? '';
            }
        }
        usort($boxes, fn($a, $b) => group_order::compare($a['group'], $b['group']));
        return $boxes;
    }

    /**
     * A copy as a box shows it.
     *
     * @param \stdClass $library
     * @param int $itemid
     * @return array|null itemid, recordid, title and corner.
     */
    public static function copy(\stdClass $library, int $itemid): ?array {
        global $DB;
        $row = $DB->get_record_sql(
            "SELECT i.id, i.recordid, rec.title
               FROM {" . self::T . "item} i
               JOIN {" . self::T . "record} rec ON rec.id = i.recordid
              WHERE i.id = :id AND i.entityid = :entityid",
            ['id' => $itemid, 'entityid' => $library->entityid]
        );
        return $row ? ['itemid' => (int) $row->id, 'recordid' => (int) $row->recordid, 'title' => $row->title,
            'corner' => self::corners($library, [(int) $row->recordid])[(int) $row->recordid] ?? ''] : null;
    }

    /**
     * Free copies for a box being filled, by words of their title, author or subject.
     *
     * @param \stdClass $lot
     * @param string $words
     * @param int $limit
     * @return array[] itemid, recordid, title and corner.
     */
    public static function find(\stdClass $lot, string $words, int $limit = 8): array {
        global $DB;
        $library = $DB->get_record(self::T . 'library', ['id' => $lot->libraryid], '*', MUST_EXIST);
        $found = [];
        foreach (lots::suggest($lot, $words, $limit) as $suggestion) {
            $itemid = (int) $DB->get_field(self::T . 'item', 'id', ['entityid' => $library->entityid,
                'barcode' => $suggestion['barcode']], IGNORE_MULTIPLE);
            $copy = $itemid ? self::copy($library, $itemid) : null;
            if ($copy) {
                $found[] = $copy;
            }
        }
        return $found;
    }

    /**
     * The name and the colour of each corner of a library, by its code.
     *
     * @param \stdClass $library
     * @return array Code => label and colour (the number of the cover colour).
     */
    public static function corner_names(\stdClass $library): array {
        $names = [];
        foreach (genres::of($library) as $genre) {
            $names[$genre['code']] = ['label' => $genre['label'], 'colour' => (int) $genre['colour']];
        }
        return $names;
    }

    /**
     * Sends every box being filled for a classroom: their books go to the classroom shelves.
     *
     * @param \stdClass $library
     * @param int|null $now
     * @return array boxes (how many went) and copies (how many books).
     */
    public static function send_all(\stdClass $library, ?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $lots = $DB->get_records_sql(
            "SELECT l.*
               FROM {" . self::T . "lot} l
               JOIN {" . self::T . "library} b ON b.id = l.tolibraryid
              WHERE l.libraryid = :libraryid AND l.status = 'open' AND b.kind = 'classroom'",
            ['libraryid' => $library->id]
        );
        $boxes = 0;
        $copies = 0;
        foreach ($lots as $lot) {
            if (!$DB->record_exists(self::T . 'lotitem', ['lotid' => $lot->id])) {
                continue;
            }
            $copies += lots::send($lot, $now);
            $boxes++;
        }
        return ['boxes' => $boxes, 'copies' => $copies];
    }

    /**
     * The classroom shelf of each group of a centre: the first that serves it alone, else the first that serves it with
     * others.
     *
     * @param int $entityid
     * @return array Group => shelf.
     */
    private static function shelves(int $entityid): array {
        global $DB;
        $alone = [];
        $shared = [];
        foreach ($DB->get_records(self::T . 'library', ['entityid' => $entityid, 'kind' => 'classroom'], 'id') as $shelf) {
            $groups = shelf::groups($shelf);
            foreach ($groups as $group) {
                if (count($groups) === 1) {
                    $alone[$group] = $alone[$group] ?? (int) $shelf->id;
                } else {
                    $shared[$group] = $shared[$group] ?? (int) $shelf->id;
                }
            }
        }
        return $alone + $shared;
    }

    /**
     * One free copy of each book of the library that can go in a box: on the shelf, to take home, in no box.
     *
     * @param \stdClass $library
     * @return array Record => itemid, recordid, title.
     */
    private static function free_copies(\stdClass $library): array {
        global $DB;
        $rows = $DB->get_recordset_sql(
            "SELECT i.id, i.recordid, rec.title
               FROM {" . self::T . "item} i
               JOIN {" . self::T . "record} rec ON rec.id = i.recordid
              WHERE i.libraryid = :libraryid AND i.status = 'available' AND i.itemtype <> 'reference'
                    AND NOT EXISTS (SELECT 1 FROM {" . self::T . "lotitem} li JOIN {" . self::T . "lot} l ON l.id = li.lotid
                                     WHERE li.itemid = i.id AND li.timeback IS NULL AND l.status <> 'back')
           ORDER BY i.recordid, i.barcode",
            ['libraryid' => $library->id]
        );
        $copies = [];
        foreach ($rows as $row) {
            $copies[(int) $row->recordid] = $copies[(int) $row->recordid]
                ?? ['itemid' => (int) $row->id, 'recordid' => (int) $row->recordid, 'title' => $row->title];
        }
        $rows->close();
        return $copies;
    }

    /**
     * The corner of each book, by the library's genres: the first that has it.
     *
     * @param \stdClass $library
     * @param int[] $recordids
     * @return array Record => corner code.
     */
    private static function corners(\stdClass $library, array $recordids): array {
        $corners = [];
        if (!$recordids) {
            return $corners;
        }
        foreach (genres::records($library, $recordids) as $code => $records) {
            foreach (array_keys($records) as $recordid) {
                $corners[(int) $recordid] = $corners[(int) $recordid] ?? (string) $code;
            }
        }
        return $corners;
    }

    /**
     * The course of a class: its stage as the centre writes it and the first number of its name (or of its stage), as
     * «1º A» of Primaria. Classes of the same course read alike, whatever their letter or their year.
     *
     * @param string $stage
     * @param string $group
     * @return array stage (normalised) and number (null without one).
     */
    private static function course(string $stage, string $group): array {
        return ['stage' => \local_oksigeniaayvurenda\core\text::normalise($stage),
            'number' => preg_match('/\d+/', $group . ' ' . $stage, $found) ? (int) $found[0] : null];
    }

    /**
     * The courses of a centre's classes, of every year: (year, group) => course.
     *
     * @param int $entityid
     * @return array «yearid|group» => course.
     */
    private static function courses(int $entityid): array {
        global $DB;
        $rows = $DB->get_recordset_sql(
            "SELECT m.yearid, m.groupname, MAX(m.stage) AS stage
               FROM {" . self::T . "member} m
               JOIN {" . self::T . "year} y ON y.id = m.yearid
              WHERE y.entityid = :entityid
           GROUP BY m.yearid, m.groupname",
            ['entityid' => $entityid]
        );
        $courses = [];
        foreach ($rows as $row) {
            $courses[$row->yearid . '|' . $row->groupname] = self::course((string) $row->stage, (string) $row->groupname);
        }
        $rows->close();
        return $courses;
    }

    /**
     * The books children of a course took home at the centre, in any year, the most taken first; then, for when those
     * do not fill the boxes, those of the course just above and just below in the same stage.
     *
     * @param int $entityid
     * @param array $course As course() gives it.
     * @param array $courses As courses() gives them.
     * @return array same and near: records.
     */
    private static function taken_in_course(int $entityid, array $course, array $courses): array {
        global $DB;
        if ($course['number'] === null) {
            return ['same' => [], 'near' => []];
        }
        // The classes of that course, and of the ones beside it, year by year.
        $same = [];
        $near = [];
        foreach ($courses as $key => $other) {
            if ($other['stage'] !== $course['stage'] || $other['number'] === null) {
                continue;
            }
            [$yearid, $group] = explode('|', $key, 2);
            $gap = abs($other['number'] - $course['number']);
            if ($gap === 0) {
                $same[(int) $yearid][] = $group;
            } else if ($gap === 1) {
                $near[(int) $yearid][] = $group;
            }
        }
        $count = function (array $byyear) use ($DB, $entityid): array {
            $taken = [];
            foreach ($byyear as $yearid => $groups) {
                foreach (array_chunk($groups, 500) as $chunk) {
                    [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
                    $rows = $DB->get_records_sql_menu(
                        "SELECT i.recordid, COUNT(1)
                           FROM {" . self::T . "loan} l
                           JOIN {" . self::T . "item} i ON i.id = l.itemid
                           JOIN {" . self::T . "library} b ON b.id = l.libraryid
                          WHERE b.entityid = :entityid AND l.yearid = :yearid AND l.groupname $in
                       GROUP BY i.recordid",
                        $params + ['entityid' => $entityid, 'yearid' => $yearid]
                    );
                    foreach ($rows as $recordid => $times) {
                        $taken[(int) $recordid] = ($taken[(int) $recordid] ?? 0) + (int) $times;
                    }
                }
            }
            // The most taken first; on a tie, the older record, so the order does not change from one call to another.
            uksort($taken, fn($a, $b) => $taken[$b] <=> $taken[$a] ?: $a <=> $b);
            return array_keys($taken);
        };
        $first = $count($same);
        return ['same' => $first, 'near' => array_values(array_diff($count($near), $first))];
    }

    /**
     * The books for a course that have a free copy, in the order they are dealt: those of the course, by turns from each
     * corner, and after them those of the courses beside it, the same way.
     *
     * @param int $entityid
     * @param array $course
     * @param array $courses
     * @param array $copies As free_copies() gives them.
     * @param array $corners
     * @return int[]
     */
    private static function ranked(int $entityid, array $course, array $courses, array $copies, array $corners): array {
        $taken = self::taken_in_course($entityid, $course, $courses);
        $free = fn(array $records) => array_values(array_filter($records, fn($recordid) => isset($copies[$recordid])));
        return array_merge(
            self::interleave($free($taken['same']), $corners),
            self::interleave($free($taken['near']), $corners)
        );
    }

    /**
     * The books a class had in boxes of this library this school year.
     *
     * @param \stdClass $library
     * @param string $group
     * @param int $yearid
     * @return array Record => true.
     */
    private static function had(\stdClass $library, string $group, int $yearid): array {
        global $DB;
        $year = $DB->get_record(self::T . 'year', ['id' => $yearid], 'id, timestart', MUST_EXIST);
        $shelves = [];
        foreach ($DB->get_records(self::T . 'library', ['entityid' => $library->entityid, 'kind' => 'classroom']) as $shelf) {
            if (in_array($group, shelf::groups($shelf), true)) {
                $shelves[] = (int) $shelf->id;
            }
        }
        if (!$shelves) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($shelves, SQL_PARAMS_NAMED);
        return array_fill_keys(array_map('intval', $DB->get_fieldset_sql(
            "SELECT DISTINCT i.recordid
               FROM {" . self::T . "lot} l
               JOIN {" . self::T . "lotitem} li ON li.lotid = l.id
               JOIN {" . self::T . "item} i ON i.id = li.itemid
              WHERE l.libraryid = :libraryid AND l.tolibraryid $in AND l.timecreated >= :start",
            $params + ['libraryid' => $library->id, 'start' => $year->timestart]
        )), true);
    }

    /**
     * The ranked books taken in turns from each corner, so the first books dealt are of every corner: the corner of the
     * best book first, then the next, and so on; books without a corner make one more.
     *
     * @param int[] $ranked
     * @param array $corners Record => corner code.
     * @return int[]
     */
    private static function interleave(array $ranked, array $corners): array {
        $queues = [];
        foreach ($ranked as $recordid) {
            $queues[$corners[$recordid] ?? ''][] = $recordid;
        }
        $queues = array_values($queues);
        $dealt = [];
        for ($i = 0; count($dealt) < count($ranked); $i++) {
            foreach ($queues as $queue) {
                if (isset($queue[$i])) {
                    $dealt[] = $queue[$i];
                }
            }
        }
        return $dealt;
    }
}
