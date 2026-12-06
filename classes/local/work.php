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
 * The library's card in «Your work», the dashboard of whoever runs something in the centre (Oksigenia Tembiapo,
 * `block_oksigeniatembiapo`): one card for each centre where someone lends, keeps a library or manages, with its door,
 * a line of numbers and what has to be solved, each alert leading to where it is solved and saying how many things wait
 * in it (never the same thing in two alerts), and up to three shortcuts with what waits behind them. The contract
 * (version 4) is the block's README. Each alert has its class, by what happens if nobody does it today: urgent (it
 * cannot wait: a book more than a month late, self-loan stopped, the copies that do not leave), to attend to (someone
 * waits for a step: books late, a book to set aside, what readers ask, reviews and voices, books owed to another
 * library) or to review (when there is a moment: books due today, covers to choose). A block before contract 4 only
 * knows «urgent» and «today», and gets «today» for the other two. Kept a few minutes for each person: it runs on every
 * load of the dashboard.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class work {
    /** @var string Prefix of the plugin tables. */
    private const T = 'local_oksigeniaayvurenda_';

    /** @var int Days late from which a book is urgent, as «Late» paints it red. */
    public const OLD = 30;

    /** @var int Until when «Covers to choose» is told as new, a month after it came (1.12.0, 30 November 2026). */
    private const COVERSNEW = 1798761599;

    /** @var string[] The classes of what waits, the most pressing first, as the block of contract 4 groups them. */
    public const CLASSES = ['urgent', 'attend', 'review'];

    /**
     * The level to give the block for a class: the class itself from contract 4, «today» for «attend» and «review» in
     * a block that only knows «urgent» and «today».
     *
     * @param string $class One of CLASSES.
     * @param int|null $contract The block's contract version; by default, the installed block's.
     * @return string
     */
    public static function level(string $class, ?int $contract = null): string {
        if ($contract === null) {
            $board = '\\block_oksigeniatembiapo\\local\\board';
            $contract = class_exists($board) && defined($board . '::CONTRACT') ? (int) constant($board . '::CONTRACT') : 3;
        }
        return $class === 'urgent' || $contract >= 4 ? $class : 'today';
    }

    /**
     * The cards of someone, from the cache if it has them.
     *
     * @param int $userid
     * @param int|null $now
     * @return array[] Each with key, title, url, status, alerts (text, url, level, count and, when it has one, due: its
     *     deadline) and actions (label, url and, when something waits behind it, count and level). The icon is the plugin's own,
     *     pix/icon.svg.
     */
    public static function cards(int $userid, ?int $now = null): array {
        if ($userid <= 0 || isguestuser($userid)) {
            return [];
        }
        $cache = \cache::make('local_oksigeniaayvurenda', 'work');
        $key = $userid . '_' . current_language();
        if ($now === null && ($kept = $cache->get($key)) !== false) {
            return $kept;
        }
        $cards = self::make($userid, $now ?? time());
        if ($now === null) {
            $cache->set($key, $cards);
        }
        return $cards;
    }

    /**
     * The cards, worked out.
     *
     * @param int $userid
     * @param int $now
     * @return array[]
     */
    private static function make(int $userid, int $now): array {
        $byentity = [];
        foreach (catalogue::libraries() as $library) {
            $lends = access::can('local/oksigeniaayvurenda:desk', $library, $userid);
            $keeps = !$lends && access::keeps($library, $userid);
            $manages = access::can('local/oksigeniaayvurenda:manage', $library, $userid);
            // A library hanging from another is its keeper's, or the centre's managers'.
            if ($library->parentid && !$keeps && !$manages) {
                continue;
            }
            if ($lends || $keeps || $manages) {
                $byentity[(int) $library->entityid][] = ['library' => $library, 'lends' => $lends || $keeps,
                    'manages' => $manages];
            }
        }
        $cards = [];
        foreach ($byentity as $entityid => $libraries) {
            if (practice::is($entityid)) {
                continue;
            }
            $cards[] = self::card($entityid, $libraries, $userid, $now, count($byentity) > 1);
        }
        return $cards;
    }

    /**
     * The card of one centre.
     *
     * @param int $entityid
     * @param array[] $libraries Each with library, lends and manages.
     * @param int $userid
     * @param int $now
     * @param bool $named Whether the centre's name goes in the title, when someone works in several.
     * @return array
     */
    private static function card(int $entityid, array $libraries, int $userid, int $now, bool $named): array {
        global $DB;
        $str = fn(string $key, $a = null) => get_string($key, 'local_oksigeniaayvurenda', $a);
        $url = fn(string $page, \stdClass $library, array $params = []) => (new \moodle_url(
            '/local/oksigeniaayvurenda/' . $page,
            ['library' => $library->slug] + $params
        ))->out(false);
        $count = fn(int $n, string $key) => $str($key . ($n === 1 ? 'one' : ''), screens::number($n));
        $level = fn(string $class) => self::level($class);
        $alerts = [];
        $lent = 0;
        $late = 0;
        $today = 0;
        $ready = 0;
        // What waits behind the shortcuts, which lead to the first library where this person lends.
        $behind = ['late' => 0, 'old' => 0, 'fetch' => 0];
        $manages = false;
        $first = null;
        $lendsin = null;
        foreach ($libraries as $one) {
            $library = $one['library'];
            $first ??= $library;
            $manages = $manages || $one['manages'];
            if (!$one['lends']) {
                continue;
            }
            $lendsin ??= $library;
            $start = zones::today($library, $now);
            $lent += $DB->count_records_select(self::T . 'loan', 'libraryid = ? AND timereturned IS NULL', [$library->id]);
            $out = 'libraryid = ? AND timereturned IS NULL AND timedue ';
            $n = $DB->count_records_select(self::T . 'loan', $out . '< ?', [$library->id, $start]);
            $o = $DB->count_records_select(self::T . 'loan', $out . '< ?', [$library->id, $start - self::OLD * DAYSECS]);
            $t = $DB->count_records_select(
                self::T . 'loan',
                $out . '>= ? AND timedue < ?',
                [$library->id, $start, $start + DAYSECS]
            );
            $late += $n;
            $today += $t;
            if ($lendsin === $library) {
                $behind['late'] = $n;
                $behind['old'] = $o;
            }
            // The deadline of an alert, for the block to order them inside each level: the oldest one missed.
            $since = fn(int $before, int $from = 0) => (int) $DB->get_field_sql(
                "SELECT MIN(timedue) FROM {" . self::T . "loan}
                  WHERE libraryid = ? AND timereturned IS NULL AND timedue < ? AND timedue >= ?",
                [$library->id, $before, $from]
            );
            $ready += $DB->count_records(self::T . 'hold', ['libraryid' => $library->id, 'status' => 'ready']);
            if ($o) {
                $alerts[] = ['text' => $count($o, 'workold'), 'url' => $url('late.php', $library, ['span' => 'old']),
                    'level' => 'urgent', 'count' => $o, 'due' => $since($start - self::OLD * DAYSECS)];
            }
            if ($n - $o > 0) {
                $alerts[] = ['text' => $count($n - $o, 'worklate'), 'url' => $url('late.php', $library),
                    'level' => $level('attend'), 'count' => $n - $o, 'due' => $since($start, $start - self::OLD * DAYSECS)];
            }
            if ($t) {
                $alerts[] = ['text' => $count($t, 'worktoday'), 'url' => $url('late.php', $library, ['all' => 1,
                    'span' => 'today']), 'level' => $level('review'), 'count' => $t, 'due' => $start + DAYSECS - 1];
            }
            // Set aside on the screen and still on its shelf: its reader was told to come for it.
            $apart = holds::to_set_aside($library);
            if ($lendsin === $library) {
                $behind['fetch'] = $apart['count'];
            }
            if ($apart['count']) {
                $alerts[] = ['text' => $count($apart['count'], 'workfetch'), 'url' => $url('holds.php', $library),
                    'level' => $level('attend'), 'count' => $apart['count'], 'due' => $apart['since']];
            }
            $stopped = selfloan::stopped($library);
            if ($stopped) {
                $alerts[] = ['text' => $count($stopped, 'workstopped'), 'url' => $url('selfloan.php', $library),
                    'level' => 'urgent', 'count' => $stopped];
            }
            $ill = ill::overdue($library, $now);
            if ($ill) {
                $alerts[] = ['text' => $count($ill, 'workill'), 'url' => $url('ill.php', $library),
                    'level' => $level('attend'), 'count' => $ill, 'due' => (int) $DB->get_field_sql(
                        "SELECT MIN(timedue) FROM {" . self::T . "ill} WHERE libraryid = ? AND direction = 'in'
                            AND status IN ('arrived', 'lent', 'back') AND timedue IS NOT NULL AND timedue < ?",
                        [$library->id, $now]
                    )];
            }
            if ($one['manages']) {
                $waiting = menu::waiting($library, $userid);
                $asked = (int) ($waiting['purchases.php'] ?? 0) + (int) ($waiting['formats.php'] ?? 0);
                if ($asked) {
                    $alerts[] = ['text' => $count($asked, 'workasked'), 'url' => $url(
                        ($waiting['purchases.php'] ?? 0) ? 'purchases.php' : 'formats.php',
                        $library
                    ), 'level' => $level('attend'), 'count' => $asked];
                }
            }
        }
        $main = mail::main_library($entityid) ?? $first;
        if ($manages) {
            // What waits for the whole centre: what readers and classes ask, reviews and voices to look at, the copies.
            $waiting = menu::waiting($main, $userid);
            $wishes = (int) ($waiting['wishes.php'] ?? 0);
            if ($wishes) {
                $alerts[] = ['text' => $count($wishes, 'workwishes'), 'url' => $url('wishes.php', $main),
                    'level' => $level('attend'), 'count' => $wishes];
            }
            $look = (int) ($waiting['reviews.php'] ?? 0) + (int) ($waiting['voices.php'] ?? 0);
            if ($look) {
                $alerts[] = ['text' => $count($look, 'worklook'), 'url' => $url(
                    ($waiting['reviews.php'] ?? 0) ? 'reviews.php' : 'voices.php',
                    $main
                ), 'level' => $level('attend'), 'count' => $look];
            }
            // The copies that do not leave the server are one thing to mend, however many nights.
            $copies = offsite::settings($entityid);
            if ($copies['places'] && $copies['failures'] >= 2) {
                $alerts[] = ['text' => $count($copies['failures'], 'workcopies'), 'url' => $url('copies.php', $main),
                    'level' => 'urgent', 'count' => 1];
            }
        }
        // The covers found by title that only a person can choose, for whoever catalogues.
        $covers = access::can('local/oksigeniaayvurenda:catalogue', $main, $userid) ? covers::waiting($entityid) : 0;
        if ($covers) {
            $alerts[] = ['text' => $count($covers, 'workcovers'), 'url' => $url('covers.php', $main),
                'level' => $level('review'), 'count' => $covers];
        }
        // The most pressing class first, as the block shows them («today», of a block before contract 4, with «attend»).
        $rank = fn(array $alert) => array_search(
            $alert['level'] === 'today' ? 'attend' : $alert['level'],
            self::CLASSES,
            true
        );
        usort($alerts, fn($a, $b) => $rank($a) <=> $rank($b));

        $parts = [];
        if ($lendsin) {
            $parts[] = $lent ? $count($lent, 'worklent') : $str('worknothinglent');
            if ($late) {
                $parts[] = $count($late, 'worklatestatus');
            }
            if ($ready) {
                $parts[] = $count($ready, 'workready');
            }
        }
        $door = $lendsin ? $url('desk.php', $lendsin) : $url('index.php', $main);
        // The shortcuts, each with what waits behind it.
        $actions = [];
        $counted = fn(array $action, int $n) => $n ? $action + ['count' => $n] : $action;
        if ($lendsin) {
            $actions[] = ['label' => $str('workcatalogue'), 'url' => $url('index.php', $lendsin)];
            // Behind «Late», the urgent ones if there are books more than a month late.
            $actions[] = $counted(['label' => $str('worklatelink'), 'url' => $url('late.php', $lendsin),
                'level' => $level($behind['old'] ? 'urgent' : 'attend')], $behind['late']);
            $actions[] = $counted(['label' => $str('holdstitle'), 'url' => $url('holds.php', $lendsin),
                'level' => $level('attend')], $behind['fetch']);
        } else {
            $actions[] = ['label' => $str('workreports'), 'url' => $url('reports.php', $main)];
            if ($covers) {
                $actions[] = ['label' => $str('menucovers'), 'url' => $url('covers.php', $main), 'count' => $covers,
                    'level' => $level('review')]
                    + ($now <= self::COVERSNEW ? ['new' => true] : []);
            }
        }
        $name = format_string(
            (string) $DB->get_field(self::T . 'entity', 'name', ['id' => $entityid]),
            true,
            ['escape' => false]
        );
        return [
            'key' => 'library-' . $entityid,
            'title' => $named ? $str('worktitlecentre', $name) : $str('worktitle'),
            'url' => $door,
            'status' => $parts ? implode(', ', $parts) : $str('workmanage'),
            'alerts' => $alerts,
            'actions' => $actions,
        ];
    }
}
