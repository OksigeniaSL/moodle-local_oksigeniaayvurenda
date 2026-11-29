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
 * The named pieces of the screens: each one on a screen and with its help, each help pointing at a task and a guided help
 * that exist, and the scope of a page that keeps what a centre pins or asks in that centre.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @category   test
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniaayvurenda\local\anchors
 */
#[\PHPUnit\Framework\Attributes\CoversClass(anchors::class)]
final class anchors_test extends \advanced_testcase {
    /**
     * The names written on the screens, in the templates, the pages and the scripts of the plugin (not in what the kit
     * copies, which only speaks of them).
     *
     * @return string[]
     */
    private function written(): array {
        global $CFG;
        $root = $CFG->dirroot . '/local/oksigeniaayvurenda';
        $files = array_merge(
            glob($root . '/templates/*.mustache'),
            glob($root . '/*.php'),
            glob($root . '/app/*.js'),
            glob($root . '/classes/local/*.php')
        );
        $names = [];
        foreach ($files as $file) {
            $text = (string) file_get_contents($file);
            if (strpos($text, 'Copied from Oksigenia Marandu by kit/proponer') !== false) {
                continue;
            }
            preg_match_all('/data-oks-anchor(?:="|\', \')([a-z.]+)["\']/', $text, $found);
            foreach ($found[1] as $name) {
                $names[$name] = true;
            }
        }
        ksort($names);
        return array_keys($names);
    }

    /**
     * Every name on a screen has its help, and every help has its piece on a screen: a name nobody wears, or a piece
     * without help, is a mistake of whoever named it.
     */
    public function test_every_piece_on_a_screen_and_with_help(): void {
        $mapped = array_keys(anchors::PIECES);
        sort($mapped);
        $this->assertSame($mapped, $this->written());
    }

    /**
     * The names follow the common rule (<screen>.<piece>, in lowercase), and each help points at a task, a guided help and
     * steps that exist, in every language.
     */
    public function test_names_tasks_and_steps(): void {
        $sm = get_string_manager();
        foreach (anchors::PIECES as $name => [$task, $piece, $from]) {
            $this->assertMatchesRegularExpression('/^[a-z]+\.[a-z]+$/', $name);
            $this->assertArrayHasKey($task, howto::TASKS, $name);
            if ($piece !== '') {
                $this->assertArrayHasKey($piece, howto::PIECES, $name);
            }
            foreach (['es', 'en', 'pt', 'pt_br', 'fr'] as $lang) {
                $steps = explode('|', $sm->get_string('howto' . $task . 'steps', 'local_oksigeniaayvurenda', null, $lang));
                $this->assertLessThan(count($steps), $from, $name . ' ' . $lang);
            }
        }
    }

    /**
     * The help, as the sheet shows it: a title, the steps of that screen as sentences, and the guided help where there is
     * one; for a centre, in its words and with its library in the address.
     */
    public function test_helps(): void {
        $this->resetAfterTest();
        $helps = anchors::helps();
        $this->assertSame(array_keys(anchors::PIECES), array_keys($helps));
        foreach ($helps as $name => $help) {
            $this->assertNotSame('', $help['titulo'], $name);
            $this->assertNotSame('', $help['texto'], $name);
            $this->assertStringNotContainsString('|', $help['texto'], $name);
            $this->assertSame(anchors::PIECES[$name][1] !== '', isset($help['pasos']), $name);
        }
        $this->assertSame(get_string('howtolend', 'local_oksigeniaayvurenda'), $helps['desk.code']['titulo']);
        // The desk is already open: the help starts where it says what to do there.
        $steps = explode('|', get_string('howtolendsteps', 'local_oksigeniaayvurenda'));
        $this->assertStringStartsWith(trim($steps[1]), $helps['desk.code']['texto']);
        $this->assertStringContainsString('piece=desk', $helps['desk.code']['pasos']);

        $library = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda')
            ->create_library(['slug' => 'faro']);
        $theirs = anchors::helps('entity:' . $library->entityid);
        $this->assertStringContainsString('library=faro', $theirs['desk.code']['pasos']);
        $this->assertSame(array_keys($helps), array_keys($theirs));
    }

    /**
     * Steps become sentences: a full stop where a step has none, and none added where it has one.
     */
    public function test_sentences(): void {
        $this->assertSame('Abre «Etiquetas». Elige qué. ¿Y luego?', anchors::sentences(['Abre «Etiquetas»', 'Elige qué.', '',
            '¿Y luego?']));
        $this->assertSame('', anchors::sentences([]));
    }

    /**
     * A page of a library someone works in has its centre for scope; someone who keeps a library has it everywhere; a
     * page of no centre of theirs gets a scope nobody shares; and who answers in a scope is whoever manages that centre.
     */
    public function test_scope_and_people(): void {
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $gen = $dg->get_plugin_generator('local_oksigeniaayvurenda');
        // Two centres of a shared site, each in its category.
        $entityid = (int) $gen->create_entity(['categoryid' => $dg->create_category()->id])->id;
        $central = $gen->create_library(['entityid' => $entityid, 'slug' => 'central']);
        $room = $gen->create_library(['entityid' => $entityid, 'slug' => 'aula', 'kind' => 'classroom',
            'parentid' => $central->id]);
        $other = $gen->create_library(['entityid' => $gen->create_entity(['categoryid' => $dg->create_category()->id])->id,
            'slug' => 'otra']);
        $staff = $dg->create_user();
        role_assign(roles::ensure_librarian(), $staff->id, access::context($entityid)->id);
        $keeper = $dg->create_user();
        $gen->create_reader(['entityid' => $entityid, 'userid' => $keeper->id, 'readertype' => 'teacher']);
        keepers::add($room, (int) $keeper->id, (int) $staff->id);
        $stranger = $dg->create_user();
        $head = $dg->create_user();
        role_assign(roles::ensure_manager(), $head->id, access::context($entityid)->id);

        $page = (new \moodle_url('/local/oksigeniaayvurenda/desk.php', ['library' => 'central']))->out(false);
        $this->assertSame('entity:' . $entityid, anchors::scope((int) $staff->id, $page));
        $this->assertSame('entity:' . $entityid, anchors::scope((int) $keeper->id, $page));
        $this->assertSame('entity:' . $entityid, anchors::scope((int) $keeper->id, '/local/oksigeniaayvurenda/howto.php'));
        $this->assertSame('entity:0', anchors::scope((int) $stranger->id, $page));
        $this->assertSame('entity:' . $entityid, anchors::scope(
            (int) $staff->id,
            '/local/oksigeniaayvurenda/desk.php?library=otra'
        ));

        $this->assertSame($entityid, anchors::entity('entity:' . $entityid));
        $this->assertSame(0, anchors::entity('core'));
        // Whoever manages that centre's library answers there; the keeper of a classroom library and its staff ask.
        $this->assertSame([(int) $head->id], anchors::people('entity:' . $entityid));
        $this->assertSame([], anchors::people('entity:' . $other->entityid));
        $this->assertSame([], anchors::people('entity:0'));
    }

    /**
     * The plugin answers the three questions of the kit through its own functions.
     */
    public function test_callbacks(): void {
        $this->resetAfterTest();
        $helps = component_callback('local_oksigeniaayvurenda', 'oks_ayudas', [''], []);
        $this->assertArrayHasKey('desk.code', $helps);
        $this->assertSame('entity:0', component_callback('local_oksigeniaayvurenda', 'oks_ambito', [0, '/'], ''));
        $this->assertSame([], component_callback('local_oksigeniaayvurenda', 'oks_personas', ['entity:0'], null));
    }
}
