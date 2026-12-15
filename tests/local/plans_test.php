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

use local_oksigeniaayvurenda\local\sources\csvlist;

/**
 * Tests for the plan of each centre.
 *
 * @package    local_oksigeniaayvurenda
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniaayvurenda\local\plans
 */
#[\PHPUnit\Framework\Attributes\CoversClass(plans::class)]
final class plans_test extends \advanced_testcase {
    /** @var string */
    private const T = 'local_oksigeniaayvurenda_';

    /**
     * Sets the site's plan for new centres.
     *
     * @param string $name
     * @param int $copies
     * @param int $readers
     * @param array $features Feature => on.
     */
    private function site_plan(string $name, int $copies, int $readers, array $features = []): void {
        set_config('planname', $name, 'local_oksigeniaayvurenda');
        set_config('plancopies', $copies, 'local_oksigeniaayvurenda');
        set_config('planreaders', $readers, 'local_oksigeniaayvurenda');
        foreach ($features as $feature => $on) {
            set_config('plan' . $feature, (int) $on, 'local_oksigeniaayvurenda');
        }
    }

    /**
     * With nothing set nothing is limited; a new centre takes the site's plan and keeps it when the site's changes; a
     * centre from before plans follows the site's.
     */
    public function test_defaults_and_seed(): void {
        $this->resetAfterTest();
        $old = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda')->create_library();
        $this->assertSame(['name' => '', 'copies' => 0, 'readers' => 0, 'lti' => true, 'connectors' => true,
            'voices' => true, 'offsite' => true, 'app' => false], plans::defaults());
        $this->assertNull(plans::summary((int) $old->entityid));
        $this->assertNull(plans::left((int) $old->entityid, 'copies'));

        $this->site_plan('Free', 3, 2, ['lti' => false]);
        $library = libraries::create_entity(['name' => 'Invented school']);
        $entityid = (int) $library->entityid;
        $this->assertSame(['name' => 'Free', 'copies' => 3, 'readers' => 2, 'lti' => false, 'connectors' => true,
            'voices' => true, 'offsite' => true, 'app' => false], plans::of($entityid));
        $this->assertFalse(plans::allows($entityid, 'lti'));
        $this->assertSame('Plan Free: 0 of 3 copies, 0 of 2 readers', plans::summary($entityid));

        $this->site_plan('Annual', 0, 0, ['lti' => true]);
        $this->assertSame('Free', plans::of($entityid)['name']);
        $this->assertSame('Annual', plans::of((int) $old->entityid)['name']);
        plans::save($entityid, ['name' => 'Annual', 'copies' => -5]);
        $this->assertSame(['name' => 'Annual', 'copies' => 0, 'readers' => 0, 'lti' => true, 'connectors' => true,
            'voices' => true, 'offsite' => true, 'app' => false], plans::of($entityid));
        $this->assertSame('Plan Annual: 0 copies, 0 readers', plans::summary($entityid));
    }

    /**
     * Copies come in while they fit; one more is refused whole, and a withdrawn copy leaves its place.
     */
    public function test_copies(): void {
        global $DB;
        $this->resetAfterTest();
        $this->site_plan('Free', 3, 0);
        $generator = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = libraries::create_entity(['name' => 'Invented school']);
        $entityid = (int) $library->entityid;
        $record = $generator->create_record(['entityid' => $entityid]);
        cataloguer::add($library, [], ['count' => 2], (int) $record->id);
        try {
            cataloguer::add($library, [], ['count' => 2], (int) $record->id);
            $this->fail('Two more copies do not fit.');
        } catch (plan_full $e) {
            $this->assertSame('planshortcopies', $e->errorcode);
            $this->assertStringContainsString('room for 1 more copies (2 of 3) and this brings 2', $e->getMessage());
        }
        $this->assertSame(2, $DB->count_records(self::T . 'item', ['entityid' => $entityid]));
        cataloguer::add($library, [], ['count' => 1], (int) $record->id);
        try {
            cataloguer::add($library, [], ['count' => 1], (int) $record->id);
            $this->fail('The plan is full.');
        } catch (plan_full $e) {
            $this->assertSame('planfullcopies', $e->errorcode);
        }
        $item = $DB->get_records(self::T . 'item', ['entityid' => $entityid], 'id', 'id', 0, 1);
        $DB->set_field(self::T . 'item', 'status', 'withdrawn', ['id' => key($item)]);
        $this->assertSame(1, plans::left($entityid, 'copies'));
        cataloguer::add($library, [], ['count' => 1], (int) $record->id);
        $this->assertSame(['copies' => 3, 'readers' => 0], plans::used($entityid));
    }

    /**
     * An import that would pass the plan is undone whole; one that fits stays.
     */
    public function test_within(): void {
        global $DB;
        $this->resetAfterTest();
        // Undoing an import is a transaction of its own: PostgreSQL would otherwise run the test inside one.
        $this->preventResetByRollback();
        $this->site_plan('Free', 4, 0);
        $generator = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = libraries::create_entity(['name' => 'Invented school']);
        $entityid = (int) $library->entityid;
        $import = function (int $count) use ($generator, $library) {
            for ($i = 0; $i < $count; $i++) {
                $generator->create_item(['libraryid' => $library->id]);
            }
            return $count;
        };
        $this->assertSame(3, plans::within($entityid, fn() => $import(3)));
        try {
            plans::within($entityid, fn() => $import(2));
            $this->fail('Two more copies do not fit.');
        } catch (plan_full $e) {
            $this->assertSame('planshortcopies', $e->errorcode);
        }
        $this->assertSame(3, $DB->count_records(self::T . 'item', ['entityid' => $entityid]));
    }

    /**
     * A sync leaves out who does not fit; a list loaded by hand is refused whole.
     */
    public function test_readers(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->site_plan('Free', 0, 2);
        $library = libraries::create_entity(['name' => 'Invented school']);
        $entityid = (int) $library->entityid;
        $list = [['firstname' => 'Ana', 'lastname' => 'Montes'], ['firstname' => 'Leo', 'lastname' => 'Faro'],
            ['firstname' => 'Noa', 'lastname' => 'Ríos']];
        try {
            plans::within($entityid, fn() => csvlist::load($entityid, $list, 'student', null, 'csv', false));
            $this->fail('Three readers do not fit.');
        } catch (plan_full $e) {
            $this->assertSame('planshortreaders', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records(self::T . 'reader', ['entityid' => $entityid]));

        $stats = csvlist::load($entityid, $list);
        $this->assertSame([2, 1], [$stats['created'], $stats['overlimit']]);
        $this->assertSame(' Left out by the plan: 1 (they come in when there is room).', plans::left_out($stats));
        // Someone who leaves frees a place for the next sync.
        $DB->set_field(self::T . 'reader', 'status', 'left', ['id' => $stats['ids'][0]]);
        $again = csvlist::load($entityid, array_slice($list, 1));
        $this->assertSame([1, 0], [$again['created'], $again['overlimit']]);
        $this->assertSame(2, plans::used($entityid)['readers']);
    }

    /**
     * What the plan does not bring is stopped where it happens, not only hidden.
     */
    public function test_features(): void {
        global $DB;
        $this->resetAfterTest();
        $this->site_plan('Free', 0, 0, ['lti' => false, 'connectors' => false, 'voices' => false]);
        $library = libraries::create_entity(['name' => 'Invented school']);
        $entityid = (int) $library->entityid;
        $this->assertSame(
            'The Free plan does not include recorded voices. The site\'s administrators can change it.',
            plans::without($entityid, 'voices')
        );
        $reader = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda')
            ->create_reader(['entityid' => $entityid]);
        $record = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda')
            ->create_record(['entityid' => $entityid]);
        $review = reviews::write($entityid, (int) $record->id, (int) $reader->id, 'A good book');
        $path = make_request_directory() . '/voice.webm';
        file_put_contents($path, 'not really a voice');
        $this->assertFalse(reviews::speak($review, $path));
        $this->assertFalse(sources\cifra::enabled($entityid));
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('does not include LTI');
        plans::require($entityid, 'lti');
    }

    /**
     * The app of the hosted service goes by the plan of the centres someone belongs to.
     */
    public function test_the_app_by_plan(): void {
        $this->resetAfterTest();
        /** @var \local_oksigeniaayvurenda_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $free = $gen->create_library();
        $paid = $gen->create_library();
        plans::save((int) $free->entityid, plans::preset('free'));
        plans::save((int) $paid->entityid, plans::preset('small'));
        $user = (int) $this->getDataGenerator()->create_user()->id;
        $gen->create_reader(['entityid' => $free->entityid, 'userid' => $user, 'cardcode' => '10000H', 'firstname' => 'Ana']);
        $this->assertTrue(plans::app_allowed($user), 'a site that is not shared: its own');
        set_config('entitycategories', 1, 'local_oksigeniaayvurenda');
        $this->assertFalse(plans::app_allowed($user), 'only in a free centre');
        $gen->create_reader(['entityid' => $paid->entityid, 'userid' => $user, 'cardcode' => '10001L', 'firstname' => 'Ana']);
        $this->assertTrue(plans::app_allowed($user), 'one that brings it is enough');
        $this->assertTrue(plans::app_allowed((int) $this->getDataGenerator()->create_user()->id), 'of no centre');
    }

    /**
     * The plans of the service set everything with one choice; without the copy off the server in its plan, a centre adds no place
     * and sends nothing, and keeps what it had for when it comes back.
     */
    public function test_presets_and_offsite(): void {
        $this->resetAfterTest();
        /** @var \local_oksigeniaayvurenda_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $entityid = (int) $library->entityid;
        $this->assertNull(plans::preset('nobody'));
        $plans = ['free' => [1000, 150, false], 'small' => [5000, 600, false], 'medium' => [25000, 2500, true]];
        foreach ($plans as $key => $values) {
            plans::save($entityid, plans::preset($key));
            $plan = plans::of($entityid);
            $this->assertSame($values[0], $plan['copies']);
            $this->assertSame($values[1], $plan['readers']);
            $this->assertSame($values[2], $plan['lti']);
            $this->assertSame($values[2], $plan['connectors']);
            $this->assertSame($key !== 'free', $plan['voices']);
            $this->assertSame($key !== 'free', $plan['offsite']);
            $this->assertSame($key !== 'free', $plan['app']);
        }
        plans::save($entityid, plans::preset('free'));
        $this->assertNull(offsite::add_webdav($entityid, 'https://example.org/copias', 'u', 'p'));
        $this->assertNull(offsite::add_s3($entityid, 'https://s3.example.org', 'copias', 'eu', 'a', 'b'));
    }

    /**
     * The signature, «Ayvurenda, by Oksigenia», is always there, in every plan, and with no setting to take it away. It leads
     * only to the address the site's settings give, and to a web one. And nothing
     * the plugin draws, writes or mails leads by itself to the front of the service that sells it hosted.
     */
    public function test_made_with(): void {
        global $CFG;
        $this->resetAfterTest();
        $words = get_string('productsign', 'local_oksigeniaayvurenda');
        $this->assertSame('Ayvurenda, by Oksigenia', $words);
        $this->assertSame(['madewith' => $words, 'madewithurl' => ''], plans::made_with());
        $this->assertNotContains('madewith', plans::FEATURES);
        set_config('planmadewithurl', 'javascript:alert(1)', 'local_oksigeniaayvurenda');
        $this->assertSame('', plans::made_with()['madewithurl']);
        set_config('planmadewithurl', 'https://oksigenia.com', 'local_oksigeniaayvurenda');
        $this->assertSame(['madewith' => $words, 'madewithurl' => 'https://oksigenia.com'], plans::made_with());
        foreach (array_keys(plans::PRESETS) as $key) {
            $this->assertArrayNotHasKey('madewith', plans::preset($key));
        }

        $root = $CFG->dirroot . '/local/oksigeniaayvurenda';
        $files = array_merge(
            glob($root . '/templates/*.mustache'),
            glob($root . '/*.php'),
            glob($root . '/app/*.js'),
            glob($root . '/classes/local/*.php')
        );
        $front = [];
        foreach ($files as $file) {
            if (preg_match('~href="https?://([a-z0-9-]+\.)*(ayvurenda|oksigenia)\.com~i', file_get_contents($file))) {
                $front[] = basename($file);
            }
        }
        $this->assertSame([], $front);
    }
}
