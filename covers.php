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
 * Covers to choose: the most lent books without an ISBN for which the title gave several possible covers and none sure.
 * Whoever catalogues touches the book's own, or says none is; nothing doubtful is put by itself.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_oksigeniaayvurenda\local\access;
use local_oksigeniaayvurenda\local\catalogue;
use local_oksigeniaayvurenda\local\covers;
use local_oksigeniaayvurenda\local\shell;

require(__DIR__ . '/../../config.php');

$ref = \local_oksigeniaayvurenda\local\shell::library_ref();
$from = max(0, optional_param('from', 0, PARAM_INT));
require_login(null, false);
$library = catalogue::library($ref);
$context = access::context($library);
shell::require('local/oksigeniaayvurenda:catalogue', $library);
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/oksigeniaayvurenda/covers.php', ['library' => $ref] + ($from ? ['from' => $from] : [])));
if (!$library) {
    throw new moodle_exception('nolibrary', 'local_oksigeniaayvurenda');
}
$entityid = (int) $library->entityid;
$str = fn(string $key, $a = null) => get_string($key, 'local_oksigeniaayvurenda', $a);
$page = 10;

// A book's own cover, or none of them: only for a book of this centre.
if (data_submitted() && confirm_sesskey()) {
    $recordid = required_param('record', PARAM_INT);
    $done = 'none';
    if ((int) $DB->get_field('local_oksigeniaayvurenda_record', 'entityid', ['id' => $recordid]) === $entityid) {
        $done = covers::settle($recordid, required_param('cover', PARAM_ALPHANUM));
    }
    redirect(new moodle_url($PAGE->url, ['done' => $done]));
}
$done = optional_param('done', '', PARAM_ALPHA);

$total = covers::waiting($entityid);
$items = [];
foreach (covers::waiting_list($entityid, $from, $page) as $book) {
    if (!$book['choices']) {
        continue;
    }
    $items[] = [
        'id' => $book['id'],
        'covers' => [
            'heading' => format_string($book['title'], true, ['escape' => false]),
            // Each fact a sentence of its own: the author, if the record says one, and how many times it was lent.
            'hint' => implode(' ', array_filter([$book['author'] !== '' ? $book['author'] . '.' : '',
                $str('coversloans', $book['loans']) . '.'])),
            'openurl' => (new moodle_url('/local/oksigeniaayvurenda/record.php', ['library' => $library->slug,
                'id' => $book['id']]))->out(false),
            'openlabel' => $str('coverspageopen'),
            'action' => $PAGE->url->out(false),
            'sesskey' => sesskey(),
            'uid' => '-' . $book['id'],
            'recordid' => $book['id'],
            'nonelabel' => $str('coversnotthese'),
            'photolabel' => '',
            'photourl' => '',
        ] + covers::offer($book['id'], $book['choices']),
    ];
}
$next = $from + $page < $total ? ['url' => (new moodle_url('/local/oksigeniaayvurenda/covers.php', ['library' => $library->slug,
    'from' => $from + $page]))->out(false), 'label' => $str('coverspagenext')] : null;

shell::output($str('menucovers'), $OUTPUT->render_from_template('local_oksigeniaayvurenda/covers', [
    'heading' => $str('menucovers'),
    'intro' => $str('coverspageintro'),
    'notice' => in_array($done, ['chosen', 'dismissed'], true) ? $str($done === 'chosen' ? 'coverspagechosen'
        : 'coversdismissed') : '',
    'items' => $items,
    'hasitems' => (bool) $items,
    'empty' => $str('coverspageempty'),
    'next' => $next,
]), $library, '', ['search' => false]);
