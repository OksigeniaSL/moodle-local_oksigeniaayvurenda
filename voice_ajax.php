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
 * Receives a recording made in the browser, which waits for approval.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require(__DIR__ . '/../../config.php');

// What it sends (a notice, a mail) formats its texts in the context of a page.
$PAGE->set_context(context_system::instance());

use local_oksigeniaayvurenda\local\access;
use local_oksigeniaayvurenda\local\catalogue;
use local_oksigeniaayvurenda\local\digital;
use local_oksigeniaayvurenda\local\voices;

require_login(null, false);
require_sesskey();
$library = catalogue::library(required_param('library', PARAM_ALPHANUMEXT));
access::require('local/oksigeniaayvurenda:view', $library);
if (!$library) {
    throw new moodle_exception('nolibrary', 'local_oksigeniaayvurenda');
}
$viewer = digital::viewer((int) $library->entityid, (int) $USER->id);
// The soft sound under one part someone recorded, changed with a touch: it is kept at once.
if ($viewer['who'] !== 'nobody' && optional_param('do', '', PARAM_ALPHA) === 'backdrop') {
    echo json_encode(['ok' => voices::set_backdrop(
        required_param('item', PARAM_INT),
        $library,
        (int) $USER->id,
        optional_param('backdrop', '', voices::BACKDROPPARAM)
    )]);
    die;
}
// One part someone recorded, set in their browser at the level of the others: its sound in place of the one it had.
if (optional_param('do', '', PARAM_ALPHA) === 'level') {
    $sound = (string) ($_FILES['voice']['tmp_name'] ?? '');
    echo json_encode(['ok' => $sound !== '' && is_uploaded_file($sound) && filesize($sound) <= 60 * 1024 * 1024
        && voices::replace_sound(digital::get(required_param('item', PARAM_INT), $library), $library, (int) $USER->id, $sound)]);
    die;
}
if ($viewer['who'] === 'nobody' || empty($_FILES['voice']['tmp_name']) || !is_uploaded_file($_FILES['voice']['tmp_name'])) {
    throw new moodle_exception('voicefailed', 'local_oksigeniaayvurenda');
}
// Twenty minutes of speech is well under this; more is not a reading.
if (filesize($_FILES['voice']['tmp_name']) > 60 * 1024 * 1024) {
    throw new moodle_exception('voicefailed', 'local_oksigeniaayvurenda');
}
// A whole book in parts is a few dozen waiting at once; hundreds are not readings.
if (
    $DB->count_records('local_oksigeniaayvurenda_digital', ['createdby' => $USER->id, 'kind' => 'voice', 'status' => 'pending',
        'entityid' => $library->entityid]) >= 120
) {
    throw new moodle_exception('voicefailed', 'local_oksigeniaayvurenda');
}
$id = voices::record(
    $library,
    required_param('record', PARAM_INT),
    (int) $viewer['readerid'],
    (int) $USER->id,
    $_FILES['voice']['tmp_name'],
    optional_param('title', '', PARAM_TEXT),
    optional_param('ext', 'webm', PARAM_ALPHANUM),
    null,
    optional_param('signature', '', PARAM_TEXT),
    // Which part of the book, if it is read in parts; and the sound under the whole reading.
    optional_param('part', -1, PARAM_INT) >= 0 ? optional_param('part', -1, PARAM_INT) : null,
    optional_param('backdrop', null, voices::BACKDROPPARAM),
    optional_param('seconds', 0, PARAM_INT)
);
// Read for the little ones, and whether the reader's family hears it once approved («Leyó para los pequeños»).
$reader = $viewer['readerid'] ? $DB->get_record('local_oksigeniaayvurenda_reader', ['id' => $viewer['readerid']]) : null;
\local_oksigeniaayvurenda\local\forlittle::mark(
    $id,
    $reader ?: null,
    optional_param('forlittle', 0, PARAM_BOOL),
    optional_param('tellfamily', 0, PARAM_BOOL),
    time(),
    in_array($viewer['who'], ['desk', 'staff'], true)
);
echo json_encode(['id' => $id]);
