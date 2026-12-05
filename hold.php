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

/**
 * Reserving a book, or cancelling a reservation: by the reader online, or by the staff for a reader.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_oksigeniaayvurenda\local\access;
use local_oksigeniaayvurenda\local\catalogue;
use local_oksigeniaayvurenda\local\desk;
use local_oksigeniaayvurenda\local\holds;
use local_oksigeniaayvurenda\local\shell;

require(__DIR__ . '/../../config.php');

require_login(null, false);
require_sesskey();
$library = catalogue::library(\local_oksigeniaayvurenda\local\shell::library_ref());
shell::require('local/oksigeniaayvurenda:view', $library);
if (!$library) {
    throw new moodle_exception('nolibrary', 'local_oksigeniaayvurenda');
}
$action = required_param('action', PARAM_ALPHA);
$recordid = optional_param('record', 0, PARAM_INT);
$back = optional_param('back', '', PARAM_ALPHA);
$now = time();
$isdesk = access::can('local/oksigeniaayvurenda:desk', $library);
$mine = $DB->get_record('local_oksigeniaayvurenda_reader', ['entityid' => $library->entityid, 'userid' => $USER->id,
    'status' => 'active'], 'id', IGNORE_MULTIPLE);
$notice = '';
$params = [];
if ($action === 'ask') {
    if (!$mine || !holds::online($library, (int) $mine->id, $now)) {
        $notice = 'holdnotallowed';
    } else {
        $result = holds::add($library, $recordid, (int) $mine->id, (int) $USER->id, $now);
        $notice = $result['ok'] ? 'holdadded' : 'hold' . $result['reason'];
    }
} else if ($action === 'for') {
    shell::require('local/oksigeniaayvurenda:desk', $library);
    $text = trim(required_param('reader', PARAM_TEXT));
    $desk = new desk($library, (int) $USER->id, $now);
    $readerid = (int) $DB->get_field_select('local_oksigeniaayvurenda_reader', 'id', 'entityid = :entityid AND ' .
        $DB->sql_equal('cardcode', ':code', false) . " AND status = 'active'", ['entityid' => $library->entityid,
        'code' => $text], IGNORE_MULTIPLE);
    if (!$readerid) {
        $found = $desk->find_readers($text);
        $readerid = count($found) === 1 ? (int) $found[0]['id'] : 0;
        $notice = count($found) > 1 ? 'holdmanyreaders' : 'holdnoreader';
    }
    if ($readerid) {
        $result = holds::add($library, $recordid, $readerid, (int) $USER->id, $now);
        $notice = $result['ok'] ? 'holdaddedfor' : 'hold' . $result['reason'] . 'for';
        if ($result['ok']) {
            $params['who'] = $desk->reader($readerid)['name'];
        }
    }
} else if ($action === 'later' || $action === 'resume') {
    // Not yet: their own reservation put off for a week, two or a month, or back in the queue (MER-03).
    // One's own, in any library of the centre (it may wait at a classroom's); the desk, only its own library's.
    $hold = holds::of_centre(required_param('hold', PARAM_INT), (int) $library->entityid);
    if (!$hold) {
        shell::missing(get_string('holdnotyours', 'local_oksigeniaayvurenda'), $library);
    }
    $ownhold = $mine && (int) $hold->readerid === (int) $mine->id;
    if (!$ownhold && !($isdesk && (int) $hold->libraryid === (int) $library->id)) {
        shell::refuse(get_string('holdnotyours', 'local_oksigeniaayvurenda'), $library);
    }
    if ($action === 'later') {
        $days = optional_param('days', 7, PARAM_INT);
        holds::suspend((int) $hold->id, $now + (in_array($days, [7, 14, 30], true) ? $days : 7) * DAYSECS, $now);
        $notice = 'holdlaterdone';
    } else {
        holds::resume((int) $hold->id, $now);
        $notice = 'holdresumed';
    }
    $recordid = (int) $hold->recordid;
} else if ($action === 'cancel') {
    // One's own, in any library of the centre (it may wait at a classroom's); the desk, only its own library's.
    $hold = holds::of_centre(required_param('hold', PARAM_INT), (int) $library->entityid);
    if (!$hold) {
        shell::missing(get_string('holdnotyours', 'local_oksigeniaayvurenda'), $library);
    }
    $ownhold = $mine && (int) $hold->readerid === (int) $mine->id;
    if (!$ownhold && !($isdesk && (int) $hold->libraryid === (int) $library->id)) {
        shell::refuse(get_string('holdnotyours', 'local_oksigeniaayvurenda'), $library);
    }
    holds::cancel((int) $hold->id, $now);
    $recordid = (int) $hold->recordid;
    $notice = 'holdcancelled';
} else if ($action === 'setaside') {
    // The button «Already set aside» of «Reservations»: the copy fetched by hand, at this library's desk.
    shell::require('local/oksigeniaayvurenda:desk', $library);
    $notice = holds::set_aside(required_param('hold', PARAM_INT), (int) $library->id, $now) ? 'holdsetaside' : '';
}
if ($back === 'holds' && $isdesk) {
    redirect(new moodle_url('/local/oksigeniaayvurenda/holds.php', ['library' => $library->slug, 'notice' => $notice]));
}
redirect(new moodle_url('/local/oksigeniaayvurenda/record.php', ['library' => $library->slug, 'id' => $recordid,
    'held' => $notice] + $params));
