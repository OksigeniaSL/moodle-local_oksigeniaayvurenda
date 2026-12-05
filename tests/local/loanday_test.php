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
 * Tests for the afternoon of a loan: the family of a young reader hears what went home, with one idea to talk about it.
 *
 * @package    local_oksigeniaayvurenda
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniaayvurenda\local\loanday
 */
#[\PHPUnit\Framework\Attributes\CoversClass(loanday::class)]
final class loanday_test extends \advanced_testcase {
    /** @var string Prefix of the plugin tables. */
    private const T = 'local_oksigeniaayvurenda_';

    /**
     * Only the readers of the flower in the first two courses, only what they took and still have, once, that afternoon;
     * each adult of the family hears it through their account or by e-mail, with the book, one idea and nothing that says
     * what was not read. Off until the centre turns it on; the day of the very first book, the postcard tells it instead.
     */
    public function test_afternoon(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        if (!class_exists('\\local_oksigeniafamily\\api')) {
            require_once($CFG->dirroot . '/local/oksigeniaayvurenda/tests/fixtures/family_api.php');
        }
        if (method_exists('\\local_oksigeniafamily\\api', 'reset')) {
            \local_oksigeniafamily\api::reset();
        }
        $dg = $this->getDataGenerator();
        $gen = $dg->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $entityid = (int) $library->entityid;
        $year = $gen->create_year(['entityid' => $entityid]);
        $now = make_timestamp(2026, 11, 10, 17, 30);
        $child = function (string $name, string $group) use ($dg, $gen, $entityid, $year): array {
            global $DB;
            $user = $dg->create_user(['firstname' => $name, 'lastname' => 'Inventado']);
            $reader = $gen->create_reader(['entityid' => $entityid, 'userid' => $user->id]);
            $gen->create_member(['readerid' => $reader->id, 'yearid' => $year->id, 'groupname' => $group]);
            return [$user, $DB->get_record(self::T . 'reader', ['id' => $reader->id])];
        };
        $loan = fn(\stdClass $reader, string $title, int $when, ?int $back = null) => $gen->create_loan([
            'libraryid' => $library->id, 'readerid' => $reader->id, 'yearid' => $year->id, 'itemid' => $gen->create_item([
            'libraryid' => $library->id, 'recordid' => $gen->create_record(['entityid' => $entityid, 'title' => $title])->id,
            ])->id, 'timeloaned' => $when, 'timedue' => $when + 14 * DAYSECS, 'timereturned' => $back]);
        [$leo, $leoreader] = $child('Leo', '1º A');
        [$iker, $ikerreader] = $child('Iker', '4º B');
        $this->assertTrue(loanday::young($leoreader, $now));
        $this->assertFalse(loanday::young($ikerreader, $now));
        $loan($leoreader, 'La nube de tinta', $now - 9 * DAYSECS, $now - 2 * DAYSECS);
        $loan($leoreader, 'El faro dormido', $now - 5 * HOURSECS);
        $loan($leoreader, 'Lo que volvió', $now - 4 * HOURSECS, $now - 3 * HOURSECS);
        $loan($ikerreader, 'El mapa del pirata', $now - 5 * HOURSECS);
        $due = loanday::due($now, $now - DAYSECS);
        $this->assertSame(['El faro dormido'], array_column($due[(int) $leoreader->id], 'title'));
        $family = function (\stdClass $user, array $adults): void {
            $family = \local_oksigeniafamily\api::create_family();
            foreach ($adults as $adult) {
                \local_oksigeniafamily\api::add_adult($family, $adult);
            }
            \local_oksigeniafamily\api::add_child($family, (int) $user->id);
        };
        $mother = $dg->create_user(['firstname' => 'Rosa']);
        $family($leo, [['firstname' => 'Rosa', 'email' => $mother->email, 'userid' => (int) $mother->id],
            ['firstname' => 'Iván', 'email' => 'ivan.familia@example.org']]);
        $family($iker, [['firstname' => 'Marta', 'email' => 'marta.familia@example.org']]);

        // Off until the centre turns it on.
        $this->assertFalse(loanday::on($entityid));
        $this->assertSame(0, loanday::run($now));
        loanday::save($entityid, true);
        $messages = $this->redirectMessages();
        $emails = $this->redirectEmails();
        $this->assertSame(2, loanday::run($now, [$entityid]));
        $tomother = array_values(array_filter($messages->get_messages(), fn($m) => (int) $m->useridto === (int) $mother->id));
        $this->assertCount(1, $tomother);
        $this->assertSame('loanday', $tomother[0]->eventtype);
        $this->assertStringContainsString('El faro dormido', $tomother[0]->subject);
        $this->assertStringContainsString('Leo', $tomother[0]->subject);
        $this->assertStringNotContainsString('Lo que volvió', $tomother[0]->fullmessage);
        $idea = get_string('loandayidea' . loanday::idea((int) $leoreader->id, $now), 'local_oksigeniaayvurenda', (object) [
            'child' => 'Leo']);
        $this->assertStringContainsString($idea, $tomother[0]->fullmessage);
        $this->assertCount(1, array_filter($emails->get_messages(), fn($m) => $m->to === 'ivan.familia@example.org'));
        $this->assertCount(0, array_filter($emails->get_messages(), fn($m) => $m->to === 'marta.familia@example.org'));
        // Once: the same afternoon again tells nothing twice.
        $this->assertSame(0, loanday::run($now + HOURSECS, [$entityid]));

        // The day of the very first book, where the centre sends the postcard, the postcard tells it.
        [$ana, $anareader] = $child('Ana', '2º A');
        $family($ana, [['firstname' => 'Lucía', 'email' => 'lucia.familia@example.org']]);
        $next = $now + DAYSECS;
        $loan($anareader, 'Una abuela en la barca', $next - 2 * HOURSECS);
        firstbook::save($entityid, true);
        $this->assertSame(0, loanday::run($next, [$entityid]));
        // Any other day, the afternoon tells it.
        $loan($anareader, 'El gato que contaba', $next + DAYSECS - 2 * HOURSECS);
        $this->assertSame(1, loanday::run($next + DAYSECS, [$entityid]));
        $messages->close();
        $emails->close();
        if (method_exists('\\local_oksigeniafamily\\api', 'reset')) {
            \local_oksigeniafamily\api::reset();
        }
    }

    /**
     * The idea changes from one day to the next and between brothers of the same day, and is always one of them.
     */
    public function test_idea(): void {
        $day = make_timestamp(2026, 11, 10, 17);
        $this->assertNotSame(loanday::idea(7, $day), loanday::idea(7, $day + DAYSECS));
        $this->assertNotSame(loanday::idea(7, $day), loanday::idea(8, $day));
        foreach (range(0, 20) as $n) {
            $this->assertContains(loanday::idea($n, $day + $n * DAYSECS), range(1, loanday::IDEAS));
        }
    }

    /**
     * «Listen» goes with a book the library has read aloud for families or for everyone, not one only for a class nor one
     * waiting for approval; the sealed address opens only that reading.
     */
    public function test_voice(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $entityid = (int) $library->entityid;
        $record = $gen->create_record(['entityid' => $entityid, 'title' => 'El faro dormido']);
        $voice = function (string $audience, string $status, string $group = '') use ($DB, $entityid, $record): int {
            $id = (int) $DB->insert_record(self::T . 'digital', ['entityid' => $entityid, 'recordid' => $record->id,
                'kind' => 'voice', 'format' => 'audio', 'title' => 'Entero', 'status' => $status, 'audience' => $audience,
                'classgroup' => $group, 'licence' => 'rights', 'timecreated' => time(), 'timemodified' => time()]);
            get_file_storage()->create_file_from_string(['contextid' => \context_system::instance()->id,
                'component' => 'local_oksigeniaayvurenda', 'filearea' => 'digital', 'itemid' => $id, 'filepath' => '/',
                'filename' => 'voz.webm'], 'voz');
            return $id;
        };
        $voice('students', 'published');
        $voice('families', 'pending');
        $voice('families', 'published', '1º A');
        $this->assertNull(loanday::voice((int) $record->id, $entityid));
        $good = $voice('students,families', 'published');
        $this->assertSame($good, (int) loanday::voice((int) $record->id, $entityid)->id);
        $url = new \moodle_url(loanday::url($good));
        $this->assertNotNull(loanday::heard($good, (string) $url->get_param('s')));
        $this->assertNull(loanday::heard($good, 'abc'));
        $this->assertNull(loanday::heard($good, mail::seal('hear', $good, 'h')));
    }
}
