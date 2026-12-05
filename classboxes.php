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
 * A box for each class, in one step: which classes and how many books; then the boxes, each with its books, changed one
 * by one; the list to take them from the shelves; and «Send the boxes».
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_oksigeniaayvurenda\local\access;
use local_oksigeniaayvurenda\local\catalogue;
use local_oksigeniaayvurenda\local\classboxes;
use local_oksigeniaayvurenda\local\covers;
use local_oksigeniaayvurenda\local\lots;
use local_oksigeniaayvurenda\local\shell;
use local_oksigeniaayvurenda\local\zones;

require(__DIR__ . '/../../config.php');

$ref = shell::library_ref();
$view = optional_param('view', '', PARAM_ALPHA);
require_login(null, false);
$library = catalogue::library($ref);
access::context($library);
shell::require('local/oksigeniaayvurenda:desk', $library);
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/oksigeniaayvurenda/classboxes.php', ['library' => $ref]));
if (!$library) {
    throw new moodle_exception('nolibrary', 'local_oksigeniaayvurenda');
}
$str = \local_oksigeniaayvurenda\local\skins::speaker($library);
$url = fn(array $params = []) => new moodle_url('/local/oksigeniaayvurenda/classboxes.php', ['library' => $library->slug]
    + $params);
$now = time();
$names = classboxes::corner_names($library);
// The colour of a corner, as the covers of the house paint it.
$colours = [0 => 'var(--green)', 1 => 'var(--coral)', 2 => 'var(--sun)', 3 => 'var(--green2)', 4 => 'var(--night)',
    5 => 'var(--accent)'];
$covers = [];
$present = function (array $copy) use ($names, $colours, &$covers): array {
    $covers[$copy['recordid']] = $covers[$copy['recordid']] ?? covers::url($copy['recordid']);
    $corner = $names[$copy['corner']] ?? null;
    return ['itemid' => $copy['itemid'], 'title' => format_string($copy['title'], true, ['escape' => false]),
        'cover' => $covers[$copy['recordid']], 'colour' => $copy['recordid'] % 6,
        'cornername' => $corner ? format_string($corner['label'], true, ['escape' => false]) : '',
        'cornercolour' => $corner ? $colours[$corner['colour'] % 6] : ''];
};

if (data_submitted() && confirm_sesskey()) {
    $do = required_param('do', PARAM_ALPHA);
    if (optional_param('json', 0, PARAM_BOOL)) {
        // The boxes change in place (app/cajas.js): what happened, as JSON.
        $lot = lots::get(required_param('lot', PARAM_INT), $library);
        $answer = ['ok' => false];
        if ($lot->status === 'open' && (int) $lot->libraryid === (int) $library->id) {
            $item = optional_param('item', 0, PARAM_INT);
            if ($do === 'swap') {
                $new = classboxes::swap($lot, $item, $now);
                $answer = $new ? ['ok' => true, 'item' => $present($new)] : ['ok' => false,
                    'message' => $str('classboxesnoswap')];
            } else if ($do === 'remove') {
                lots::remove($lot, $item);
                $answer = ['ok' => true];
            } else if ($do === 'find') {
                $words = core_text::substr(optional_param('words', '', PARAM_TEXT), 0, 200);
                $answer = ['books' => array_map($present, classboxes::find($lot, $words))];
            } else if ($do === 'add') {
                $barcode = (string) $DB->get_field('local_oksigeniaayvurenda_item', 'barcode', ['id' => $item,
                    'libraryid' => $library->id]);
                $added = $barcode !== '' ? lots::add($lot, $barcode) : ['kind' => 'notfound'];
                $copy = $added['kind'] === 'added' ? classboxes::copy($library, $item) : null;
                $answer = $copy ? ['ok' => true, 'item' => $present($copy)] : ['ok' => false];
            }
        }
        @header('Content-Type: application/json; charset=utf-8');
        echo json_encode($answer, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($do === 'prepare') {
        $groups = optional_param_array('groups', [], PARAM_TEXT);
        if ($groups) {
            classboxes::prepare($library, $groups, optional_param('size', classboxes::SIZE, PARAM_INT), (int) $USER->id, $now);
        }
        redirect($url($groups ? [] : ['view' => 'choose']));
    }
    if ($do === 'send') {
        $sent = classboxes::send_all($library, $now);
        redirect($url(['view' => 'choose', 'boxes' => $sent['boxes'], 'books' => $sent['copies']]));
    }
    redirect($url());
}

$boxes = classboxes::open_boxes($library);
$numbered = [];
foreach ($boxes as $i => $box) {
    $numbered[(int) $box['lot']->id] = $i + 1;
}
$options = ['search' => false, 'styles' => ['clases'], 'scripts' => ['cajas'], 'nav' => [
    ['url' => (new moodle_url('/local/oksigeniaayvurenda/lots.php', ['library' => $library->slug]))->out(false),
        'label' => $str('lotsnav')],
]];

if ($view === 'walk') {
    $rows = array_map(fn($row) => $row + ['number' => $numbered[$row['lotid']] ?? 0,
        'title' => format_string($row['title'], true, ['escape' => false])], classboxes::walk($library));
    $data = ['walk' => true, 'heading' => $str('classboxeswalkheading'), 'lead' => $str('classboxeswalklead'),
        'printlabel' => $str('classboxesprint'), 'backurl' => $url()->out(false), 'backlabel' => $str('classboxesback'),
        'legend' => array_map(fn($box) => ['number' => $numbered[(int) $box['lot']->id], 'group' => $box['group']], $boxes),
        'rows' => $rows];
    shell::output(
        $data['heading'],
        $OUTPUT->render_from_template('local_oksigeniaayvurenda/classboxes', $data),
        $library,
        '',
        $options
    );
    exit;
}

if ($boxes && $view !== 'choose') {
    $books = 0;
    $list = [];
    foreach ($boxes as $box) {
        $count = count($box['items']);
        $books += $count;
        $tally = [];
        foreach ($box['items'] as $item) {
            if ($item['corner'] !== '' && isset($names[$item['corner']])) {
                $tally[$item['corner']] = ($tally[$item['corner']] ?? 0) + 1;
            }
        }
        $list[] = [
            'lotid' => (int) $box['lot']->id,
            'number' => $numbered[(int) $box['lot']->id],
            'group' => $box['group'],
            'countlabel' => $count === 1 ? $str('classboxesbookone') : $str('classboxesbooks', $count),
            'corners' => $tally ? $str('classboxescorners', (object) ['n' => count($tally), 'list' => implode(', ', array_map(
                fn($code, $n) => format_string($names[$code]['label'], true, ['escape' => false]) . ' ' . $n,
                array_keys($tally),
                $tally
            ))]) : '',
            'items' => array_map($present, $box['items']),
        ];
    }
    $data = ['boxes' => true, 'heading' => $str('classboxesheading'), 'action' => $url()->out(false),
        'sesskey' => sesskey(), 'summary' => $str('classboxessummary', (object) ['boxes' => count($list), 'books' => $books]),
        'walkurl' => $url(['view' => 'walk'])->out(false), 'walklabel' => $str('classboxeswalk'),
        'sendlabel' => $str('classboxessend'), 'addlabel' => $str('classboxesadd'), 'list' => $list];
    $strings = [];
    foreach (
        ['classboxesbooks', 'classboxesbookone', 'classboxesswap', 'classboxesswapany', 'classboxesremove',
            'classboxesnoswap', 'classboxesfoundnone', 'classboxesadd'] as $key
    ) {
        $strings[$key] = $str($key);
    }
    shell::output(
        $data['heading'],
        $OUTPUT->render_from_template('local_oksigeniaayvurenda/classboxes', $data),
        $library,
        '',
        $options + ['config' => ['strings' => $strings]]
    );
    exit;
}

// Which classes and how many books. The first two courses of the youngest come marked: where it matters most.
$classes = [];
foreach (classboxes::classes($library, $now) as $class) {
    $state = '';
    if (!$class['shelfid']) {
        $state = $str('classboxesnoshelf');
    } else if ($class['box'] === 'open') {
        $state = $str('classboxesfilling');
    } else if ($class['box'] === 'out') {
        $due = $DB->get_field_select('local_oksigeniaayvurenda_lot', 'MAX(timedue)', "libraryid = :libraryid
            AND tolibraryid = :shelf AND status = 'out'", ['libraryid' => $library->id, 'shelf' => $class['shelfid']]);
        $state = $str('classboxeshasbox', $due ? zones::date((int) $due, 'strftimedateshort', $library) : '—');
    }
    $classes[] = ['name' => $class['name'], 'line' => $str('classboxesreaders', $class['children']), 'state' => $state,
        'checked' => $class['flower'] && $class['course'] !== null && $class['course'] <= 2, 'has' => $class['box'] === 'out'];
}
$sentboxes = optional_param('boxes', 0, PARAM_INT);
$data = ['choose' => true, 'heading' => $str('classboxesheading'), 'lead' => $str('classboxeslead'),
    'action' => $url()->out(false), 'sesskey' => sesskey(), 'classeslabel' => $str('classboxesclasses'),
    'classes' => $classes, 'sizelabel' => $str('classboxessize'), 'sizes' => array_map(fn($size) => ['size' => $size,
        'label' => $str('classboxessizebooks'), 'checked' => $size === classboxes::SIZE], classboxes::SIZES),
    'preparelabel' => $str('classboxesprepare'), 'prepareone' => $str('classboxesprepareone'),
    'preparemany' => $str('classboxespreparemany'),
    'done' => $sentboxes ? $str('classboxessent', (object) ['boxes' => $sentboxes, 'books' => optional_param(
        'books',
        0,
        PARAM_INT
    )]) : ''];
shell::output(
    $data['heading'],
    $OUTPUT->render_from_template('local_oksigeniaayvurenda/classboxes', $data),
    $library,
    '',
    $options
);
