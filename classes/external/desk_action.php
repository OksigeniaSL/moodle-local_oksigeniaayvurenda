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

namespace local_oksigeniaayvurenda\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_oksigeniaayvurenda\local\access;
use local_oksigeniaayvurenda\local\catalogue;
use local_oksigeniaayvurenda\local\classvisit;
use local_oksigeniaayvurenda\local\covers;
use local_oksigeniaayvurenda\local\desk;

/**
 * What the desk asks the server: one action per request. Its answers come in many shapes (a loan, a reader's panel, the
 * day's list), so they go back in JSON, as core_courseformat_get_state gives the state of a course.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class desk_action extends external_api {
    /** @var string[] The ids each action cannot go without. */
    private const NEEDS = [
        'lendrecord' => ['recordid', 'readerid'],
        'lost' => ['loanid'],
        'giveback' => ['loanid'],
        'reader' => ['readerid'],
        'renew' => ['loanid'],
        'note' => ['loanid'],
        'condition' => ['loanid', 'when', 'condition'],
        'undo' => ['loanid', 'what'],
        'sanction' => ['readerid', 'what'],
        'room' => ['itemid'],
        'roomundo' => ['roomid'],
        'class' => ['group'],
        'find' => ['code'],
    ];

    /**
     * The library, the action and what it needs; what an action does not use is left out.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        $int = fn(string $what) => new external_value(PARAM_INT, $what, VALUE_DEFAULT, 0);
        $word = fn(string $what) => new external_value(PARAM_ALPHA, $what, VALUE_DEFAULT, '');
        $flag = fn(string $what) => new external_value(PARAM_BOOL, $what, VALUE_DEFAULT, false);
        return new external_function_parameters([
            'library' => new external_value(PARAM_ALPHANUMEXT, 'The library, by its short name'),
            'action' => new external_value(PARAM_ALPHA, 'scan, lendrecord, lost, giveback, reader, renew, note, condition, '
                . 'undo, sanction, room, roomundo, today, class or find'),
            'at' => $int('When a scan kept while the network was down was made (a Unix time)'),
            'code' => new external_value(
                PARAM_RAW,
                'What was read or typed (scan), or the words of a title (find)',
                VALUE_DEFAULT,
                ''
            ),
            'readerid' => $int('The reader'),
            'force' => $flag('Lend although the rules say no (scan, lendrecord)'),
            'forwhom' => $flag('The books are lent for someone else (scan)'),
            'recordid' => $int('The book chosen by its title (lendrecord)'),
            'loanid' => $int('The loan'),
            'from' => $word('Which count of days gives the new date (renew)'),
            'date' => new external_value(PARAM_RAW, 'A day chosen by hand, Y-m-d (renew)', VALUE_DEFAULT, ''),
            'note' => $word('The note of a loan, empty for none (note)'),
            'when' => $word('Whether the condition is seen when the book goes out or comes back (condition)'),
            'condition' => $word('The condition of the book (condition)'),
            'what' => $word('What is undone (undo) or what is done with a sanction (sanction)'),
            'previousdue' => $int('The date the loan had before (undo)'),
            'reopened' => $int('The loan a return closed and an undo opens again (undo)'),
            'reopenedby' => $int('Who had that loan (undo)'),
            'row' => $int('Which sanction (sanction)'),
            'itemid' => $int('The copy read in the room (room)'),
            'roomid' => $int('The reading in the room that is undone (roomundo)'),
            'group' => new external_value(PARAM_TEXT, 'The class that comes to the library (class)', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Does it, for whoever may use the desk of that library or keeps it, and in part for a tutor who brings their class.
     *
     * @param string $library
     * @param string $action
     * @param int $at
     * @param string $code
     * @param int $readerid
     * @param bool $force
     * @param bool $forwhom
     * @param int $recordid
     * @param int $loanid
     * @param string $from
     * @param string $date
     * @param string $note
     * @param string $when
     * @param string $condition
     * @param string $what
     * @param int $previousdue
     * @param int $reopened
     * @param int $reopenedby
     * @param int $row
     * @param int $itemid
     * @param int $roomid
     * @param string $group
     * @return array The answer, in JSON.
     */
    public static function execute(
        string $library,
        string $action,
        int $at = 0,
        string $code = '',
        int $readerid = 0,
        bool $force = false,
        bool $forwhom = false,
        int $recordid = 0,
        int $loanid = 0,
        string $from = '',
        string $date = '',
        string $note = '',
        string $when = '',
        string $condition = '',
        string $what = '',
        int $previousdue = 0,
        int $reopened = 0,
        int $reopenedby = 0,
        int $row = 0,
        int $itemid = 0,
        int $roomid = 0,
        string $group = ''
    ): array {
        global $USER;
        $args = self::validate_parameters(self::execute_parameters(), [
            'library' => $library,
            'action' => $action,
            'at' => $at,
            'code' => $code,
            'readerid' => $readerid,
            'force' => $force,
            'forwhom' => $forwhom,
            'recordid' => $recordid,
            'loanid' => $loanid,
            'from' => $from,
            'date' => $date,
            'note' => $note,
            'when' => $when,
            'condition' => $condition,
            'what' => $what,
            'previousdue' => $previousdue,
            'reopened' => $reopened,
            'reopenedby' => $reopenedby,
            'row' => $row,
            'itemid' => $itemid,
            'roomid' => $roomid,
            'group' => $group,
        ]);
        $where = catalogue::library($args['library']);
        if (!$where) {
            throw new \moodle_exception('nolibrary', 'local_oksigeniaayvurenda');
        }
        self::validate_context(access::context($where));
        $own = access::keeps($where);
        // A tutor who brings their class: lend to their children, bring back, look and undo; nothing else of the desk.
        $groups = null;
        if (!$own && !access::can('local/oksigeniaayvurenda:desk', $where)) {
            $groups = classvisit::tutor_groups($where, (int) $USER->id);
            if (!$groups || !in_array($args['action'], classvisit::TUTOR_ACTIONS, true)) {
                access::require('local/oksigeniaayvurenda:desk', $where);
            }
            // What the rules say no to, the library decides.
            $args['force'] = false;
        }
        foreach (self::NEEDS[$args['action']] ?? [] as $need) {
            if (empty($args[$need])) {
                throw new \invalid_parameter_exception($need . ' is needed for ' . $args['action']);
            }
        }
        // A scan kept while the network was down comes later with the moment it was made, so the dates are those of that
        // moment (from the last three days, never later than now).
        $at = $args['at'];
        $desk = new desk(
            $where,
            (int) $USER->id,
            $at && $at <= time() && $at > time() - 3 * DAYSECS ? $at : null,
            $own,
            $groups
        );
        switch ($args['action']) {
            case 'scan':
                $code = \core_text::substr(clean_param($args['code'], PARAM_TEXT), 0, 200);
                // A kept scan that reached the server when its answer was lost is not passed twice.
                if ($at && $desk->passed_at($code)) {
                    $said = get_string('deskpassedbefore', 'local_oksigeniaayvurenda');
                    $answer = ['kind' => 'note', 'sound' => 'look', 'message' => $said];
                    break;
                }
                $answer = $desk->scan($code, $args['readerid'], $args['force'], $args['forwhom']);
                break;
            case 'lendrecord':
                // A book without a label, chosen by its title.
                $answer = $desk->lend_record($args['recordid'], $args['readerid'], $args['force']);
                break;
            case 'lost':
                $answer = $desk->lose($args['loanid'], $args['readerid']);
                break;
            case 'giveback':
                $answer = $desk->give_back_loan($args['loanid'], $args['readerid']);
                break;
            case 'reader':
                $answer = ['kind' => 'reader', 'sound' => 'ok', 'message' => '',
                    'reader' => $desk->reader_panel($args['readerid'])];
                break;
            case 'renew':
                // By the centre's count, the other one (from), or a day chosen by hand (date, Y-m-d).
                $answer = $desk->renew($args['loanid'], $args['from'], clean_param($args['date'], PARAM_RAW_TRIMMED));
                break;
            case 'note':
                $answer = $desk->note($args['loanid'], $args['note']);
                break;
            case 'condition':
                $answer = $desk->condition($args['loanid'], $args['when'], $args['condition']);
                break;
            case 'undo':
                $answer = $desk->undo(
                    $args['loanid'],
                    $args['what'],
                    $args['previousdue'],
                    $args['reopened'],
                    $args['reopenedby']
                );
                break;
            case 'sanction':
                // What a reader owes or the days they wait are for the staff of the centre, not for whoever only keeps
                // this library.
                access::require('local/oksigeniaayvurenda:desk', $where);
                $answer = $desk->sanction($args['readerid'], $args['what'], $args['row']);
                break;
            case 'room':
                $answer = $desk->room($args['itemid']);
                break;
            case 'roomundo':
                $answer = $desk->room_undo($args['roomid']);
                break;
            case 'today':
                $answer = ['kind' => 'today'] + $desk->today();
                break;
            case 'class':
                // The class that comes, as faces: tap a child, pass the book.
                $group = \core_text::substr(trim(clean_param($args['group'], PARAM_TEXT)), 0, 255);
                if (!classvisit::may($where, (int) $USER->id, $group)) {
                    throw new \moodle_exception('deskclassother', 'local_oksigeniaayvurenda');
                }
                $answer = ['kind' => 'class', 'group' => $group, 'children' => classvisit::children($where, $group)];
                break;
            case 'find':
                // While the title is typed: only books, never a loan made by a label typed halfway.
                $books = $desk->find_books(\core_text::substr(clean_param($args['code'], PARAM_TEXT), 0, 200), true);
                $covers = covers::urls(array_column($books, 'recordid'));
                $answer = ['kind' => 'choose', 'books' => array_map(fn($book) => $book
                    + ['cover' => $covers[$book['recordid']] ?? null], $books)];
                break;
            default:
                throw new \invalid_parameter_exception('Unknown action: ' . $args['action']);
        }
        return ['json' => json_encode(self::with_book($answer), JSON_UNESCAPED_UNICODE)];
    }

    /**
     * The title and the cover of the book a loan, a return or a book in hand is about, for the screen that shows it
     * flying («A class comes»).
     *
     * @param array $answer
     * @return array
     */
    private static function with_book(array $answer): array {
        global $DB;
        if (
            !in_array($answer['kind'] ?? '', ['lent', 'returned', 'needreader'], true)
            || (array_key_exists('cover', $answer) && array_key_exists('title', $answer))
        ) {
            return $answer;
        }
        $recordid = 0;
        if (!empty($answer['loanid'])) {
            $recordid = (int) $DB->get_field_sql('SELECT i.recordid FROM {local_oksigeniaayvurenda_loan} l
                JOIN {local_oksigeniaayvurenda_item} i ON i.id = l.itemid WHERE l.id = ?', [$answer['loanid']]);
        } else if (!empty($answer['itemid'])) {
            $recordid = (int) $DB->get_field('local_oksigeniaayvurenda_item', 'recordid', ['id' => $answer['itemid']]);
        }
        $title = $recordid ? (string) $DB->get_field('local_oksigeniaayvurenda_record', 'title', ['id' => $recordid]) : '';
        return $answer + ['cover' => $recordid ? covers::url($recordid) : null,
            'title' => format_string($title, true, ['escape' => false])];
    }

    /**
     * The answer of the desk.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'json' => new external_value(PARAM_RAW, 'The answer, in JSON'),
        ]);
    }
}
