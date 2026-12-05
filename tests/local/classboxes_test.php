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

namespace local_oksigeniaayvurenda\local;

/**
 * Tests for a box for each class.
 *
 * @package    local_oksigeniaayvurenda
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniaayvurenda\local\classboxes
 */
#[\PHPUnit\Framework\Attributes\CoversClass(classboxes::class)]
final class classboxes_test extends \advanced_testcase {
    /** @var string Prefix of the plugin tables. */
    private const T = 'local_oksigeniaayvurenda_';

    /**
     * Last year, the children of 1º took home the books of 1º; those of 2º, others; those of 6º, books of 6º. This year,
     * a box for each 1º: the books of 1º first, dealt among them, then those of 2º; never those of 6º, nor one title in
     * two boxes; and nothing that is out or in another box.
     */
    public function test_boxes_of_their_course(): void {
        global $DB;
        $this->resetAfterTest();
        /** @var \local_oksigeniaayvurenda_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $central = $gen->create_library();
        $entityid = (int) $central->entityid;
        $now = time();
        $this->setAdminUser();
        $zone = \core_date::get_server_timezone_object();
        $year = $gen->create_year(['entityid' => $entityid]
            + \local_oksigeniaayvurenda\core\school_year::around($now, '09-01', $zone));
        $last = $gen->create_year(['entityid' => $entityid]
            + \local_oksigeniaayvurenda\core\school_year::around((int) $year->timestart - DAYSECS, '09-01', $zone));
        $books = function (string $prefix, int $n) use ($gen, $central): array {
            $items = [];
            for ($i = 1; $i <= $n; $i++) {
                $items[] = $gen->create_item(['libraryid' => $central->id, 'recordid' => $gen->create_record([
                    'entityid' => $central->entityid, 'title' => sprintf('%s %02d', $prefix, $i)])->id]);
            }
            return $items;
        };
        $first = $books('Primero', 12);
        $second = $books('Segundo', 6);
        $sixth = $books('Sexto', 8);
        $taken = function (array $items, string $group, int $times) use ($gen, $central, $last): void {
            $reader = $gen->create_reader(['entityid' => $central->entityid]);
            $gen->create_member(['yearid' => $last->id, 'groupname' => $group, 'stage' => 'Primaria',
                'readerid' => $reader->id]);
            foreach ($items as $i => $item) {
                // The first ones, more often: the order of the ranking.
                for ($t = 0; $t < $times + count($items) - $i; $t++) {
                    $gen->create_loan(['libraryid' => $central->id, 'itemid' => $item->id, 'readerid' => $reader->id,
                        'yearid' => $last->id, 'groupname' => $group, 'timeloaned' => (int) $last->timestart + DAYSECS,
                        'timereturned' => (int) $last->timestart + 2 * DAYSECS]);
                }
            }
        };
        $taken($first, '1º B', 1);
        $taken($second, '2º A', 1);
        $taken($sixth, '6º A', 30);
        foreach (['1º A', '1º B', '2º A'] as $group) {
            $gen->create_member(['yearid' => $year->id, 'groupname' => $group, 'stage' => 'Primaria',
                'readerid' => $gen->create_reader(['entityid' => $central->entityid])->id]);
        }
        // One of 1º is out now; it does not go in a box.
        $DB->set_field(self::T . 'item', 'status', 'onloan', ['id' => $first[11]->id]);

        $classes = classboxes::classes($central, $now);
        $this->assertSame(['1º A', '1º B', '2º A'], array_column($classes, 'name'));
        $this->assertSame([1, 1, 2], array_column($classes, 'course'));

        $proposal = classboxes::propose($central, ['1º A', '1º B'], 20, $now);
        $titles = fn(array $box) => array_column($box, 'title');
        $all = array_merge($titles($proposal['1º A']), $titles($proposal['1º B']));
        $this->assertCount(count($all), array_unique($all), 'never one title in two boxes');
        $this->assertCount(17, $all, 'the free ones of 1º and of 2º, and no more');
        $this->assertEmpty(array_filter($all, fn($t) => str_starts_with($t, 'Sexto')), 'nothing of 6º');
        $this->assertNotContains('Primero 12', $all, 'out now');
        $this->assertSame(['Primero 01', 'Primero 03', 'Primero 05'], array_slice($titles($proposal['1º A']), 0, 3));
        $this->assertSame(['Primero 02', 'Primero 04', 'Primero 06'], array_slice($titles($proposal['1º B']), 0, 3));
        $this->assertSame('Segundo', substr(end($all), 0, 7), 'those of 2º after those of 1º');

        // A box for each: a shelf for each class, a box being filled, back by the end of the term.
        $boxes = classboxes::prepare($central, ['1º A', '1º B'], 25, (int) get_admin()->id, $now);
        $this->assertCount(2, $boxes);
        $lot = $DB->get_record(self::T . 'lot', ['id' => $boxes['1º A']]);
        $shelf = $DB->get_record(self::T . 'library', ['id' => $lot->tolibraryid]);
        $this->assertSame('classroom', $shelf->kind);
        $this->assertSame(['1º A'], shelf::groups($shelf));
        $this->assertSame('open', $lot->status);
        $this->assertSame((int) $central->id, (int) $shelf->parentid);
        $ends = challenges::ends($year);
        $this->assertEquals($ends[challenges::term($year, $now) - 1], $lot->timedue);
        $this->assertSame(9, $DB->count_records(self::T . 'lotitem', ['lotid' => $boxes['1º A']]));
        $this->assertSame(
            $boxes,
            classboxes::prepare($central, ['1º A', '1º B'], 25, (int) get_admin()->id, $now),
            'a box being filled stays as it is'
        );
        $this->assertSame(['open', 'open', ''], array_column(classboxes::classes($central, $now), 'box'));

        // Changed for another that is free: the one of 2º that nobody has.
        $walk = classboxes::walk($central);
        $this->assertCount(17, $walk);
        $one = $DB->get_field(self::T . 'lotitem', 'itemid', ['lotid' => $boxes['1º A']], IGNORE_MULTIPLE);
        $this->assertNull(classboxes::swap($lot, (int) $one, $now), 'nothing free of their course or the next is left');

        // Sent: on the classroom shelves; the next box of 1º A has none of what it had.
        $sent = classboxes::send_all($central, $now);
        $this->assertSame(['boxes' => 2, 'copies' => 17], $sent);
        $this->assertSame(9, $DB->count_records(self::T . 'item', ['libraryid' => $shelf->id]));
        $this->assertSame(['out', 'out', ''], array_column(classboxes::classes($central, $now), 'box'));
        $more = $books('Primero nuevo', 1);
        $gen->create_loan(['libraryid' => $central->id, 'itemid' => $more[0]->id,
            'readerid' => $gen->create_reader(['entityid' => $central->entityid])->id, 'yearid' => $last->id,
            'groupname' => '1º B', 'timeloaned' => (int) $last->timestart, 'timereturned' => (int) $last->timestart + 1]);
        $this->assertSame(['Primero nuevo 01'], $titles(classboxes::propose($central, ['1º A'], 20, $now)['1º A']));
    }
}
