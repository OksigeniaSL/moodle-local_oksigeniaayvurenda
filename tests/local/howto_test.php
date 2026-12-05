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
 * Tests for the guide of tasks («How do I…?»).
 *
 * @package    local_oksigeniaayvurenda
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniaayvurenda\local\howto
 */
#[\PHPUnit\Framework\Attributes\CoversClass(howto::class)]
final class howto_test extends \advanced_testcase {
    /**
     * The site's AI answers the staff only, from the tasks the question finds, in the library's context; what it
     * thought aloud stays out, and the tasks it named are kept (ia-bibliotecarios 1 to 5).
     */
    public function test_ask(): void {
        // Moodle 4.5 asks its providers whether an action is available with a static method, which a test cannot stand in
        // for; the way is the same, and it is tested on 5.x.
        if ((new \ReflectionMethod(\core_ai\manager::class, 'is_action_available'))->isStatic()) {
            $this->markTestSkipped('Moodle 4.5: the availability of an AI action cannot be stood in for.');
        }
        $this->resetAfterTest();
        $library = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda')->create_library();
        $response = $this->createMock(\core_ai\aiactions\responses\response_generate_text::class);
        $response->method('get_success')->willReturn(true);
        $response->method('get_response_data')->willReturn(['generatedcontent' =>
            "<think>Let me see.</think>1. Open the **desk**.\n2. Read the card.\nTASKS: lend, nonsense"]);
        $contexts = [];
        $manager = $this->createMock(\core_ai\manager::class);
        $manager->method('is_action_available')->willReturn(true);
        $manager->method('process_action')->willReturnCallback(function ($action) use ($response, &$contexts) {
            $contexts[] = (new \ReflectionProperty($action, 'contextid'))->getValue($action);
            return $response;
        });
        \core\di::set(\core_ai\manager::class, $manager);

        // A reader of the library does not ask.
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertFalse(howto::may_ask($library));
        $this->assertNull(howto::ask('How do I lend a book?', $library, 0));
        $this->assertSame([], $contexts);

        $this->setAdminUser();
        $said = howto::ask('How do I lend a book?', $library, (int) get_admin()->id);
        $this->assertSame("1. Open the **desk**.\n2. Read the card.", $said['text']);
        $this->assertSame(['lend'], $said['tasks']);
        $this->assertSame([access::context($library)->id], $contexts);
        // Only the tasks the question finds go whole.
        $all = howto::guide($library, (int) get_admin()->id);
        $near = howto::guide($library, (int) get_admin()->id, 'How do I lend a book?');
        $this->assertLessThan(strlen($all) / 2, strlen($near));
        $this->assertStringContainsString('[lend]', $near);
        $this->assertStringContainsString('[weed]', $near);
    }

    /**
     * Questions in the staff's own words find their task first; nobody sees a task they cannot do.
     */
    public function test_find(): void {
        $this->resetAfterTest();
        // The test sites speak English only.
        $library = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda')->create_library();
        $admin = (int) get_admin()->id;
        $first = fn(string $q, int $userid) => howto::find($q, $library, $userid)[0]['key'] ?? null;
        $this->assertSame('lend', $first('How do I lend a book?', $admin));
        $this->assertSame('weed', $first('withdraw a broken book', $admin));
        $this->assertSame('labels', $first('print stickers for the spines', $admin));
        $this->assertSame('reviews', $first('approve the reviews', $admin));
        $this->assertSame('room', $first('books read at the tables', $admin));
        $this->assertSame('material', $first('tablets and calculators', $admin));
        $this->assertSame('twins', $first('the same person twice', $admin));
        $this->assertSame('duplicates', $first('merge repeated records', $admin));
        $this->assertSame('platforms', $first('open it from canvas', $admin));
        $this->assertSame('sanctions', $first('fines for overdue books', $admin));
        // What the libraries asked and found nothing, or the wrong thing (the audit of 7 November).
        $this->assertSame('twins', $first('repeated reader', $admin));
        $this->assertSame('keepers', $first('give permission to a teacher', $admin));
        $this->assertSame('record', $first('correct the summary of a book', $admin));
        $this->assertSame('record', $first('change the cover', $admin));
        $this->assertSame('scanner', $first('read codes with the phone', $admin));
        $this->assertSame('closed', $first('pupils cannot see the library', $admin));
        $this->assertSame('voices', $first('approve the recordings', $admin));
        $this->assertSame('match', $first('link readers with their accounts', $admin));
        $this->assertSame('lost', $first('a reader has lost a book', $admin));
        $this->assertSame('password', $first('I forgot my password', $admin));
        $this->assertSame('helpme', $first('is there a manual?', $admin));
        // An acronym in capitals is a question too: «QR» finds what has QR codes (the posters, reading them…).
        $this->assertNotEmpty(array_intersect(['scanner', 'posters'], array_column(howto::find('QR', $library, $admin), 'key')));
        $this->assertSame('cards', $first('print the cards', $admin));
        $this->assertStringContainsString('cardprint.php', howto::find('print the cards', $library, $admin)[0]['url']);
        // Words alone that say nothing: no answer, not every task.
        $this->assertSame([], howto::find('what do I', $library, $admin));
        $this->assertSame([], howto::find('xyzzy', $library, $admin));
        // The staff do not get what a reader does from home.
        $readers = array_filter(array_keys(howto::TASKS), fn($k) => str_starts_with($k, 'reader')
            && !in_array($k, ['readers', 'readerslist'], true));
        $this->assertCount(count(howto::TASKS) - count($readers), howto::find('', $library, $admin));
        $this->assertNotNull(howto::find('labels', $library, $admin)[0]['help']);

        // Without the site's AI, nothing changes: no answer in words, and the guide is there as text.
        $this->assertFalse(howto::ai_ready());
        $this->assertNull(howto::ask('How do I lend a book?', $library, $admin));
        $this->assertStringContainsString('## [lend] Lend a book', howto::guide($library, $admin));

        // What the site's AI answers: the words on one side, the tasks it used on the other, only tasks that exist.
        $reply = howto::reply("1. Open the desk.\n2. Scan the card.\n\n**TASKS:** lend, nolabel, inventada, [giveback], newcard");
        $this->assertSame("1. Open the desk.\n2. Scan the card.", $reply['text']);
        $this->assertSame(['lend', 'nolabel', 'giveback'], $reply['tasks']);
        $this->assertSame([], howto::reply('Abre el mostrador.')['tasks']);
        $this->assertNull(howto::reply("TAREAS: lend\n"));
        $this->assertSame(['lend', 'nolabel'], array_column(howto::named(['nolabel', 'lend'], $library, $admin), 'key'));

        // A teacher who only sees the library: only what is theirs.
        $teacher = $this->getDataGenerator()->create_user();
        $keys = array_column(howto::find('', $library, (int) $teacher->id), 'key');
        $this->assertSame(array_merge(['myclass', 'booklets', 'stacks', 'classvisit', 'notyet'], array_values($readers)), $keys);
        $this->assertSame('readerhold', howto::find('reserve a book that is out', $library, (int) $teacher->id)[0]['key']);
    }

    /**
     * Each guided help has its script and its words, step by step, in both languages; each task's help exists.
     */
    public function test_each_help_is_whole(): void {
        global $CFG;
        $manager = get_string_manager();
        $script = file_get_contents($CFG->dirroot . '/local/oksigeniaayvurenda/app/help-pieces.js');
        foreach (howto::PIECES as $piece => $help) {
            $this->assertStringContainsString("\n    {$piece}: function(h)", $script, $piece);
            $this->assertFileExists($CFG->dirroot . '/local/oksigeniaayvurenda/' . $help['page']);
            $keys = ['helptitle' . $piece, 'helpintro' . $piece, 'helpdone' . $piece, 'helpback' . $piece];
            for ($step = 1; $step <= $help['steps']; $step++) {
                $keys[] = sprintf('help%s%02d', $piece, $step);
            }
            foreach ($keys as $key) {
                foreach (['en', 'es'] as $lang) {
                    $this->assertNotSame('', trim($manager->get_string($key, 'local_oksigeniaayvurenda', null, $lang)), $key);
                }
            }
            $next = sprintf('help%s%02d', $piece, $help['steps'] + 1);
            $this->assertFalse($manager->string_exists($next, 'local_oksigeniaayvurenda'), $next);
        }
        foreach (howto::TASKS as [, , $piece]) {
            if ($piece !== '') {
                $this->assertArrayHasKey($piece, howto::PIECES);
            }
        }
    }

    /**
     * A question sent that found nothing is kept with its words only: no digit, nobody's first name or surname, and who
     * asked is not kept; the same one again counts twice.
     */
    public function test_missed(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $entityid = (int) $library->entityid;
        $this->getDataGenerator()->create_user(['firstname' => 'Begoña', 'lastname' => 'Zubiría']);
        $gen->create_reader(['entityid' => $entityid, 'firstname' => 'Tomasín', 'lastname' => 'Quirós']);
        howto::missed('¿Cómo hago la gymkana de verano de Begoña con 2025 libros?', $library, 1000);
        howto::missed('gymkana verano Zubiria', $library, 2000);
        howto::missed('Gymkana de verano', $library, 2500);
        howto::missed('Quiros tomasin', $library, 3000);
        // A short name whose letters may all carry an accent, among many others: still left out.
        for ($i = 0; $i < 250; $i++) {
            $this->getDataGenerator()->create_user(['firstname' => 'Luis', 'lastname' => 'Pons']);
        }
        $this->getDataGenerator()->create_user(['firstname' => 'Unai', 'lastname' => 'Lazkano']);
        howto::missed('cuentos de unai', $library, 3500);
        $this->assertSame([
            ['question' => 'gymkana verano', 'times' => 2, 'last' => 2500],
            ['question' => 'cuentos', 'times' => 1, 'last' => 3500],
            ['question' => 'gymkana verano libros', 'times' => 1, 'last' => 1000],
        ], howto::misses($entityid));
        // Kept apart from the centre's settings: a reader's search never writes over them.
        $this->assertStringNotContainsString('gymkana', (string) $GLOBALS['DB']->get_field(
            'local_oksigeniaayvurenda_entity',
            'settings',
            ['id' => $entityid]
        ));
    }
}
