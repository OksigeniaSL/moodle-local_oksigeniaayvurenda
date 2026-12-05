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
 * Tests for reservations, at the desk and online.
 *
 * @package    local_oksigeniaayvurenda
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniaayvurenda\local\holds
 * @covers     \local_oksigeniaayvurenda\local\desk
 */
#[\PHPUnit\Framework\Attributes\CoversClass(holds::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(desk::class)]
final class holds_test extends \advanced_testcase {
    /** @var string Prefix of the plugin tables. */
    private const T = 'local_oksigeniaayvurenda_';

    /**
     * A library with one book in two copies, both out (to Ana and Leo), and Hugo and Marta, who want it.
     *
     * @return \stdClass
     */
    private function make_world(): \stdClass {
        global $DB;
        /** @var \local_oksigeniaayvurenda_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $w = new \stdClass();
        $w->library = $gen->create_library(['slug' => 'central']);
        $now = time();
        $DB->insert_record(self::T . 'rule', ['libraryid' => $w->library->id, 'readertype' => '*', 'itemtype' => 'normal',
            'loandays' => 14, 'maxloans' => 3, 'renewals' => 1, 'renewdays' => 7, 'timecreated' => $now,
            'timemodified' => $now]);
        $year = \local_oksigeniaayvurenda\core\school_year::around($now, '09-01', \core_date::get_server_timezone_object());
        $w->year = $gen->create_year(['entityid' => $w->library->entityid] + $year);
        $w->user = $this->getDataGenerator()->create_user();
        foreach (['ana' => 'Ana', 'leo' => 'Leo', 'hugo' => 'Hugo', 'marta' => 'Marta'] as $key => $name) {
            $w->$key = $gen->create_reader(['entityid' => $w->library->entityid, 'firstname' => $name,
                'lastname' => 'Prueba', 'userid' => $key === 'hugo' ? $w->user->id : null]);
            $gen->create_member(['readerid' => $w->$key->id, 'yearid' => $w->year->id, 'groupname' => '5º A',
                'stage' => $key === 'marta' ? 'Infantil' : 'Primaria']);
        }
        $w->record = $gen->create_record(['entityid' => $w->library->entityid, 'title' => 'El faro dormido']);
        $w->staff = $this->getDataGenerator()->create_user();
        $desk = new desk($w->library, (int) $w->staff->id);
        foreach (['one' => 'ana', 'two' => 'leo'] as $copy => $reader) {
            $w->$copy = $gen->create_item(['libraryid' => $w->library->id, 'recordid' => $w->record->id]);
            $desk->scan($w->$copy->barcode, (int) $w->{$reader}->id);
        }
        return $w;
    }

    /**
     * A reservation in a classroom's library of the centre is the reader's in the main one too: it says where, it is
     * not made twice, and it opens where it waits (int-aty-pixel 1).
     */
    public function test_one_reservation_per_centre(): void {
        $this->resetAfterTest();
        $w = $this->make_world();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $classroom = $gen->create_library(['entityid' => $w->library->entityid, 'slug' => 'aula-5a', 'kind' => 'classroom']);
        $copy = $gen->create_item(['libraryid' => $classroom->id, 'recordid' => $w->record->id, 'status' => 'onloan']);
        $now = time();
        $there = holds::add($classroom, (int) $w->record->id, (int) $w->hugo->id, null, $now);
        $this->assertTrue($there['ok']);
        $this->assertSame((int) $there['hold']->id, (int) holds::open_anywhere((int) $w->record->id, (int) $w->hugo->id)->id);
        $this->assertNull(holds::open((int) $w->library->id, (int) $w->record->id, (int) $w->hugo->id));
        $again = holds::add($w->library, (int) $w->record->id, (int) $w->hugo->id, null, $now);
        $this->assertSame([false, 'has'], [$again['ok'], $again['reason']]);
        $mine = holds::of_reader((int) $w->hugo->id, $now);
        $this->assertSame('aula-5a', $mine[0]['slug']);
        $this->assertSame((int) $classroom->id, $mine[0]['libraryid']);
        $this->assertSame((int) $there['hold']->id, (int) holds::of_centre(
            (int) $there['hold']->id,
            (int) $w->library->entityid
        )->id);
        $this->assertNull(holds::of_centre((int) $there['hold']->id, (int) $gen->create_library()->entityid));
        unset($copy);
    }

    /**
     * «Not yet»: Hugo puts his reservation off; the copy that comes back goes to Marta, who waited behind him; one set
     * aside put off goes to the next or to the shelf; back in the queue, Hugo has his place again (MER-03).
     */
    public function test_not_yet(): void {
        global $DB;
        $this->resetAfterTest();
        $w = $this->make_world();
        $lib = $w->library;
        $now = time();
        $hugo = holds::add($lib, (int) $w->record->id, (int) $w->hugo->id, null, $now - 60)['hold'];
        $marta = holds::add($lib, (int) $w->record->id, (int) $w->marta->id, null, $now - 30)['hold'];
        $this->assertSame(1, holds::ahead($marta));
        holds::suspend((int) $hugo->id, $now + WEEKSECS, $now);
        $this->assertSame(0, holds::ahead($marta), 'nobody waits behind one put off');
        $desk = new desk($lib, (int) $w->staff->id);
        $desk->scan($w->one->barcode);
        $this->assertSame('ready', $DB->get_field(self::T . 'hold', 'status', ['id' => $marta->id]));
        $this->assertSame('waiting', $DB->get_field(self::T . 'hold', 'status', ['id' => $hugo->id]));
        // Marta puts hers off too, set aside as it was: the copy goes back to the shelf, nobody else waits.
        holds::suspend((int) $marta->id, $now + WEEKSECS, $now);
        $this->assertSame('available', $DB->get_field(self::T . 'item', 'status', ['id' => $w->one->id]));
        $this->assertSame('waiting', $DB->get_field(self::T . 'hold', 'status', ['id' => $marta->id]));
        // Hugo is back, first again: the copy free on the shelf is set aside for him at once.
        holds::resume((int) $hugo->id, $now);
        $this->assertSame('ready', $DB->get_field(self::T . 'hold', 'status', ['id' => $hugo->id]));
        $this->assertEquals($w->one->id, $DB->get_field(self::T . 'hold', 'itemid', ['id' => $hugo->id]));
        $this->assertSame('held', $DB->get_field(self::T . 'item', 'status', ['id' => $w->one->id]));
        // Marta's «Not yet» ends: the night puts her back in the queue, and the next copy that comes back is hers.
        $DB->set_field(self::T . 'hold', 'timesuspended', $now - 1, ['id' => $marta->id]);
        $this->assertSame(1, holds::wake_due($now));
        $this->assertNull($DB->get_field(self::T . 'hold', 'timesuspended', ['id' => $marta->id]));
        $desk->scan($w->two->barcode);
        $this->assertSame('ready', $DB->get_field(self::T . 'hold', 'status', ['id' => $marta->id]));
    }

    /**
     * The whole way: the queue, the copy set aside at the desk, the red card for anyone else, the loan to the reader
     * who waited, undoing each step, and the copy that waits past its date.
     */
    public function test_desk(): void {
        global $DB;
        $this->resetAfterTest();
        $w = $this->make_world();
        $lib = $w->library;
        $first = holds::add($lib, (int) $w->record->id, (int) $w->hugo->id, (int) $w->staff->id);
        $this->assertTrue($first['ok']);
        $this->assertSame('has', holds::add($lib, (int) $w->record->id, (int) $w->hugo->id, null)['reason']);
        $this->assertSame('has', holds::add($lib, (int) $w->record->id, (int) $w->ana->id, null)['reason']);
        $second = holds::add($lib, (int) $w->record->id, (int) $w->marta->id, null);
        $this->assertSame(1, holds::ahead($second['hold']));

        $desk = new desk($lib, (int) $w->staff->id);
        $analoan = $DB->get_field(self::T . 'loan', 'id', ['itemid' => $w->one->id, 'timereturned' => null]);
        $this->assertSame('stop', $desk->renew((int) $analoan)['kind'], 'others wait: no renewal');

        // Ana brings it back: set it aside for Hugo.
        $back = $desk->scan($w->one->barcode);
        $this->assertSame('returned', $back['kind']);
        $this->assertTrue($back['held']);
        $this->assertFalse($back['canrenew']);
        $this->assertSame('look', $back['sound']);
        $this->assertStringContainsString(fullname($w->user) . ' (5º A)', $back['message']);
        $this->assertSame('held', $DB->get_field(self::T . 'item', 'status', ['id' => $w->one->id]));
        $hold = $DB->get_record(self::T . 'hold', ['id' => $first['hold']->id]);
        $this->assertSame('ready', $hold->status);
        $this->assertEquals($w->one->id, $hold->itemid);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks('\local_oksigeniaayvurenda\task\notify_hold'));
        $this->assertSame('held', catalogue::record((int) $w->record->id, $lib)['copies'][0]['state'] === 'held'
            ? 'held' : catalogue::record((int) $w->record->id, $lib)['copies'][1]['state']);

        // Undoing the return: Hugo waits again; returning it again sets it aside again.
        $desk->undo((int) $back['loanid'], 'returned');
        $this->assertSame('waiting', $DB->get_field(self::T . 'hold', 'status', ['id' => $hold->id]));
        $this->assertSame('onloan', $DB->get_field(self::T . 'item', 'status', ['id' => $w->one->id]));
        $desk->scan($w->one->barcode);

        // Nobody open: it says whose it is. Leo: the red card, which the librarian may override.
        $this->assertSame('needreader', $desk->scan($w->one->barcode)['kind']);
        $stop = $desk->scan($w->one->barcode, (int) $w->leo->id);
        $this->assertSame('stop', $stop['kind']);
        $this->assertSame('held', $stop['reason']);
        $this->assertTrue($stop['forceable']);

        // Hugo takes it: his reservation is fulfilled; undoing the loan sets it aside again.
        $lent = $desk->scan($w->one->barcode, (int) $w->hugo->id);
        $this->assertSame('lent', $lent['kind']);
        $this->assertSame('done', $DB->get_field(self::T . 'hold', 'status', ['id' => $hold->id]));
        $desk->undo((int) $lent['loanid'], 'lent');
        $this->assertSame('ready', $DB->get_field(self::T . 'hold', 'status', ['id' => $hold->id]));
        $this->assertSame('held', $DB->get_field(self::T . 'item', 'status', ['id' => $w->one->id]));
        $this->assertSame([['id' => (int) $hold->id, 'recordid' => (int) $w->record->id, 'title' => 'El faro dormido',
            'ready' => true]], array_map(
                fn($h) => array_intersect_key($h, array_flip(['id', 'recordid', 'title', 'ready'])),
                $desk->reader_panel((int) $w->hugo->id)['holds']
            ));

        // Lent to Leo anyway: Hugo goes back to the queue, first.
        $forced = $desk->scan($w->one->barcode, (int) $w->leo->id, true);
        $this->assertSame('lent', $forced['kind']);
        $this->assertSame('waiting', $DB->get_field(self::T . 'hold', 'status', ['id' => $hold->id]));
        $this->assertSame(0, holds::ahead($DB->get_record(self::T . 'hold', ['id' => $hold->id])));

        // Leo's first copy comes back: Hugo's. He does not come: past its date, to Marta.
        $desk->scan($w->two->barcode);
        $this->assertSame('ready', $DB->get_field(self::T . 'hold', 'status', ['id' => $hold->id]));
        $this->assertSame(1, holds::expire(time() + 30 * DAYSECS));
        $this->assertSame('expired', $DB->get_field(self::T . 'hold', 'status', ['id' => $hold->id]));
        $this->assertSame('ready', $DB->get_field(self::T . 'hold', 'status', ['id' => $second['hold']->id]));
        $this->assertSame('held', $DB->get_field(self::T . 'item', 'status', ['id' => $w->two->id]));

        // Marta changes her mind: the copy goes back to the shelf, and the book can no longer be reserved.
        holds::cancel((int) $second['hold']->id);
        $this->assertSame('available', $DB->get_field(self::T . 'item', 'status', ['id' => $w->two->id]));
        $this->assertSame('free', holds::add($lib, (int) $w->record->id, (int) $w->marta->id, null)['reason']);
        $this->assertSame([], holds::lists($lib, time())['ready']);
    }

    /**
     * Online by stage; the reader with an account hears once that it is set aside; a limit of reservations.
     */
    public function test_online_and_message(): void {
        global $DB;
        $this->resetAfterTest();
        $w = $this->make_world();
        $lib = $w->library;
        $this->assertFalse(holds::online($lib, (int) $w->hugo->id, time()));
        holds::save_settings((int) $lib->entityid, ['online' => true, 'stages' => ['Primaria'], 'max' => 1]);
        $this->assertTrue(holds::online($lib, (int) $w->hugo->id, time()));
        $this->assertFalse(holds::online($lib, (int) $w->marta->id, time()));
        $this->assertSame(['Infantil', 'Primaria'], holds::stages((int) $lib->entityid, time()));

        $hold = holds::add($lib, (int) $w->record->id, (int) $w->hugo->id, (int) $w->user->id)['hold'];
        $other = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda')->create_item([
            'libraryid' => $lib->id, 'status' => 'onloan']);
        $this->assertSame('max', holds::add($lib, (int) $other->recordid, (int) $w->hugo->id, null)['reason']);

        (new desk($lib, (int) $w->staff->id))->scan($w->one->barcode);
        $sink = $this->redirectMessages();
        $this->assertTrue(holds::notify((int) $hold->id));
        $this->assertFalse(holds::notify((int) $hold->id));
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('holdready', $messages[0]->eventtype);
        // The message opens the book's page, in Moodle and in its app.
        $this->assertStringContainsString('/local/oksigeniaayvurenda/record.php?library=', $messages[0]->contexturl);
        $this->assertEquals($w->user->id, $messages[0]->useridto);
        $this->assertNotEmpty($DB->get_field(self::T . 'hold', 'timenotified', ['id' => $hold->id]));
    }

    /**
     * A young reader's reservation set aside reaches their family too, where the centre tells families of late books:
     * the adult with an account by a message, the one without by mail with the way to ask for no more; and nothing to
     * a family when the centre does not tell families.
     */
    public function test_family_hears_ready(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        if (!class_exists('\\local_oksigeniafamily\\api')) {
            require_once($CFG->dirroot . '/local/oksigeniaayvurenda/tests/fixtures/family_api.php');
        }
        if (method_exists('\\local_oksigeniafamily\\api', 'reset')) {
            \local_oksigeniafamily\api::reset();
        }
        $w = $this->make_world();
        $lib = $w->library;
        $child = $this->getDataGenerator()->create_user(['firstname' => 'Marta']);
        $DB->set_field(self::T . 'reader', 'userid', $child->id, ['id' => $w->marta->id]);
        $marta = $DB->get_record(self::T . 'reader', ['id' => $w->marta->id]);
        $this->assertSame('flower', cards::look_of($marta));
        $mother = $this->getDataGenerator()->create_user(['firstname' => 'Rosa']);
        $family = \local_oksigeniafamily\api::create_family();
        \local_oksigeniafamily\api::add_adult($family, ['firstname' => 'Rosa', 'email' => $mother->email,
            'userid' => (int) $mother->id]);
        \local_oksigeniafamily\api::add_adult($family, ['firstname' => 'Iván', 'email' => 'ivan.familia@example.org']);
        \local_oksigeniafamily\api::add_child($family, (int) $child->id);
        $hold = holds::add($lib, (int) $w->record->id, (int) $marta->id, (int) $child->id)['hold'];
        (new desk($lib, (int) $w->staff->id))->scan($w->one->barcode);
        $messages = $this->redirectMessages();
        $emails = $this->redirectEmails();
        $this->assertTrue(holds::notify((int) $hold->id));
        $to = fn(int $userid) => array_values(array_filter($messages->get_messages(), fn($m) => (int) $m->useridto === $userid));
        $this->assertCount(1, $to((int) $child->id));
        $tomother = $to((int) $mother->id);
        $this->assertCount(1, $tomother);
        $this->assertStringContainsString('Marta', $tomother[0]->subject);
        $this->assertEmpty($tomother[0]->contexturl);
        $toivan = array_values(array_filter($emails->get_messages(), fn($m) => $m->to === 'ivan.familia@example.org'));
        $this->assertCount(1, $toivan);
        $this->assertStringContainsString('stop.php?e=', quoted_printable_decode($toivan[0]->body));
        $messages->close();
        $emails->close();

        // A centre that does not tell families of late books does not tell them of reservations either.
        sanctions::save_settings((int) $lib->entityid, ['noticefamilies' => false] + sanctions::settings((int) $lib->entityid));
        $DB->set_field(self::T . 'hold', 'timenotified', null, ['id' => $hold->id]);
        $messages = $this->redirectMessages();
        $this->assertTrue(holds::notify((int) $hold->id));
        $this->assertCount(0, array_filter($messages->get_messages(), fn($m) => (int) $m->useridto === (int) $mother->id));
        $messages->close();
        if (method_exists('\\local_oksigeniafamily\\api', 'reset')) {
            \local_oksigeniafamily\api::reset();
        }
    }

    /**
     * What was set aside and not collected: whoever was told it was ready hears it is not kept any more; whoever was
     * never told (a centre getting ready) hears nothing.
     */
    public function test_expired_told(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Hugo']);
        $reader = $gen->create_reader(['entityid' => $library->entityid, 'userid' => $user->id]);
        $record = $gen->create_record(['entityid' => $library->entityid, 'title' => 'El faro dormido']);
        $now = time();
        $hold = fn(?int $told) => $DB->insert_record(self::T . 'hold', ['libraryid' => $library->id, 'recordid' => $record->id,
            'readerid' => $reader->id, 'status' => 'ready', 'timecreated' => $now - 9 * DAYSECS, 'timemodified' => $now,
            'timeready' => $now - 8 * DAYSECS, 'timeexpires' => $now - DAYSECS, 'timenotified' => $told]);
        $hold($now - 8 * DAYSECS);
        $hold(null);
        $sink = $this->redirectMessages();
        $this->assertSame(2, holds::expire($now));
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('El faro dormido', $messages[0]->subject);
    }

    /**
     * A copy set aside at the desk is apart; one set aside off the desk (back from «Not yet», free on its shelf) waits to
     * be fetched, says where it is and leaves the list when someone sets it aside by hand or has it at the desk; one
     * apart that goes to the next stays apart.
     */
    public function test_set_aside(): void {
        global $DB;
        $this->resetAfterTest();
        $w = $this->make_world();
        $lib = $w->library;
        $now = time();
        $DB->set_field(self::T . 'item', 'callnumber1', 'N', ['id' => $w->one->id]);
        $DB->set_field(self::T . 'item', 'callnumber2', 'FAR', ['id' => $w->one->id]);
        $hugo = holds::add($lib, (int) $w->record->id, (int) $w->hugo->id, null, $now - 60)['hold'];
        $marta = holds::add($lib, (int) $w->record->id, (int) $w->marta->id, null, $now - 30)['hold'];
        $desk = new desk($lib, (int) $w->staff->id, $now);

        // Ana brings it back at the desk: in hand, apart for Hugo.
        $desk->scan($w->one->barcode);
        $this->assertNotNull($DB->get_field(self::T . 'hold', 'timesetaside', ['id' => $hugo->id]));
        $this->assertSame(['count' => 0, 'since' => 0], holds::to_set_aside($lib));

        // Hugo puts it off: the copy, apart already, goes to Marta, still apart.
        holds::suspend((int) $hugo->id, $now + WEEKSECS, $now);
        $this->assertSame('ready', $DB->get_field(self::T . 'hold', 'status', ['id' => $marta->id]));
        $this->assertNotNull($DB->get_field(self::T . 'hold', 'timesetaside', ['id' => $marta->id]));
        $this->assertSame(0, holds::to_set_aside($lib)['count']);

        // Marta does not want it: back to its shelf. Hugo comes back to the queue: set aside for him on the screen only.
        holds::cancel((int) $marta->id, $now);
        $this->assertSame('available', $DB->get_field(self::T . 'item', 'status', ['id' => $w->one->id]));
        holds::resume((int) $hugo->id, $now);
        $this->assertSame('ready', $DB->get_field(self::T . 'hold', 'status', ['id' => $hugo->id]));
        $this->assertSame(1, holds::to_set_aside($lib)['count']);
        $ready = holds::lists($lib, $now)['ready'];
        $this->assertTrue($ready[0]['fetch']);
        $this->assertSame('N FAR', $ready[0]['shelf']);

        // Someone fetches it: «Already set aside», once.
        $this->assertTrue(holds::set_aside((int) $hugo->id, (int) $lib->id, $now));
        $this->assertFalse(holds::set_aside((int) $hugo->id, (int) $lib->id, $now));
        $this->assertSame(0, holds::to_set_aside($lib)['count']);
        $this->assertFalse(holds::lists($lib, $now)['ready'][0]['fetch']);
        $this->assertFalse(holds::set_aside((int) $hugo->id, (int) $lib->id + 1, $now), 'only in its own library');

        // Or it passes through the desk: told whom it is for, it is apart.
        $DB->set_field(self::T . 'hold', 'timesetaside', null, ['id' => $hugo->id]);
        $this->assertSame('needreader', $desk->scan($w->one->barcode)['kind']);
        $this->assertEquals($now, $DB->get_field(self::T . 'hold', 'timesetaside', ['id' => $hugo->id]));
    }
}
