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
 * Tests for the challenges of a class.
 *
 * @package    local_oksigeniaayvurenda
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniaayvurenda\local\challenges
 */
#[\PHPUnit\Framework\Attributes\CoversClass(challenges::class)]
final class challenges_test extends \advanced_testcase {
    /** @var string Prefix of the plugin tables. */
    private const T = 'local_oksigeniaayvurenda_';

    /**
     * The terms are the thirds of the school year.
     */
    public function test_terms(): void {
        $year = (object) ['timestart' => 0, 'timeend' => 300];
        $this->assertSame(1, challenges::term($year, 10));
        $this->assertSame(2, challenges::term($year, 150));
        $this->assertSame(3, challenges::term($year, 299));
        $this->assertSame(3, challenges::term($year, 1000));
        $this->assertSame([100, 200], challenges::bounds($year, 2));

        // A year of twelve months: the terms are thirds of its ten months of classes, so the third one is not the summer.
        $year = (object) ['timestart' => 0, 'timeend' => 365 * DAYSECS];
        $ends = challenges::ends($year);
        $this->assertSame(3, challenges::term($year, $ends[1] + DAYSECS));
        $this->assertLessThan(320 * DAYSECS, $ends[2]);
    }

    /**
     * The terms come out alone (nobody sets them, 4 December 2026): the last weekday before 23 December, the Friday before
     * Palm Sunday, and the end of the classes where the desk saw them end the year before; thirds for a year that starts
     * in March; ends a centre once set by hand are not read.
     */
    public function test_ends_alone(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $entityid = (int) $library->entityid;
        $tz = zones::of($entityid);
        $at = fn(string $when) => (new \DateTimeImmutable($when, $tz))->getTimestamp();
        $day = fn(int $time) => (new \DateTimeImmutable('@' . $time))->setTimezone($tz)->format('Y-m-d');
        $this->assertSame('2027-03-28', challenges::easter(2027, $tz)->format('Y-m-d'));
        $this->assertSame('2025-04-20', challenges::easter(2025, $tz)->format('Y-m-d'));
        $this->assertSame('2038-04-25', challenges::easter(2038, $tz)->format('Y-m-d'));
        $this->assertSame('2285-03-22', challenges::easter(2285, $tz)->format('Y-m-d'));

        // 2024-2025, with no year before: 22 December was a Sunday; Easter fell on 20 April; ten months of classes.
        $old = (object) ['entityid' => $entityid, 'timestart' => $at('2024-09-01 00:00'), 'timeend' => $at('2025-09-01 00:00')];
        $ends = challenges::ends($old);
        $this->assertSame(['2024-12-20', '2025-04-11'], [$day($ends[0]), $day($ends[1])]);
        $hour = fn(int $time) => (new \DateTimeImmutable('@' . $time))->setTimezone($tz)->format('H:i:s');
        $this->assertSame(['23:59:59', '23:59:59'], [$hour($ends[0]), $hour($ends[1])]);
        $this->assertGreaterThan($at('2025-06-25 00:00'), $ends[2]);
        $this->assertLessThan($at('2025-07-05 00:00'), $ends[2]);

        // 2025-2026 at the desk: books out and back on school days until Thursday 18 June, one more out on Monday 22,
        // back alone in August.
        $reader = $gen->create_reader(['entityid' => $entityid]);
        $item = $gen->create_item(['libraryid' => $library->id]);
        for ($d = new \DateTimeImmutable('2026-03-02 10:00', $tz); $d->format('Y-m-d') <= '2026-06-18'; $d = $d->modify('+1 day')) {
            if ((int) $d->format('N') <= 5) {
                $gen->create_loan(['libraryid' => $library->id, 'itemid' => $item->id, 'readerid' => $reader->id,
                    'timeloaned' => $d->getTimestamp(), 'timereturned' => $d->getTimestamp() + HOURSECS]);
            }
        }
        $gen->create_loan(['libraryid' => $library->id, 'itemid' => $item->id, 'readerid' => $reader->id,
            'timeloaned' => $at('2026-06-22 09:00'), 'timereturned' => $at('2026-08-10 11:00')]);
        $year = (object) ['entityid' => $entityid, 'timestart' => $at('2026-09-01 00:00'), 'timeend' => $at('2027-09-01 00:00')];
        $ends = challenges::ends($year);
        // 23 June was the first day off and is again: the classes end on Tuesday 22 June 2027.
        $this->assertSame(['2026-12-22', '2027-03-19', '2027-06-22'], array_map($day, $ends));
        $this->assertSame(2, challenges::term($year, $ends[0] + DAYSECS));
        $this->assertSame($ends[2], challenges::classes_end($year, 3));
        $this->assertSame((int) $year->timeend, challenges::bounds($year, 3)[1]);

        // The days a centre set by hand before are not read.
        $DB->set_field(
            'local_oksigeniaayvurenda_entity',
            'settings',
            json_encode(['termends' => ['09-18', '03-10', '06-11']]),
            ['id' => $entityid]
        );
        $this->assertSame($ends, challenges::ends($year));

        // A year that starts in March: thirds of ten months.
        $march = (object) ['entityid' => $entityid, 'timestart' => $at('2027-03-01 00:00'),
            'timeend' => $at('2028-03-01 00:00')];
        $ends = challenges::ends($march);
        $this->assertEqualsWithDelta($ends[0] - (int) $march->timestart, $ends[1] - $ends[0], 1);
        $this->assertEqualsWithDelta($ends[1] - $ends[0], $ends[2] - $ends[1], 1);
    }

    /**
     * The ship of the term (P5): not there most of the term, waiting off the beach its last week, setting sail its last
     * day, as the challenge's clock counts the days.
     */
    public function test_ship(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $entityid = (int) $library->entityid;
        $tz = zones::of($entityid);
        $gen->create_year(['entityid' => $entityid, 'name' => '2026-2027',
            'timestart' => (new \DateTimeImmutable('2026-09-01 00:00:00', $tz))->getTimestamp(),
            'timeend' => (new \DateTimeImmutable('2027-09-01 00:00:00', $tz))->getTimestamp()]);
        $year = years::around($entityid, (new \DateTimeImmutable('2026-11-10 10:00:00', $tz))->getTimestamp());
        $gen->set_classes_end($year, '2027-06-18');
        $end = challenges::bounds($year, 1)[1];
        $this->assertSame('', challenges::ship($entityid, $end - 20 * DAYSECS));
        $this->assertSame('wait', challenges::ship($entityid, $end - 5 * DAYSECS));
        $this->assertSame('sail', challenges::ship($entityid, $end - 6 * HOURSECS));
        // The next term starts without it.
        $this->assertSame('', challenges::ship($entityid, $end + DAYSECS));
        // The third sails on the last day of classes, not when the school year ends after the summer.
        $last = challenges::classes_end($year, 3);
        $this->assertSame('2027-06-18', (new \DateTimeImmutable('@' . $last))->setTimezone($tz)->format('Y-m-d'));
        $this->assertSame('wait', challenges::ship($entityid, $last - 5 * DAYSECS));
        $this->assertSame('sail', challenges::ship($entityid, $last - 6 * HOURSECS));
        $this->assertSame('', challenges::ship($entityid, $last + DAYSECS));
        $this->assertSame((int) $year->timeend, challenges::bounds($year, 3)[1]);
    }

    /**
     * The garland: a pennant for each step up to its most, ten tenths past that.
     */
    public function test_garland(): void {
        $lit = fn(array $marks) => count(array_filter(array_column($marks, 'lit')));
        $six = challenges::garland(5, 6);
        $this->assertSame([6, 5], [count($six), $lit($six)]);
        $many = challenges::garland(18, 25);
        $this->assertSame([10, 7], [count($many), $lit($many)]);
        $board = challenges::garland(18, 25, challenges::GARLAND_BOARD);
        $this->assertSame([25, 18], [count($board), $lit($board)]);
        $this->assertSame(10, $lit(challenges::garland(90, 82)));
        $this->assertSame([1, 0], [count(challenges::garland(0, 0)), $lit(challenges::garland(0, 0))]);
    }

    /**
     * The voyage of the term (P5) and what it gives the board and the card: days left and the herald's state, the
     * harbour's board, the garland, and a line on the card; nothing without a challenge or past its term.
     */
    public function test_voyage_board_and_card(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $entityid = (int) $library->entityid;
        $tz = zones::of($entityid);
        $gen->create_year(['entityid' => $entityid, 'name' => '2026-2027',
            'timestart' => (new \DateTimeImmutable('2026-09-01 00:00:00', $tz))->getTimestamp(),
            'timeend' => (new \DateTimeImmutable('2027-09-01 00:00:00', $tz))->getTimestamp()]);
        $year = years::around($entityid, (new \DateTimeImmutable('2026-11-10 10:00:00', $tz))->getTimestamp());
        $gen->set_classes_end($year, '2027-06-18');
        $end = challenges::bounds($year, 1)[1];
        $challenge = (object) ['term' => 1, 'kind' => 'corners', 'done' => 5, 'target' => 6, 'complete' => false];
        $str = fn(string $key, $a = null) => get_string($key, 'local_oksigeniaayvurenda', $a);

        $this->assertNull(challenges::voyage(null, $entityid, $end - 5 * DAYSECS));
        $this->assertNull(challenges::card_line(null, $entityid, $end - 5 * DAYSECS));
        $this->assertSame(['quedan', 20], array_values(array_slice(
            challenges::voyage($challenge, $entityid, $end - 20 * DAYSECS + HOURSECS),
            0,
            2
        )));
        $this->assertSame(['ultima', 4], array_values(array_slice(
            challenges::voyage($challenge, $entityid, $end - 4 * DAYSECS + HOURSECS),
            0,
            2
        )));
        $this->assertSame('zarpa-sin', challenges::voyage($challenge, $entityid, $end - 6 * HOURSECS)['state']);
        // Past its term, no voyage.
        $this->assertNull(challenges::voyage($challenge, $entityid, $end + HOURSECS));

        // The board of the last week: the days on the harbour's board, the garland of six, never a pupil.
        $board = challenges::board($challenge, '2.º B', $entityid, $end - 4 * DAYSECS + HOURSECS);
        $this->assertSame(['ultima', '2.º B', 4], [$board['state'], $board['group'], $board['days']['number']]);
        $this->assertSame($str('boardwaiting'), $board['note']);
        $this->assertCount(6, $board['marks']);
        $this->assertSame($str('boardmarchcorners', (object) ['done' => '<b>5</b>', 'target' => 6]), $board['march']);
        $this->assertSame($str('boardsaysultima'), $board['says']);
        $line = challenges::card_line($challenge, $entityid, $end - 4 * DAYSECS + HOURSECS);
        $this->assertSame('ultima', $line['state']);
        $this->assertStringContainsString(
            '<b>' . $str('boardmarchcorners', (object) ['done' => '5', 'target' => 6]) . '</b>',
            $line['line']
        );

        // Met before the last day: the day it sails; met on it: it sails today, with the challenge met.
        $challenge->done = 6;
        $challenge->complete = true;
        $board = challenges::board($challenge, '2.º B', $entityid, $end - 4 * DAYSECS + HOURSECS);
        $this->assertSame(['hecho', null, $str('boardmet')], [$board['state'], $board['days'], $board['phrase']]);
        $this->assertSame(
            $str('boardsailson', trim(preg_replace('/\s+/', ' ', zones::date($end - 1, '%A %e', $entityid)))),
            $board['small']
        );
        // Weeks before, the date, not a weekday that would read as the next one.
        $this->assertSame(
            $str('boardsailson', zones::date($end - 1, 'strftimedateshort', $entityid)),
            challenges::board($challenge, '2.º B', $entityid, $end - 20 * DAYSECS)['small']
        );
        $this->assertSame(
            $str('cardshipmet', (object) ['march' => '', 'days' => 4, 'day' => zones::date($end - 1, '%A', $entityid)]),
            challenges::card_line($challenge, $entityid, $end - 4 * DAYSECS + HOURSECS)['line']
        );
        $board = challenges::board($challenge, '2.º B', $entityid, $end - 6 * HOURSECS);
        $this->assertSame(
            ['zarpa-hecho', $str('boardsails'), $str('boardsailsmet')],
            [$board['state'], $board['phrase'], $board['small']]
        );
        $this->assertSame($str('cardshiptoday'), challenges::card_line($challenge, $entityid, $end - 6 * HOURSECS)['line']);
        // A young reader hears the herald's words of the board instead of the numbers; the others have no voice to play.
        $young = challenges::card_line($challenge, $entityid, $end - 6 * HOURSECS, true);
        $this->assertSame(s($str('boardsayszarpahecho')), $young['line']);
        $this->assertStringNotContainsString('<b>', $young['line']);
        $this->assertFalse(challenges::card_line($challenge, $entityid, $end - 6 * HOURSECS)['listen']);
        // The challenge «Everyone» in a class of 25: one pennant for each on the board, ten tenths on the card.
        $everyone = (object) ['term' => 1, 'kind' => 'everyone', 'done' => 18, 'target' => 25, 'complete' => false];
        $this->assertCount(25, challenges::board($everyone, '2.º B', $entityid, $end - 20 * DAYSECS)['marks']);
        $this->assertCount(10, challenges::card_line($everyone, $entityid, $end - 20 * DAYSECS)['marks']);
    }

    /**
     * «Everyone»: three in the class, two take a book; then the third, and the challenge is met and planted once.
     * Another kind chosen: corners, by the first digit of their class. Turned off: no challenge.
     */
    public function test_progress_garden_and_choice(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $generator->create_library();
        $entityid = (int) $library->entityid;
        $now = time();
        $year = years::around($entityid, $now);
        [$start] = challenges::bounds($year, challenges::term($year, $now));
        $when = max($start, $now - 60);
        $readers = [];
        for ($i = 0; $i < 3; $i++) {
            $readers[$i] = $generator->create_reader(['entityid' => $entityid]);
            $generator->create_member(['readerid' => $readers[$i]->id, 'yearid' => $year->id, 'groupname' => '3.º B']);
        }
        $class = function (string $code) use ($entityid, $DB) {
            return $DB->insert_record(self::T . 'authority', ['entityid' => $entityid, 'kind' => 'class', 'code' => $code,
                'label' => $code, 'timecreated' => time(), 'timemodified' => time()]);
        };
        $book = function (string $code) use ($generator, $entityid, $library, $DB, $class) {
            $record = $generator->create_record(['entityid' => $entityid]);
            $DB->insert_record(self::T . 'recauth', ['recordid' => $record->id, 'authorityid' => $class($code), 'role' => 'class',
                'sortorder' => 0]);
            return $generator->create_item(['libraryid' => $library->id, 'recordid' => $record->id]);
        };
        $lend = fn($item, $reader) => $generator->create_loan(['libraryid' => $library->id, 'itemid' => $item->id,
            'readerid' => $reader->id, 'timeloaned' => $when]);
        $lend($book('821.134'), $readers[0]);
        $lend($book('82-93'), $readers[1]);

        challenges::choose($entityid, '3.º B', 'everyone', $now);
        $challenge = challenges::of($entityid, '3.º B', $now);
        $this->assertSame(
            ['everyone', 3, 2, false],
            [$challenge->kind, $challenge->target, $challenge->done, $challenge->complete]
        );
        $view = challenges::view($challenge, $entityid);
        $this->assertCount(3, $view['marks']);
        $this->assertSame([true, true, false], array_column($view['marks'], 'lit'));
        $this->assertNotSame('', $view['left']);
        $this->assertSame([], challenges::garden($entityid, '3.º B', $now));

        // The third stops coming: «Everyone» is the two who are here, and it is met.
        $DB->set_field(self::T . 'reader', 'status', 'left', ['id' => $readers[2]->id]);
        $this->assertTrue(challenges::of($entityid, '3.º B', $now)->complete);
        $DB->delete_records(self::T . 'challenge', ['groupname' => '3.º B']);
        challenges::choose($entityid, '3.º B', 'everyone', $now);
        $DB->set_field(self::T . 'reader', 'status', 'active', ['id' => $readers[2]->id]);
        $lend($book('5'), $readers[2]);
        $challenge = challenges::of($entityid, '3.º B', $now);
        $this->assertTrue($challenge->complete);
        challenges::of($entityid, '3.º B', $now);
        $this->assertCount(1, challenges::garden($entityid, '3.º B', $now));
        // Met, it is kept: choosing another starts a new one this term, and the one met stays in the garden.
        challenges::choose($entityid, '3.º B', 'corners', $now);
        $next = challenges::of($entityid, '3.º B', $now);
        $this->assertSame(['corners', 2], [$next->kind, $next->seq]);
        $this->assertCount(1, challenges::garden($entityid, '3.º B', $now));

        // Another class: corners by the first digit (8, 8 and 5: two), and off.
        $other = $generator->create_reader(['entityid' => $entityid]);
        $generator->create_member(['readerid' => $other->id, 'yearid' => $year->id, 'groupname' => '4.º A']);
        $lend($book('821'), $other);
        $lend($book('53'), $other);
        $lend($book('5'), $other);
        challenges::choose($entityid, '4.º A', 'corners', $now);
        $corners = challenges::of($entityid, '4.º A', $now);
        // As many corners as the library shows, six at most and three at least (here the catalogue has two: three).
        $this->assertSame([max(3, min(6, garden::corners_shown($entityid))), 2], [$corners->target, $corners->done]);
        challenges::choose($entityid, '4.º A', 'off', $now);
        $this->assertNull(challenges::of($entityid, '4.º A', $now));
    }

    /**
     * The classes of the flower start each term with «Everyone», from the terms that began on 5 December 2026; the others
     * go by turns, and «My class» says who put a challenge nobody chose.
     */
    public function test_flower_turn(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $entityid = (int) $library->entityid;
        $tz = zones::of($entityid);
        $gen->create_year(['entityid' => $entityid, 'name' => '2026-2027',
            'timestart' => (new \DateTimeImmutable('2026-09-01 00:00:00', $tz))->getTimestamp(),
            'timeend' => (new \DateTimeImmutable('2027-09-01 00:00:00', $tz))->getTimestamp()]);
        $november = (new \DateTimeImmutable('2026-11-10 10:00:00', $tz))->getTimestamp();
        $january = (new \DateTimeImmutable('2027-01-20 10:00:00', $tz))->getTimestamp();
        $year = years::around($entityid, $january);
        $little = $gen->create_reader(['entityid' => $entityid]);
        $gen->create_member(['readerid' => $little->id, 'yearid' => $year->id, 'groupname' => '1.º A', 'stage' => 'Primaria']);
        $big = $gen->create_reader(['entityid' => $entityid]);
        $gen->create_member(['readerid' => $big->id, 'yearid' => $year->id, 'groupname' => '3.º ESO A', 'stage' => 'ESO']);
        $str = fn(string $key) => get_string($key, 'local_oksigeniaayvurenda');

        // The second term began after the change: the flower's class plays «Everyone»; the other, its turn (counting).
        $flower = challenges::of($entityid, '1.º A', $january);
        $this->assertSame(['everyone', false, true], [$flower->kind, $flower->chosen, $flower->young]);
        $sky = challenges::of($entityid, '3.º ESO A', $january);
        $this->assertSame(['notes', false], [$sky->kind, $sky->young]);
        $this->assertSame($str('challengebyturnflower'), challenges::choices($flower)['byturn']);
        $this->assertSame($str('challengebyturn'), challenges::choices($sky)['byturn']);
        // The first term began before: it keeps the turn it had, but the flower looks for three corners, not six.
        $before = challenges::of($entityid, '1.º A', $november);
        $this->assertSame(['corners', false, true, challenges::FLOWER_CORNERS], [$before->kind, $before->young, $before->flower,
            $before->target]);
        $this->assertSame(
            get_string('challengecorners', 'local_oksigeniaayvurenda', 3),
            challenges::view($before, $entityid)['text']
        );

        // Met, the flower's next is counting; chosen, nothing says who put it.
        $record = $gen->create_record(['entityid' => $entityid]);
        $item = $gen->create_item(['libraryid' => $library->id, 'recordid' => $record->id]);
        $gen->create_loan(['libraryid' => $library->id, 'itemid' => $item->id, 'readerid' => $little->id,
            'timeloaned' => $january - HOURSECS]);
        $met = challenges::of($entityid, '1.º A', $january);
        $this->assertTrue($met->complete);
        $choices = challenges::choices($met);
        $this->assertSame('notes', array_search(true, array_column($choices['kinds'], 'checked', 'value'), true));
        $this->assertSame('', $choices['byturn']);
        challenges::choose($entityid, '3.º ESO A', 'everyone', $january);
        $this->assertSame('', challenges::choices(challenges::of($entityid, '3.º ESO A', $january))['byturn']);

        // Counting, for the flower, is books brought back, with their note or without it; for the others, with it. The
        // flower's class met «Everyone»: its counting starts today.
        challenges::choose($entityid, '1.º A', 'notes', $january);
        challenges::choose($entityid, '3.º ESO A', 'notes', $january);
        $later = $january + 2 * HOURSECS;
        $older = $gen->create_record(['entityid' => $entityid]);
        foreach ([$big, $little] as $who) {
            $copy = $gen->create_item(['libraryid' => $library->id, 'recordid' => $older->id]);
            $gen->create_loan(['libraryid' => $library->id, 'itemid' => $copy->id, 'readerid' => $who->id,
                'timeloaned' => $january - 3 * HOURSECS, 'timereturned' => $january + HOURSECS]);
        }
        $this->assertSame(1, challenges::of($entityid, '1.º A', $later)->done);
        $this->assertSame(0, challenges::of($entityid, '3.º ESO A', $later)->done);
        $counting = challenges::of($entityid, '1.º A', $later);
        $this->assertSame(
            get_string('challengenotesflower', 'local_oksigeniaayvurenda', 20),
            challenges::view($counting, $entityid)['text']
        );
        $this->assertSame(get_string('boardmarchnotesflower', 'local_oksigeniaayvurenda', (object) ['done' => '1',
            'target' => 20]), challenges::march($counting));
        $this->assertSame(
            get_string('challengenotes', 'local_oksigeniaayvurenda', 20),
            challenges::view(challenges::of($entityid, '3.º ESO A', $later), $entityid)['text']
        );
    }

    /**
     * Once met, another challenge in the same term: it counts from the day it started, the garden keeps both, and turning
     * it off goes back to the one met (JV-D5).
     */
    public function test_another_challenge(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $generator->create_library();
        $entityid = (int) $library->entityid;
        $now = time();
        $year = years::around($entityid, $now);
        [$start] = challenges::bounds($year, challenges::term($year, $now));
        $reader = $generator->create_reader(['entityid' => $entityid]);
        $generator->create_member(['readerid' => $reader->id, 'yearid' => $year->id, 'groupname' => '2.º B']);
        $record = $generator->create_record(['entityid' => $entityid]);
        $item = $generator->create_item(['libraryid' => $library->id, 'recordid' => $record->id]);
        $generator->create_loan(['libraryid' => $library->id, 'itemid' => $item->id, 'readerid' => $reader->id,
            'timeloaned' => max($start, $now - 120)]);
        challenges::choose($entityid, '2.º B', 'everyone', $now - 60);
        $met = challenges::of($entityid, '2.º B', $now);
        $this->assertTrue($met->complete);
        $this->assertSame(1, $met->seq);
        $this->assertTrue(challenges::choices($met)['again']);
        // Another one: «Everyone» again, counted from now, so the loan of before does not count.
        challenges::choose($entityid, '2.º B', 'everyone', $now);
        $next = challenges::of($entityid, '2.º B', $now + 1);
        $this->assertSame([2, false, 0], [$next->seq, $next->complete, $next->done]);
        $this->assertCount(1, challenges::garden($entityid, '2.º B', $now));
        $this->assertSame(
            get_string('challengekindoffagain', 'local_oksigeniaayvurenda'),
            array_column(challenges::choices($next)['kinds'], 'label', 'value')['off']
        );
        // Turned off: back to the one met.
        challenges::choose($entityid, '2.º B', 'off', $now + 2);
        $back = challenges::of($entityid, '2.º B', $now + 3);
        $this->assertSame([1, true], [$back->seq, $back->complete]);
    }

    /**
     * A centre can leave a stage without challenges, and a tutor finds the groups they tutor this year.
     */
    public function test_stages_off_and_tutors(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $generator->create_library();
        $entityid = (int) $library->entityid;
        $now = time();
        $year = years::around($entityid, $now);
        foreach (['Infantil' => 'Infantil 5 A', 'Primaria' => '1.º A'] as $stage => $group) {
            $reader = $generator->create_reader(['entityid' => $entityid]);
            $generator->create_member(['readerid' => $reader->id, 'yearid' => $year->id, 'groupname' => $group,
                'stage' => $stage]);
        }
        $this->assertNotNull(challenges::of($entityid, 'Infantil 5 A', $now));

        libraries::update_entity($entityid, ['challengesoff' => ['Infantil', ' ']]);
        $this->assertSame(['Infantil'], challenges::stages_off($entityid));
        $this->assertSame('Infantil', challenges::stage_off($entityid, (int) $year->id, 'Infantil 5 A'));
        $this->assertNull(challenges::of($entityid, 'Infantil 5 A', $now));
        $this->assertNull(challenges::stage_off($entityid, (int) $year->id, '1.º A'));
        $this->assertNotNull(challenges::of($entityid, '1.º A', $now));
        libraries::update_entity($entityid, ['challengesoff' => []]);
        $this->assertSame([], challenges::stages_off($entityid));
        $this->assertNotNull(challenges::of($entityid, 'Infantil 5 A', $now));

        $teacher = $this->getDataGenerator()->create_user();
        $this->assertSame([], challenges::tutored($entityid, (int) $teacher->id, $now));
        tutors::set((int) $year->id, '1.º A', (int) $teacher->id);
        $this->assertSame(['1.º A'], challenges::tutored($entityid, (int) $teacher->id, $now));
        // Last year's tutoring is not this year's, and looking never opens a year.
        $years = $DB->count_records(self::T . 'year');
        $this->assertSame([], challenges::tutored($entityid, (int) $teacher->id, (int) $year->timeend + 10 * DAYSECS));
        $this->assertSame($years, $DB->count_records(self::T . 'year'));
    }
}
