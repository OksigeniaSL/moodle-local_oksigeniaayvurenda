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
 * Tests for the voices of «give this book a voice».
 *
 * @package    local_oksigeniaayvurenda
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniaayvurenda\local\voices
 */
#[\PHPUnit\Framework\Attributes\CoversClass(voices::class)]
final class voices_test extends \advanced_testcase {
    /** @var string Prefix of the plugin tables. */
    private const T = 'local_oksigeniaayvurenda_';

    /**
     * A minor's voice: the recorder, their tutor and the library hear it; nobody else, not even once approved, until
     * the family's permission is noted; taken back, it is private again. An adult's voice goes where they choose. The
     * recorder deletes it; the centre's days delete the old ones.
     */
    public function test_voices(): void {
        global $DB;
        $this->resetAfterTest();
        /** @var \local_oksigeniaayvurenda_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $entityid = (int) $library->entityid;
        $now = time();
        $record = $gen->create_record(['entityid' => $entityid, 'title' => 'El faro dormido']);
        $year = $gen->create_year(['entityid' => $entityid] + \local_oksigeniaayvurenda\core\school_year::around(
            $now,
            '09-01',
            \core_date::get_server_timezone_object()
        ));
        $user = fn() => $this->getDataGenerator()->create_user();
        [$ana, $leo, $tutor, $teacher, $stranger] = [$user(), $user(), $user(), $user(), $user()];
        $reader = function ($account, string $type, string $group) use ($gen, $entityid, $year) {
            $reader = $gen->create_reader(['entityid' => $entityid, 'userid' => $account->id, 'readertype' => $type]);
            if ($group !== '') {
                $gen->create_member(['readerid' => $reader->id, 'yearid' => $year->id, 'groupname' => $group]);
            }
            return $reader;
        };
        $anareader = $reader($ana, 'student', '4º B');
        $reader($leo, 'student', '5º A');
        $teacherreader = $reader($teacher, 'teacher', '');
        $DB->insert_record(self::T . 'tutor', ['yearid' => $year->id, 'groupname' => '4º B', 'userid' => $tutor->id,
            'timecreated' => $now, 'timemodified' => $now]);
        $hears = fn(int $id, $who) => voices::can_hear(digital::get($id, $library), digital::viewer($entityid, (int) $who->id));
        $path = make_request_directory() . '/voz.webm';

        file_put_contents($path, 'made-up recording');
        $id = voices::record($library, (int) $record->id, (int) $anareader->id, (int) $ana->id, $path, 'Capítulo 1');
        $voice = digital::get($id, $library);
        $this->assertSame(['voice', 'audio', 'pending', ''], [$voice->kind, $voice->format, $voice->status, $voice->audience]);
        $this->assertTrue($hears($id, $ana));
        $this->assertTrue($hears($id, $tutor));
        $this->assertFalse($hears($id, $leo));
        $this->assertTrue(voices::can_approve($voice, (int) $tutor->id));
        $this->assertFalse(voices::can_approve($voice, (int) $teacher->id));
        $this->assertCount(1, voices::pending($library, (int) $tutor->id));
        $this->assertSame([], voices::pending($library, (int) $teacher->id));

        voices::approve($id, $library, ['licence' => 'pd', 'audience' => ['students', 'public']]);
        $this->assertSame('published', digital::get($id, $library)->status);
        $this->assertSame('', digital::get($id, $library)->audience, 'a minor without permission: private');
        $this->assertFalse($hears($id, $leo));

        voices::permission((int) $anareader->id, true, (int) $tutor->id);
        voices::approve($id, $library, ['licence' => 'pd', 'audience' => ['students', 'public']]);
        $this->assertTrue($hears($id, $leo));
        $this->assertTrue($hears($id, $stranger), 'public, and in the public domain');
        voices::permission((int) $anareader->id, false, (int) $tutor->id);
        $this->assertFalse($hears($id, $leo), 'taken back: private again');
        $this->assertFalse(voices::has_permission((int) $anareader->id));

        // An adult chooses; someone else's rights never go public.
        file_put_contents($path, 'made-up recording');
        $adult = voices::record($library, (int) $record->id, (int) $teacherreader->id, (int) $teacher->id, $path, '');
        voices::approve($adult, $library, ['licence' => 'rights', 'audience' => ['students', 'public']]);
        $this->assertSame('students', digital::get($adult, $library)->audience);
        $this->assertTrue($hears($adult, $leo));
        $this->assertFalse($hears($adult, $stranger));

        // Ayvu rande gathers, book by book, the approved voices each person may hear.
        $spring = fn($who) => voices::spring($library, digital::viewer($entityid, (int) $who->id))['records'];
        $this->assertSame(['El faro dormido'], array_column($spring($leo), 'title'));
        $this->assertCount(1, $spring($leo)[0]['voices']);
        $this->assertSame([], $spring($stranger));
        // Twenty books a page, by the newest voice of each, however many voices there are; the older ones on the next.
        $adultrow = $DB->get_record(self::T . 'digital', ['id' => $adult]);
        $added = [];
        for ($n = 1; $n <= 21; $n++) {
            $book = $gen->create_record(['entityid' => $entityid, 'title' => 'Libro ' . $n]);
            $copy = clone $adultrow;
            unset($copy->id);
            $copy->recordid = $book->id;
            $copy->timecreated = $now - 100 + $n;
            $copy->deletetoken = 'pagina' . $n;
            $added[] = $DB->insert_record(self::T . 'digital', $copy);
        }
        $first = voices::spring($library, digital::viewer($entityid, (int) $leo->id));
        $this->assertTrue($first['more']);
        $this->assertSame(['El faro dormido', 'Libro 21'], array_slice(array_column($first['records'], 'title'), 0, 2));
        $this->assertCount(20, $first['records']);
        $second = voices::spring($library, digital::viewer($entityid, (int) $leo->id), 1);
        $this->assertFalse($second['more']);
        $this->assertSame(['Libro 2', 'Libro 1'], array_column($second['records'], 'title'));
        $DB->delete_records_list(self::T . 'digital', 'id', $added);

        voices::remove(digital::get($adult, $library));
        $this->assertFalse($DB->record_exists(self::T . 'digital', ['id' => $adult]));
        $DB->set_field(self::T . 'entity', 'settings', json_encode(['voicekeepdays' => 30]), ['id' => $entityid]);
        $DB->set_field(self::T . 'digital', 'timecreated', $now - 40 * DAYSECS, ['id' => $id]);
        $this->assertSame(1, voices::expire($now));
        $this->assertFalse($DB->record_exists(self::T . 'digital', ['id' => $id]));
    }

    /**
     * A long book read in parts: each part knows which it is, the next chapter is the first not yet recorded, the whole
     * reading has one soft sound under it, a part read again replaces the old one once approved, and the listener hears
     * the parts together, in the book's order. What was named «Capítulo 3» before parts existed finds its place.
     */
    public function test_reading_in_parts(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        /** @var \local_oksigeniaayvurenda_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $entityid = (int) $library->entityid;
        $record = $gen->create_record(['entityid' => $entityid, 'title' => 'El principito']);
        $teacher = $this->getDataGenerator()->create_user();
        $reader = $gen->create_reader(['entityid' => $entityid, 'userid' => $teacher->id, 'readertype' => 'teacher']);
        $path = make_request_directory() . '/voz.webm';
        $now = time() - HOURSECS;
        $part = function (
            ?int $n,
            int $at,
            string $title = '',
            ?string $backdrop = null,
            int $seconds = 0
        ) use (
            $library,
            $record,
            $reader,
            $teacher,
            $path
) {
            file_put_contents($path, 'made-up recording');
            return voices::record(
                $library,
                (int) $record->id,
                (int) $reader->id,
                (int) $teacher->id,
                $path,
                $title,
                'webm',
                $at,
                '',
                $n,
                $backdrop,
                $seconds
            );
        };

        $this->assertSame(
            [3, 3, 0, 0, 12, 4, null, null, null, null],
            array_map([voices::class, 'part_of'], ['Capítulo 3', 'capitulo III', 'Presentación', 'Prólogo del autor', '12',
                'Chapter 4: The fox', 'unas páginas', 'Capítulo 0', '', 'Vi un fantasma'])
        );

        $received = $this->redirectMessages();
        $opening = $part(0, $now);
        $one = $part(1, $now + 10, '', 'mar');
        $part(2, $now + 20);
        $reading = voices::reading((int) $record->id, $library, (int) $teacher->id);
        $this->assertSame([0, 1, 2], array_map(fn($v) => (int) $v->part, $reading));
        $this->assertSame(array_map([voices::class, 'part_title'], [0, 1, 2]), array_column($reading, 'title'));
        $this->assertSame([null, 'mar', 'mar'], array_column($reading, 'backdrop'), 'each part its sound, or the one before');
        $this->assertSame(3, voices::next_part($reading));
        $this->assertSame('mar', voices::backdrop_before((int) $record->id, $library, (int) $teacher->id, 3));
        $this->assertTrue(voices::set_backdrop((int) $reading[2]->id, $library, (int) $teacher->id, 'lluvia'));
        $stranger = (int) $reader->userid + 1000;
        $this->assertFalse(voices::set_backdrop((int) $reading[2]->id, $library, $stranger, 'mar'), 'only its reader');
        voices::set_backdrop((int) $reading[1]->id, $library, (int) $teacher->id, 'ruido');
        $this->assertSame([null, null, 'lluvia'], array_column(
            voices::reading((int) $record->id, $library, (int) $teacher->id),
            'backdrop'
        ), 'what is not a sound of the list is none');

        // Chapter 1 read again: the old one stays until the new one is approved, and then goes.
        voices::approve($opening, $library, ['licence' => 'rights', 'audience' => ['students']]);
        voices::approve($one, $library, ['licence' => 'rights', 'audience' => ['students']]);
        $this->assertEquals($now, $DB->get_field(self::T . 'record', 'timevoiced', ['id' => $record->id]), 'since its first voice');
        $again = $part(1, $now + 30);
        $this->assertTrue($DB->record_exists(self::T . 'digital', ['id' => $one]));
        // Someone listening was in chapter 1, with the place kept on it and on the opening: both follow the new chapter.
        $listener = $this->getDataGenerator()->create_user();
        digital::keep_place($one, (int) $listener->id, $one . ':95', null, $now);
        digital::keep_place($opening, (int) $listener->id, $one . ':40', null, $now);
        voices::approve($again, $library, ['licence' => 'rights', 'audience' => ['students']]);
        $this->assertFalse($DB->record_exists(self::T . 'digital', ['id' => $one]));
        $this->assertSame($again . ':95', digital::place($again, (int) $listener->id)['position']);
        $this->assertSame($again . ':40', digital::place($opening, (int) $listener->id)['position']);
        $this->assertTrue($DB->record_exists(self::T . 'digital', ['id' => $opening]), 'other parts stay');

        // Heard together, in the book's order, at the place of the first; anything else alone.
        file_put_contents($path, 'made-up recording');
        $loose = voices::record(
            $library,
            (int) $record->id,
            (int) $reader->id,
            (int) $teacher->id,
            $path,
            'Unas páginas',
            'webm',
            $now + 5
        );
        $items = array_values($DB->get_records(self::T . 'digital', ['recordid' => $record->id], 'timecreated, id'));
        $groups = voices::readings($items);
        $this->assertCount(2, $groups);
        $this->assertSame([0, 1, 2], array_map(fn($v) => (int) $v->part, $groups[0]['parts']));
        $this->assertSame((int) $again, (int) $groups[0]['parts'][1]->id);
        $this->assertSame((int) $loose, (int) $groups[1]['item']->id);

        // A part with a name of its own, and how long it lasts as the recorder measured it.
        $named = digital::get($part(3, $now + 40, 'El faro que no se apaga', null, 125), $library);
        $this->assertSame(125, (int) $named->seconds);
        $this->assertSame('El faro que no se apaga', voices::part_name($named));
        $this->assertSame(voices::part_title(3) . ', El faro que no se apaga', voices::part_label($named));
        $this->assertSame('', voices::part_name(digital::get($again, $library)), 'a title that only says the part is no name');
        $this->assertStringContainsString(
            '4',
            voices::reading_label(voices::reading((int) $record->id, $library, (int) $teacher->id))
        );

        // Once a sitting for the reading, also with every part approved before recording the next; a loose voice, its own.
        foreach ($DB->get_records(self::T . 'digital', ['recordid' => $record->id, 'status' => 'pending']) as $waiting) {
            if ($waiting->part !== null) {
                voices::approve((int) $waiting->id, $library, ['licence' => 'rights', 'audience' => ['students']]);
            }
        }
        $part(4, $now + 50);
        $this->assertCount(2, array_filter($received->get_messages(), fn($m) => $m->eventtype === 'voicereceived'));
        // And it sounds now: told once for the reading, however many parts were approved (the review of 21-11, C2).
        $published = array_values(array_filter($received->get_messages(), fn($m) => $m->eventtype === 'voicepublished'));
        $this->assertCount(1, $published);
        // With the book and the button that plays it, not words alone.
        $this->assertStringContainsString(
            get_string('voicepublishedbutton', 'local_oksigeniaayvurenda'),
            $published[0]->fullmessagehtml
        );
        $this->assertStringContainsString('read.php', $published[0]->fullmessagehtml);
        $received->close();

        // A voice named as a part before there were parts finds its place; a family's, through a link, does not.
        require_once($CFG->dirroot . '/local/oksigeniaayvurenda/db/upgrade.php');
        $DB->set_field(self::T . 'digital', 'part', null, ['id' => $again]);
        $DB->set_field(self::T . 'digital', 'title', 'Capítulo 5', ['id' => $loose]);
        local_oksigeniaayvurenda_upgrade_parts();
        $this->assertSame(1, (int) $DB->get_field(self::T . 'digital', 'part', ['id' => $again]));
        $this->assertSame(5, (int) $DB->get_field(self::T . 'digital', 'part', ['id' => $loose]));
    }

    /**
     * The parts of a reading someone hears, asked once for what all of them share: the same parts as one by one, with
     * far fewer queries (the review of 21-11, E3).
     */
    public function test_audible(): void {
        global $DB;
        $this->resetAfterTest();
        /** @var \local_oksigeniaayvurenda_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $entityid = (int) $library->entityid;
        $now = time() - HOURSECS;
        $gen->create_year(['entityid' => $entityid] + \local_oksigeniaayvurenda\core\school_year::around(
            $now,
            '09-01',
            \core_date::get_server_timezone_object()
        ));
        $record = $gen->create_record(['entityid' => $entityid, 'title' => 'El faro dormido']);
        $teacher = $this->getDataGenerator()->create_user();
        $reader = $gen->create_reader(['entityid' => $entityid, 'userid' => $teacher->id, 'readertype' => 'teacher']);
        $student = $this->getDataGenerator()->create_user();
        $gen->create_reader(['entityid' => $entityid, 'userid' => $student->id, 'readertype' => 'student']);
        $path = make_request_directory() . '/voz.webm';
        $ids = [];
        foreach (range(1, 8) as $n) {
            file_put_contents($path, 'made-up recording');
            $ids[] = voices::record(
                $library,
                (int) $record->id,
                (int) $reader->id,
                (int) $teacher->id,
                $path,
                '',
                'webm',
                $now + $n,
                '',
                $n
            );
        }
        // Six approved for students, two still waiting.
        foreach (array_slice($ids, 0, 6) as $id) {
            voices::approve($id, $library, ['licence' => 'rights', 'audience' => ['students']]);
        }
        $items = array_values($DB->get_records_list(self::T . 'digital', 'id', $ids, 'part'));
        $viewers = [
            digital::viewer($entityid, (int) $teacher->id),
            digital::viewer($entityid, (int) $student->id),
            ['who' => 'desk', 'stage' => null, 'userid' => 0, 'readerid' => 0],
            ['who' => 'families', 'stage' => null, 'userid' => 0, 'readerid' => 0],
        ];
        $ofids = fn(array $list) => array_map(fn($v) => (int) $v->id, $list);
        foreach ($viewers as $viewer) {
            $this->assertSame(
                $ofids(array_values(array_filter($items, fn($v) => voices::can_hear($v, $viewer)))),
                $ofids(voices::audible($items, $viewer)),
                $viewer['who']
            );
        }
        $this->assertCount(6, voices::audible($items, $viewers[1]), 'a student hears what was approved for students');
        $this->assertCount(8, voices::audible($items, $viewers[0]), 'the recorder hears all of it');

        $reads = $DB->perf_get_reads();
        array_filter($items, fn($v) => voices::can_hear($v, $viewers[1]));
        $onebyone = $DB->perf_get_reads() - $reads;
        $reads = $DB->perf_get_reads();
        voices::audible($items, $viewers[1]);
        $together = $DB->perf_get_reads() - $reads;
        $this->assertLessThan($onebyone / 4, $together, "$together queries together, $onebyone one by one");
    }

    /**
     * Who needs their family to share their voice: up to fourteen, by the age band or the stage, whatever kind of reader
     * they are; from fifteen on and grown-ups, nobody else decides (priv-menores 7).
     */
    public function test_minor(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $entityid = (int) $library->entityid;
        $year = years::around($entityid, time());
        $reader = fn(array $data) => $gen->create_reader(['entityid' => $entityid] + $data);
        $this->assertTrue(voices::minor($reader(['band' => 'flower'])));
        $this->assertTrue(voices::minor($reader(['band' => 'sky'])));
        $this->assertFalse(voices::minor($reader(['band' => 'skysober'])), 'fifteen and older: their own say');
        $this->assertFalse(voices::minor($reader(['readertype' => 'teacher'])));
        // A child brought to a public library as a family's reader counts by the stage they were given.
        $child = $reader(['readertype' => 'family']);
        $gen->create_member(['readerid' => $child->id, 'yearid' => $year->id, 'groupname' => 'Sala infantil',
            'stage' => 'Infantil']);
        $this->assertTrue(voices::minor($child));
        $grown = $reader([]);
        $gen->create_member(['readerid' => $grown->id, 'yearid' => $year->id, 'groupname' => '2.º Bachillerato A',
            'stage' => 'Bachillerato']);
        $this->assertFalse(voices::minor($grown));
    }

    /**
     * A family invited for a student keeps their voice to that class, signed as they wrote it and as the tutor left it;
     * the centre says what families may choose. Whoever records gets a message with a link that deletes the voice
     * without asking; without a term, old voices stay. While recording, the book's text is there if it may be opened.
     */
    public function test_class_signature_and_forgetting(): void {
        global $DB;
        $this->resetAfterTest();
        /** @var \local_oksigeniaayvurenda_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $entityid = (int) $library->entityid;
        $now = time();
        $record = $gen->create_record(['entityid' => $entityid, 'title' => 'El faro dormido']);
        $year = $gen->create_year(['entityid' => $entityid] + \local_oksigeniaayvurenda\core\school_year::around(
            $now,
            '09-01',
            \core_date::get_server_timezone_object()
        ));
        $user = fn() => $this->getDataGenerator()->create_user();
        [$ana, $leo, $eva, $tutor] = [$user(), $user(), $user(), $user()];
        $student = function ($account, string $group) use ($gen, $entityid, $year) {
            $reader = $gen->create_reader(['entityid' => $entityid, 'userid' => $account->id, 'readertype' => 'student']);
            $gen->create_member(['readerid' => $reader->id, 'yearid' => $year->id, 'groupname' => $group]);
            return $reader;
        };
        $anareader = $student($ana, '4º B');
        $leoreader = $student($leo, '4º B');
        $student($eva, '5º A');
        $gen->create_reader(['entityid' => $entityid, 'userid' => $tutor->id, 'readertype' => 'teacher']);
        $DB->insert_record(self::T . 'tutor', ['yearid' => $year->id, 'groupname' => '4º B', 'userid' => $tutor->id,
            'timecreated' => $now, 'timemodified' => $now]);
        $hears = fn(int $id, $who) => voices::can_hear(digital::get($id, $library), digital::viewer($entityid, (int) $who->id));
        $path = make_request_directory() . '/voz.webm';

        $token = voices::invite($library, (int) $record->id, (int) $tutor->id, '', $now, (int) $anareader->id);
        $invite = voices::invitation($token, $now);
        $this->assertSame(['class', 'students', 'families', 'public'], voices::family_options($invite));
        $other = voices::invitation(voices::invite($library, (int) $record->id, (int) $tutor->id, 'Otra', $now), $now);
        $this->assertNotContains('class', voices::family_options($other), 'no student, no class');
        file_put_contents($path, 'made-up recording');
        $id = voices::record_invited($invite, $path, 'Capítulo 1', 'webm', ['class', 'public'], $now, '  La mamá   de Ana ');
        $this->assertSame('La mamá de Ana', digital::get($id, $library)->signature);
        // The tutor offers students; the family chose their class and the public: their class it is, signed as corrected.
        voices::approve($id, $library, ['licence' => 'pd', 'audience' => ['class', 'students'], 'signature' => 'Mamá de Ana']);
        $voice = digital::get($id, $library);
        $this->assertSame(['class', '4º B', 'Mamá de Ana'], [$voice->audience, $voice->classgroup, $voice->signature]);
        $this->assertTrue($hears($id, $leo));
        $this->assertTrue($hears($id, $ana));
        $this->assertFalse($hears($id, $eva));
        $this->assertFalse(window::shows($voice));

        // What families may choose is the centre's.
        $DB->set_field(
            self::T . 'entity',
            'settings',
            json_encode(['voicefamilyoptions' => ['class', 'students']]),
            ['id' => $entityid]
        );
        $this->assertSame(['class', 'students'], voices::family_options($invite));

        // Whoever records with an account gets the link that deletes it; it works without logging in, once.
        $sink = $this->redirectMessages();
        file_put_contents($path, 'made-up recording');
        $leovoice = voices::record(
            $library,
            (int) $record->id,
            (int) $leoreader->id,
            (int) $leo->id,
            $path,
            '',
            'webm',
            $now,
            'Leo'
        );
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(1, $messages);
        $item = digital::get($leovoice, $library);
        $this->assertStringContainsString(voices::forget_url($item), $messages[0]->fullmessage);
        $this->assertSame($leovoice, (int) voices::by_token($item->deletetoken)->id);
        $this->assertNull(voices::by_token('nonsense'));
        voices::remove($item);
        $this->assertNull(voices::by_token($item->deletetoken));

        // Without a term, old voices stay.
        $DB->set_field(self::T . 'entity', 'settings', json_encode(['voicekeepdays' => 0]), ['id' => $entityid]);
        $DB->set_field(self::T . 'digital', 'timecreated', $now - 5000 * DAYSECS, ['id' => $id]);
        $this->assertSame(0, voices::keepdays($entityid));
        $this->assertSame(0, voices::expire($now));
        $this->assertTrue($DB->record_exists(self::T . 'digital', ['id' => $id]));

        // The text to read from: an EPUB for students; families get the PDF meant for them.
        $this->assertNull(voices::text_of((int) $record->id, $library, digital::viewer($entityid, (int) $leo->id)));
        file_put_contents($path, 'made-up book');
        $epub = digital::add_file($library, (int) $record->id, $path, 'faro.epub', ['title' => '', 'licence' => 'own',
            'audience' => ['students']], 0);
        $pdf = digital::add_file($library, (int) $record->id, $path, 'faro.pdf', ['title' => '', 'licence' => 'own',
            'audience' => ['families']], 0);
        $leoviewer = digital::viewer($entityid, (int) $leo->id);
        $this->assertSame($epub, (int) voices::text_of((int) $record->id, $library, $leoviewer)->id);
        $families = ['who' => 'families', 'stage' => null, 'userid' => 0, 'readerid' => 0];
        $this->assertSame($pdf, (int) voices::text_of((int) $record->id, $library, $families)->id);
    }

    /**
     * A family without an account records once with the link a teacher sent: the teacher hears and approves it, never
     * for more people than the family chose; the link does not record twice and an unused one expires.
     */
    public function test_family_link(): void {
        global $DB;
        $this->resetAfterTest();
        /** @var \local_oksigeniaayvurenda_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $entityid = (int) $library->entityid;
        $now = time();
        $record = $gen->create_record(['entityid' => $entityid, 'title' => 'El faro dormido']);
        $teacher = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $student = $this->getDataGenerator()->create_user();
        $gen->create_reader(['entityid' => $entityid, 'userid' => $teacher->id, 'readertype' => 'teacher']);
        $gen->create_reader(['entityid' => $entityid, 'userid' => $other->id, 'readertype' => 'teacher']);
        $gen->create_reader(['entityid' => $entityid, 'userid' => $student->id, 'readertype' => 'student']);

        $token = voices::invite($library, (int) $record->id, (int) $teacher->id, 'La familia de Ana', $now);
        $this->assertNull(voices::invitation('nonsense'));
        $invite = voices::invitation($token, $now);
        $this->assertSame('La familia de Ana', $invite->name);
        $path = make_request_directory() . '/voz.ogg';
        file_put_contents($path, 'made-up recording');
        $id = voices::record_invited($invite, $path, 'Capítulo 1', 'ogg', ['students', 'staff', 'nonsense'], $now);
        $voice = digital::get($id, $library);
        $this->assertSame(['pending', null, null], [$voice->status, $voice->createdby, $voice->readerid]);
        $this->assertSame('students', voices::invite_of($id)->audience, 'only what a family may choose');
        $this->assertTrue(voices::can_hear($voice, digital::viewer($entityid, (int) $teacher->id)));
        $this->assertFalse(voices::can_hear($voice, digital::viewer($entityid, (int) $other->id)));
        $this->assertTrue(voices::can_approve($voice, (int) $teacher->id));
        $this->assertFalse(voices::can_approve($voice, (int) $other->id));
        try {
            voices::record_invited(voices::invitation($token, $now), $path, '', 'ogg', [], $now);
            $this->fail('a link records once');
        } catch (\moodle_exception $e) {
            $this->assertSame('voiceinviteused', $e->errorcode);
        }
        // The family chose students: approving for the public too gives students only.
        voices::approve($id, $library, ['licence' => 'pd', 'audience' => ['students', 'public']]);
        $this->assertSame('students', digital::get($id, $library)->audience);
        $this->assertTrue(voices::can_hear(digital::get($id, $library), digital::viewer($entityid, (int) $student->id)));
        // Published, the link that was in a chat opens nothing: the family hears it where it is, removes it by its own link.
        $this->assertNull(voices::invitation($token, $now));
        // Deleted with the link, the link stays used and still opens to say so for a couple of days; then, nothing.
        voices::remove(digital::get($id, $library));
        $this->assertNotNull(voices::invitation($token, $now + DAYSECS));
        $this->assertNull(voices::invitation($token, $now + DAYSECS)->digitalid);
        $this->assertNull(voices::invitation($token, $now + (voices::USEDDAYS + 1) * DAYSECS));
        // An unused link expires, and is cleared.
        $unused = voices::invite($library, (int) $record->id, (int) $teacher->id, 'Otra familia', $now);
        $this->assertNull(voices::invitation($unused, $now + (voices::INVITEDAYS + 1) * DAYSECS));
        voices::expire($now + (voices::INVITEDAYS + 1) * DAYSECS);
        $this->assertFalse($DB->record_exists(self::T . 'voiceinvite', ['token' => $unused]));
        $this->assertTrue($DB->record_exists(self::T . 'voiceinvite', ['token' => $token]));
    }

    /**
     * Who hears a voice, as steps: each step reaches everyone the one before reaches, says how many people with their
     * card linked to an account, and a reading's parts approved before are found to take the same step.
     */
    public function test_reach(): void {
        global $DB;
        $this->resetAfterTest();
        /** @var \local_oksigeniaayvurenda_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $entityid = (int) $library->entityid;
        $now = time();
        $record = $gen->create_record(['entityid' => $entityid, 'title' => 'El faro dormido']);
        $year = $gen->create_year(['entityid' => $entityid] + \local_oksigeniaayvurenda\core\school_year::around(
            $now,
            '09-01',
            \core_date::get_server_timezone_object()
        ));
        $user = fn() => $this->getDataGenerator()->create_user();
        [$ana, $leo, $teacher, $stranger] = [$user(), $user(), $user(), $user()];
        $anareader = $gen->create_reader(['entityid' => $entityid, 'userid' => $ana->id, 'readertype' => 'student']);
        $gen->create_member(['readerid' => $anareader->id, 'yearid' => $year->id, 'groupname' => '1º A']);
        $gen->create_reader(['entityid' => $entityid, 'userid' => $leo->id, 'readertype' => 'student']);
        $teacherreader = $gen->create_reader(['entityid' => $entityid, 'userid' => $teacher->id, 'readertype' => 'teacher']);
        // A reader without an account is nobody to hear it: not counted.
        $gen->create_reader(['entityid' => $entityid, 'readertype' => 'student']);

        $this->assertSame('none', voices::reach_of([]));
        $this->assertSame('class', voices::reach_of(['class']));
        $this->assertSame('centre', voices::reach_of(['students']));
        $this->assertSame('centre', voices::reach_of(['students', 'staff']));
        $this->assertSame('families', voices::reach_of(['students', 'staff', 'families']));
        $this->assertSame('public', voices::reach_of(voices::REACH['public']));
        $this->assertSame(['students' => 2, 'staff' => 1, 'class' => null], voices::reach_counts($entityid));
        $this->assertSame(1, voices::reach_counts($entityid, ['yearid' => (int) $year->id, 'group' => '1º A'])['class']);

        // A grown-up's reading in parts: every step but the class; the whole centre hears it.
        $path = make_request_directory() . '/voz.webm';
        $part = function (int $n) use ($library, $record, $teacherreader, $teacher, $path, $now) {
            file_put_contents($path, 'made-up recording');
            return voices::record(
                $library,
                (int) $record->id,
                (int) $teacherreader->id,
                (int) $teacher->id,
                $path,
                '',
                'webm',
                $now,
                '',
                $n
            );
        };
        $first = $part(1);
        $voice = digital::get($first, $library);
        $this->assertSame(['none', 'centre', 'families', 'public'], voices::reach_steps($voice));
        $str = fn(string $key, $a = null) => get_string($key, 'local_oksigeniaayvurenda', $a);
        $counts = voices::reach_counts($entityid);
        $this->assertSame('2 students and 1 teacher with a card', voices::reach_says('centre', $voice, $str, $counts));
        $this->assertSame('Only you and the library', voices::reach_says('none', $voice, $str, $counts, (int) $teacher->id));
        $this->assertSame(
            'The whole centre hears it: 2 students and 1 teacher with a card',
            voices::reach_says('centre', $voice, $str, $counts, 0, 'heard')
        );
        $this->assertSame(
            'nobody else will hear it: only Ana and the library',
            voices::reach_says('none', $voice, $str, $counts, (int) $leo->id, 'will', 'Ana')
        );
        voices::approve($first, $library, ['licence' => 'rights', 'audience' => voices::reach_audience('centre')]);
        $this->assertSame('students,staff', digital::get($first, $library)->audience);
        $hears = fn(int $id, $who) => voices::can_hear(digital::get($id, $library), digital::viewer($entityid, (int) $who->id));
        $this->assertTrue($hears($first, $leo));
        $this->assertFalse($hears($first, $stranger));
        // Anyone, with someone else's rights: the centre and the families, never the public window.
        voices::approve($first, $library, ['licence' => 'rights', 'audience' => voices::reach_audience('public')]);
        $this->assertSame('families', voices::reach_of(explode(',', digital::get($first, $library)->audience)));
        $this->assertFalse($hears($first, $stranger));
        voices::approve($first, $library, ['licence' => 'pd', 'audience' => voices::reach_audience('public')]);
        $this->assertTrue($hears($first, $stranger));
        // A new part finds the ones approved before, to take the same step.
        $second = $part(2);
        $this->assertSame([$first], array_map(fn($v) => (int) $v->id, voices::reading_published(digital::get($second, $library))));
        $this->assertSame([], voices::reading_published(digital::get($first, $library)));

        // A student without the family's permission: nobody else; with it, their class too.
        file_put_contents($path, 'made-up recording');
        $herid = voices::record($library, (int) $record->id, (int) $anareader->id, (int) $ana->id, $path, '');
        $hers = digital::get($herid, $library);
        $this->assertSame(['none'], voices::reach_steps($hers));
        voices::permission((int) $anareader->id, true, (int) $teacher->id);
        $this->assertSame(['none', 'class', 'centre', 'families', 'public'], voices::reach_steps($hers));
        $this->assertSame('1º A, 1 student and their tutor', voices::reach_says('class', $hers, $str, voices::reach_counts(
            $entityid,
            voices::class_of($hers)
        )));

        // A family's link: the steps within what they chose, the teachers wherever the students go; the families alone are
        // a step of their own.
        $token = voices::invite($library, (int) $record->id, (int) $teacher->id, 'La familia de Leo', $now);
        file_put_contents($path, 'made-up recording');
        $theirs = voices::record_invited(voices::invitation($token, $now), $path, '', 'ogg', ['students'], $now);
        $invite = voices::invite_of($theirs);
        $this->assertSame(['none', 'centre'], voices::reach_steps(digital::get($theirs, $library), $invite));
        voices::approve($theirs, $library, ['licence' => 'rights', 'audience' => voices::reach_audience('centre', $invite)]);
        $this->assertSame('students,staff', digital::get($theirs, $library)->audience);
        $DB->set_field(self::T . 'voiceinvite', 'audience', 'families', ['id' => $invite->id]);
        $invite = voices::invite_of($theirs);
        $this->assertSame(['none', 'family'], voices::reach_steps(digital::get($theirs, $library), $invite));
        $this->assertSame(['families'], voices::reach_audience('family', $invite));
    }

    /**
     * A part set at the level of the others in the browser of whoever recorded it: its sound in place of the one it had,
     * and nothing else of it changed; nobody else can do it.
     */
    public function test_replace_sound(): void {
        $this->resetAfterTest();
        /** @var \local_oksigeniaayvurenda_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $other = $gen->create_library();
        $entityid = (int) $library->entityid;
        $record = $gen->create_record(['entityid' => $entityid, 'title' => 'El faro dormido']);
        $teacher = $this->getDataGenerator()->create_user();
        $stranger = $this->getDataGenerator()->create_user();
        $reader = $gen->create_reader(['entityid' => $entityid, 'userid' => $teacher->id, 'readertype' => 'teacher']);
        $path = make_request_directory() . '/voz.webm';
        file_put_contents($path, 'made-up recording, quiet');
        $id = voices::record(
            $library,
            (int) $record->id,
            (int) $reader->id,
            (int) $teacher->id,
            $path,
            '',
            'webm',
            null,
            '',
            1,
            'mar'
        );
        voices::approve($id, $library, ['licence' => 'rights', 'audience' => voices::REACH['centre']]);
        $louder = make_request_directory() . '/igualada.webm';
        file_put_contents($louder, 'made-up recording, at the level of the others');

        $this->assertFalse(voices::replace_sound(digital::get($id, $library), $library, (int) $stranger->id, $louder));
        $this->assertFalse(voices::replace_sound(digital::get($id, $library), $other, (int) $teacher->id, $louder));
        $this->assertSame('made-up recording, quiet', digital::file(digital::get($id, $library))->get_content());

        $this->assertTrue(voices::replace_sound(digital::get($id, $library), $library, (int) $teacher->id, $louder));
        $voice = digital::get($id, $library);
        $this->assertSame('made-up recording, at the level of the others', digital::file($voice)->get_content());
        $this->assertSame(['published', 'students,staff', 'mar'], [$voice->status, $voice->audience, $voice->backdrop]);
        $this->assertCount(1, get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'local_oksigeniaayvurenda',
            digital::AREA,
            $id,
            'id',
            false
        ));
    }

    /**
     * Every soft sound comes through a request with its whole name: the music ones carry a number.
     */
    public function test_backdrop_names_come_whole(): void {
        foreach (voices::BACKDROPS as $name) {
            $this->assertSame($name, clean_param($name, voices::BACKDROPPARAM), $name);
        }
    }
}
