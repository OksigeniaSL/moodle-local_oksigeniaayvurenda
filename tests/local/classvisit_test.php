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

use local_oksigeniaayvurenda\external\desk_action;

/**
 * Tests for «A class comes» and for the bichitos of a class.
 *
 * @package    local_oksigeniaayvurenda
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniaayvurenda\local\classvisit
 * @covers     \local_oksigeniaayvurenda\local\creatures
 */
#[\PHPUnit\Framework\Attributes\CoversClass(classvisit::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(creatures::class)]
final class classvisit_test extends \advanced_testcase {
    /** @var string Prefix of the plugin tables. */
    private const T = 'local_oksigeniaayvurenda_';

    /** @var \stdClass The central library. */
    private \stdClass $central;

    /** @var \stdClass This school year. */
    private \stdClass $year;

    /** @var \stdClass The tutor of 1º A. */
    private \stdClass $tutor;

    /**
     * A centre with this year, a tutor of 1º A and a library.
     */
    private function centre(): void {
        global $DB;
        /** @var \local_oksigeniaayvurenda_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $this->central = $gen->create_library();
        $now = time();
        $this->year = $gen->create_year(['entityid' => $this->central->entityid]
            + \local_oksigeniaayvurenda\core\school_year::around($now, '09-01', \core_date::get_server_timezone_object()));
        $this->tutor = $this->getDataGenerator()->create_user();
        $DB->insert_record(self::T . 'tutor', ['yearid' => $this->year->id, 'groupname' => '1º A',
            'userid' => $this->tutor->id, 'timecreated' => $now, 'timemodified' => $now]);
    }

    /**
     * A child of a group this year.
     *
     * @param string $name
     * @param string $group
     * @return int The reader.
     */
    private function child(string $name, string $group): int {
        /** @var \local_oksigeniaayvurenda_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $reader = $gen->create_reader(['entityid' => $this->central->entityid, 'firstname' => $name, 'lastname' => 'Prueba']);
        $gen->create_member(['yearid' => $this->year->id, 'groupname' => $group, 'readerid' => $reader->id]);
        return (int) $reader->id;
    }

    /**
     * A copy of the central library.
     *
     * @param string $title
     * @return \stdClass
     */
    private function book(string $title): \stdClass {
        /** @var \local_oksigeniaayvurenda_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        return $gen->create_item(['libraryid' => $this->central->id, 'recordid' => $gen->create_record([
            'entityid' => $this->central->entityid, 'title' => $title])->id]);
    }

    /**
     * Who brings which class: the tutor, theirs, at a library that takes classes and while the centre lets tutors lend;
     * the staff, every class.
     */
    public function test_who_brings_which_class(): void {
        $this->resetAfterTest();
        $this->centre();
        $this->child('Ana', '1º A');
        $this->child('Bruno', '1º A');
        $this->child('Leo', '2º B');
        $other = $this->getDataGenerator()->create_user();

        $this->assertSame(['1º A'], classvisit::tutor_groups($this->central, (int) $this->tutor->id));
        $this->assertSame([], classvisit::tutor_groups($this->central, (int) $other->id));
        $this->assertTrue(classvisit::may($this->central, (int) $this->tutor->id, '1º A'));
        $this->assertFalse(classvisit::may($this->central, (int) $this->tutor->id, '2º B'));
        $this->assertSame([['1º A', 2]], array_map(
            fn($g) => [$g['name'], $g['children']],
            classvisit::groups($this->central, (int) $this->tutor->id)
        ));
        $this->assertSame([], classvisit::groups($this->central, (int) $other->id));
        $this->setAdminUser();
        $this->assertEqualsCanonicalizing(['1º A', '2º B'], array_column(
            classvisit::groups($this->central, (int) get_admin()->id),
            'name'
        ));

        // A classroom has its own shelf, and a bank of textbooks takes no classes.
        $aula = libraries::create_library((int) $this->central->entityid, ['name' => 'Aula de 1º', 'kind' => 'classroom',
            'parentid' => $this->central->id, 'groups' => ['1º A']]);
        $this->assertSame([], classvisit::tutor_groups($aula, (int) $this->tutor->id));
        $this->assertFalse(classvisit::may($aula, (int) get_admin()->id, '1º A'));

        // A centre where the tutors do not lend.
        classvisit::set_tutors_lend((int) $this->central->entityid, false);
        $this->assertSame([], classvisit::tutor_groups($this->central, (int) $this->tutor->id));
        classvisit::set_tutors_lend((int) $this->central->entityid, true);
        $this->assertSame(['1º A'], classvisit::tutor_groups($this->central, (int) $this->tutor->id));
    }

    /**
     * With their class, a tutor lends to their children and brings back what they have, and nothing of anyone else's;
     * the class shows what each child has and took today, each with a bichito of their own.
     */
    public function test_the_desk_with_a_class(): void {
        global $DB;
        $this->resetAfterTest();
        $this->centre();
        $ana = $this->child('Ana', '1º A');
        $bruno = $this->child('Bruno', '1º A');
        $leo = $this->child('Leo', '2º B');
        $faro = $this->book('El faro dormido');
        $isla = $this->book('La isla del cometa');
        $gato = $this->book('El gato con prisa');
        $now = time();

        // Leo, of another class, took a book at the desk this week.
        $staff = new desk($this->central, (int) get_admin()->id, $now - 3 * DAYSECS);
        $leos = $staff->scan($gato->barcode, $leo);
        $this->assertSame('lent', $leos['kind']);

        $desk = new desk($this->central, (int) $this->tutor->id, $now, false, ['1º A']);
        $lent = $desk->scan($faro->barcode, $ana);
        $this->assertSame('lent', $lent['kind']);
        $this->assertSame((int) $this->tutor->id, (int) $DB->get_field(self::T . 'loan', 'staffid', ['id' => $lent['loanid']]));
        $this->assertSame('unknown', $desk->scan($isla->barcode, $leo)['kind'], 'not a child of the class');
        $this->assertSame('available', $DB->get_field(self::T . 'item', 'status', ['id' => $isla->id]));

        $back = $desk->scan($gato->barcode);
        $this->assertSame('unknown', $back['kind'], 'what another class has goes back at the library');
        $this->assertSame('onloan', $DB->get_field(self::T . 'item', 'status', ['id' => $gato->id]));
        try {
            $desk->undo((int) $leos['loanid'], 'lent');
            $this->fail('a loan of another class is not undone');
        } catch (\moodle_exception $e) {
            $this->assertSame('deskclassother', $e->errorcode);
        }
        $this->assertSame([], $desk->find_readers('Leo'), 'nor found by name');

        $children = classvisit::children($this->central, '1º A', $now);
        $this->assertSame(['Ana', 'Bruno'], array_column($children, 'firstname'));
        $this->assertSame(['El faro dormido'], array_column($children[0]['today'], 'title'));
        $this->assertSame([], $children[0]['out'], 'lent today is not something to bring back yet');
        $this->assertSame([], $children[1]['today']);

        // Tomorrow, the book is something to bring back; and it comes back.
        $tomorrow = classvisit::children($this->central, '1º A', $now + DAYSECS);
        $this->assertSame(['El faro dormido'], array_column($tomorrow[0]['out'], 'title'));
        $this->assertSame('returned', (new desk($this->central, (int) $this->tutor->id, $now + DAYSECS, false, ['1º A']))
            ->scan($faro->barcode)['kind']);

        // A bichito each, different in the class, kept.
        $kept = $DB->get_records_list(self::T . 'reader', 'id', [$ana, $bruno], '', 'id, creature');
        $this->assertNotNull($kept[$ana]->creature);
        $this->assertNotEquals($kept[$ana]->creature, $kept[$bruno]->creature);
        $this->assertStringStartsWith('data:image/svg', $children[0]['photo']);
        $this->assertNotSame($children[0]['photo'], $children[1]['photo']);
    }

    /**
     * Nobody in a class shares a bichito: whoever had theirs first keeps it, whoever has none or shares gets the first one
     * free, and it stays.
     */
    public function test_creatures(): void {
        global $DB;
        $this->resetAfterTest();
        $this->centre();
        $ids = [];
        foreach (['Ana', 'Bruno', 'Carla', 'Dani', 'Eva'] as $name) {
            $ids[] = $this->child($name, '1º A');
        }
        // Two came from other classes with the same one; another, with one nobody here has.
        $DB->set_field(self::T . 'reader', 'creature', 3, ['id' => $ids[1]]);
        $DB->set_field(self::T . 'reader', 'creature', 3, ['id' => $ids[3]]);
        $DB->set_field(self::T . 'reader', 'creature', 9, ['id' => $ids[4]]);
        $given = creatures::give((int) $this->year->id, ['1º A']);
        $this->assertCount(5, $given);
        $this->assertCount(5, array_unique($given));
        $this->assertSame(3, $given[$ids[1]], 'who had it first keeps it');
        $this->assertSame(9, $given[$ids[4]]);
        $this->assertSame(1, $given[$ids[0]], 'the first one free');
        $this->assertSame($given, creatures::give((int) $this->year->id, ['1º A']), 'and it stays');

        // More children than drawings: each drawing as few times as it can be.
        $count = profile::creature_count();
        for ($i = 0; $i < $count; $i++) {
            $this->child('Niño ' . $i, '2º B');
        }
        $this->child('Uno más', '2º B');
        $many = array_count_values(creatures::give((int) $this->year->id, ['2º B']));
        $this->assertCount($count, $many);
        $this->assertSame(2, max($many));
    }

    /**
     * The desk's service, for a tutor: their class and what the desk does with it; nothing else of the desk, nor another
     * class; and nothing at all for whoever is not a tutor.
     */
    public function test_the_service_for_a_tutor(): void {
        $this->resetAfterTest();
        $this->centre();
        $this->child('Ana', '1º A');
        $this->child('Leo', '2º B');
        $this->setUser($this->tutor);
        $answer = json_decode(desk_action::execute(library: $this->central->slug, action: 'class', group: '1º A')['json'], true);
        $this->assertSame('class', $answer['kind']);
        $this->assertSame(['Ana'], array_column($answer['children'], 'firstname'));
        try {
            desk_action::execute(library: $this->central->slug, action: 'class', group: '2º B');
            $this->fail('another class');
        } catch (\moodle_exception $e) {
            $this->assertSame('deskclassother', $e->errorcode);
        }
        foreach (['today', 'sanction', 'room'] as $action) {
            try {
                desk_action::execute(library: $this->central->slug, action: $action, readerid: 1, itemid: 1);
                $this->fail($action . ' is for the staff');
            } catch (\required_capability_exception $e) {
                $this->assertSame('nopermissions', $e->errorcode);
            }
        }
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        desk_action::execute(library: $this->central->slug, action: 'class', group: '1º A');
    }

    /**
     * Who of a class has not taken a book home yet this term, for their tutor: a book of this term at any library counts,
     * one of a textbook bank does not, and a book kept from before the term does not either, though the tutor sees it.
     */
    public function test_who_has_not_taken_a_book_yet(): void {
        $this->resetAfterTest();
        $this->centre();
        /** @var \local_oksigeniaayvurenda_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $now = time();
        [$start] = challenges::bounds($this->year, challenges::term($this->year, $now));
        $ana = $this->child('Ana', '1º A');
        $bruno = $this->child('Bruno', '1º A');
        $carla = $this->child('Carla', '1º A');
        $this->child('Leo', '2º B');
        $lend = fn(int $reader, \stdClass $item, int $when, ?int $back = null) => $gen->create_loan([
            'libraryid' => $item->libraryid, 'readerid' => $reader, 'yearid' => $this->year->id, 'itemid' => $item->id,
            'timeloaned' => $when, 'timedue' => $when + 14 * DAYSECS, 'timereturned' => $back]);
        $lend($ana, $this->book('La nube de tinta'), $now - HOURSECS);
        $lend($bruno, $this->book('El faro dormido'), $start - 3 * DAYSECS);
        $bank = $gen->create_library(['entityid' => $this->central->entityid, 'kind' => bank::KIND]);
        $lend($carla, $gen->create_item(['libraryid' => $bank->id, 'recordid' => $gen->create_record([
            'entityid' => $this->central->entityid, 'title' => 'Lengua 1'])->id]), $now - HOURSECS);

        $missing = classvisit::not_yet($this->central, '1º A', $now);
        $this->assertSame(['Bruno', 'Carla'], array_column($missing, 'firstname'));
        $this->assertStringContainsString('El faro dormido', $missing[0]['still']);
        $this->assertSame('', $missing[1]['still']);
        $this->assertSame([], classvisit::not_yet($this->central, '3º C', $now));
    }
}
