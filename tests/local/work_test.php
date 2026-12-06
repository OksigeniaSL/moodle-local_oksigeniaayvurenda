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
 * Tests for the library's card in «Your work».
 *
 * @package    local_oksigeniaayvurenda
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniaayvurenda\local\work
 */
#[\PHPUnit\Framework\Attributes\CoversClass(work::class)]
final class work_test extends \advanced_testcase {
    /**
     * The classes of contract 4 go as they are to a block that knows them; to an older one, «urgent» stays and the
     * other two are «today».
     */
    public function test_level(): void {
        $this->assertSame(['urgent', 'attend', 'review'], array_map(fn($c) => work::level($c, 4), work::CLASSES));
        $this->assertSame(['urgent', 'today', 'today'], array_map(fn($c) => work::level($c, 3), work::CLASSES));
        $this->assertContains(work::level('review'), ['review', 'today'], 'the installed block, whatever its version');
    }

    /**
     * Whoever lends gets the desk as the door, the numbers and what to solve, the urgent first, each leading to where it
     * is solved; a reader gets nothing; the function the block calls gives the same.
     */
    public function test_cards(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/oksigeniaayvurenda/lib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $now = time();
        $record = $gen->create_record(['entityid' => $library->entityid, 'title' => 'El faro dormido']);
        $student = $this->getDataGenerator()->create_user();
        $reader = $gen->create_reader(['entityid' => $library->entityid, 'userid' => $student->id]);
        $start = zones::today($library, $now);
        foreach ([$start - 40 * DAYSECS, $start - 3 * DAYSECS, $start + HOURSECS, $start + 5 * DAYSECS] as $due) {
            $item = $gen->create_item(['libraryid' => $library->id, 'recordid' => $record->id]);
            $gen->create_loan(['libraryid' => $library->id, 'itemid' => $item->id, 'readerid' => $reader->id,
                'timedue' => $due]);
        }
        force_current_language('en');

        $cards = work::cards((int) get_admin()->id, $now);
        $this->assertCount(1, $cards);
        $card = $cards[0];
        $this->assertSame('Library', $card['title']);
        $this->assertStringContainsString('/local/oksigeniaayvurenda/desk.php', $card['url']);
        $this->assertSame('4 out on loan, 2 late', $card['status']);
        $this->assertSame(
            [work::level('urgent'), work::level('attend'), work::level('review')],
            array_column($card['alerts'], 'level'),
            'more than a month late cannot wait, late waits for a step, due today is to review'
        );
        $this->assertSame(
            ['One book more than a month late', 'One book late', 'One book due today'],
            array_column($card['alerts'], 'text')
        );
        $this->assertStringContainsString('span=old', $card['alerts'][0]['url']);
        $this->assertStringContainsString('span=today', $card['alerts'][2]['url']);
        $this->assertSame(
            [$start - 40 * DAYSECS, $start - 3 * DAYSECS, $start + DAYSECS - 1],
            array_column($card['alerts'], 'due'),
            'each deadline: the oldest missed, or the end of today'
        );
        $this->assertSame([1, 1, 1], array_column($card['alerts'], 'count'), 'each line, how many things wait in it');
        $this->assertSame(['Catalogue', 'Late', 'Reservations'], array_column($card['actions'], 'label'));
        $this->assertSame(2, $card['actions'][1]['count'], 'behind «Late», the two late');
        $this->assertSame(work::level('urgent'), $card['actions'][1]['level'], 'one of them more than a month late');
        $this->assertArrayNotHasKey('count', $card['actions'][0]);
        $this->assertArrayNotHasKey('count', $card['actions'][2], 'nothing to set aside');

        // A copy set aside on the screen only, still on its shelf: a line and a count on «Reservations».
        $book = $gen->create_record(['entityid' => $library->entityid, 'title' => 'La isla del cometa']);
        $copy = $gen->create_item(['libraryid' => $library->id, 'recordid' => $book->id]);
        $hold = $DB->insert_record('local_oksigeniaayvurenda_hold', ['libraryid' => $library->id, 'recordid' => $book->id,
            'readerid' => $reader->id, 'status' => 'waiting', 'timecreated' => $now - 60, 'timemodified' => $now - 60]);
        holds::place($DB->get_record('local_oksigeniaayvurenda_item', ['id' => $copy->id]), $now);
        $card = work::cards((int) get_admin()->id, $now)[0];
        $fetch = array_values(array_filter($card['alerts'], fn($a) => str_contains($a['url'], 'holds.php')));
        $this->assertSame('A reserved book to set aside', $fetch[0]['text']);
        $this->assertSame(1, $fetch[0]['count']);
        $this->assertSame(work::level('attend'), $fetch[0]['level'], 'its reader was told to come for it');
        $this->assertSame(1, $card['actions'][2]['count']);
        holds::set_aside($hold, (int) $library->id, $now);
        $this->assertCount(3, work::cards((int) get_admin()->id, $now)[0]['alerts'], 'set aside, it is gone');

        // Covers found by title wait for whoever catalogues, with their own line.
        $DB->set_field('local_oksigeniaayvurenda_record', 'extra', json_encode(['covercandidates' => [['url' => 'x']]]), [
            'id' => $book->id,
        ]);
        $card = work::cards((int) get_admin()->id, $now)[0];
        $covers = array_values(array_filter($card['alerts'], fn($a) => str_contains($a['url'], 'covers.php')));
        $this->assertSame(['A cover to choose', 1], [$covers[0]['text'], $covers[0]['count']]);
        $this->assertSame(work::level('review'), $covers[0]['level'], 'when there is a moment');

        // A reader runs nothing: no card, and nothing «all is well».
        $this->assertSame([], work::cards((int) $student->id, $now));
        $this->assertSame([], local_oksigeniaayvurenda_oksigenia_work((int) $student->id));
        $this->assertSame([], work::cards(0, $now));

        // Nothing out: no alerts, and the line says so.
        $other = $gen->create_library();
        $this->assertCount(2, work::cards((int) get_admin()->id, $now), 'a card for each centre');
        $empty = array_values(array_filter(
            work::cards((int) get_admin()->id, $now),
            fn($c) => $c['key'] === 'library-' . $other->entityid
        ))[0];
        $this->assertSame([], $empty['alerts']);
        $this->assertSame('Nothing out on loan now', $empty['status']);
        $this->assertStringStartsWith('Library: ', $empty['title']);
    }
}
