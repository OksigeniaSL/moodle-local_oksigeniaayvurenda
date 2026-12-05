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
 * The bichitos of the readers without a photo: one each, kept, and nobody in a class with the same one.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_oksigeniaayvurenda\local;

/**
 * A child of six finds their own face among twenty-five on the whiteboard: it has to be theirs alone in the class, and
 * the same every day. The first time a class is shown with its faces, whoever has no bichito yet gets the first one free
 * in the class; whoever shares theirs with someone who had it first gets another. Once given, it stays, also next year
 * if nobody in the new class had it before.
 */
final class creatures {
    /** @var string Prefix of the plugin tables. */
    private const T = 'local_oksigeniaayvurenda_';

    /**
     * The bichitos of a class (or of the classes that share a shelf), giving one to whoever needs it.
     *
     * @param int $yearid
     * @param string[] $groups
     * @return array Reader id => bichito, from 1.
     */
    public static function give(int $yearid, array $groups): array {
        global $DB;
        $count = profile::creature_count();
        $groups = array_values(array_filter($groups, fn($g) => (string) $g !== ''));
        if (!$groups || !$count) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($groups, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql(
            "SELECT DISTINCT r.id, r.creature
               FROM {" . self::T . "member} m
               JOIN {" . self::T . "reader} r ON r.id = m.readerid
              WHERE m.yearid = :yearid AND m.groupname $in AND r.status = 'active'
           ORDER BY r.id",
            $params + ['yearid' => $yearid]
        );
        // With more children than drawings, each drawing as few times as it can be.
        $cap = max(1, (int) ceil(count($rows) / $count));
        $uses = array_fill(1, $count, 0);
        $given = [];
        $waiting = [];
        foreach ($rows as $row) {
            $kept = (int) $row->creature;
            if ($kept >= 1 && $kept <= $count && $uses[$kept] < $cap) {
                $uses[$kept]++;
                $given[(int) $row->id] = $kept;
            } else {
                $waiting[] = (int) $row->id;
            }
        }
        foreach ($waiting as $id) {
            // The least used, the first of them.
            $least = min($uses);
            $free = (int) array_search($least, $uses, true);
            $uses[$free]++;
            $given[$id] = $free;
            $DB->set_field(self::T . 'reader', 'creature', $free, ['id' => $id]);
        }
        ksort($given);
        return $given;
    }
}
