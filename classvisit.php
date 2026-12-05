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
 * «A class comes»: the desk when a whole class comes to the library, run by the library staff or by its tutor. Which
 * class first, as chapas, the flower ones first (a tutor with one class goes straight in); then that class as faces,
 * drawn by app/deskclass.js from the desk's «class» answer.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_oksigeniaayvurenda\local\access;
use local_oksigeniaayvurenda\local\catalogue;
use local_oksigeniaayvurenda\local\classvisit;
use local_oksigeniaayvurenda\local\shell;

require(__DIR__ . '/../../config.php');

$ref = shell::library_ref();
require_login(null, false);
$library = catalogue::library($ref);
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/oksigeniaayvurenda/classvisit.php', ['library' => $ref]));
if (!$library) {
    throw new moodle_exception('nolibrary', 'local_oksigeniaayvurenda');
}
$str = \local_oksigeniaayvurenda\local\skins::speaker($library);
$url = fn(array $params = []) => new moodle_url(
    '/local/oksigeniaayvurenda/classvisit.php',
    ['library' => $library->slug] + $params
);
$groups = classvisit::groups($library, (int) $USER->id);
if (!$groups) {
    shell::refuse($str('deskclassnone'), $library);
}
$staff = access::can('local/oksigeniaayvurenda:desk', $library);
$group = optional_param('group', '', PARAM_TEXT);
// A tutor with one class goes straight in.
if ($group === '' && !$staff && count($groups) === 1) {
    $group = $groups[0]['name'];
}

if ($group === '') {
    $chapa = fn(array $one) => ['name' => $one['name'], 'url' => $url(['group' => $one['name']])->out(false),
        'count' => $str('deskclassreaders', $one['children'])];
    $flower = array_values(array_map($chapa, array_filter($groups, fn($one) => $one['flower'])));
    $others = array_values(array_map($chapa, array_filter($groups, fn($one) => !$one['flower'])));
    $data = ['choose' => true, 'visit' => false, 'heading' => $str('deskclassheading'), 'lead' => $str('deskclasslead'),
        'flower' => $flower, 'hasflower' => (bool) $flower, 'others' => $others, 'hasothers' => (bool) $others,
        'otherslabel' => $str('deskclassothers'), 'none' => $str('deskclassnone')];
    shell::output(
        $str('deskclassheading'),
        $OUTPUT->render_from_template('local_oksigeniaayvurenda/desk_class', $data),
        $library,
        '',
        ['search' => false, 'styles' => ['clases']]
    );
    exit;
}
if (!classvisit::may($library, (int) $USER->id, $group)) {
    shell::refuse($str('deskclassnotyours', $group), $library);
}

$several = count($groups) > 1;
$data = [
    'choose' => false,
    'visit' => true,
    'group' => $group,
    'otherurl' => $several ? $url()->out(false) : '',
    'otherlabel' => $str('deskclassanother'),
    'donelabel' => $str('deskclassdone'),
    'scanlabel' => $str('deskclassscan'),
    'scanhint' => $str('deskclassscanhint'),
    'cameralabel' => $str('deskclasscamera'),
    'bringlabel' => $str('deskclassbring'),
    'bringhint' => $str('deskclassbringhint'),
    'classlabel' => $str('deskclassclass'),
];
$strings = [];
foreach (
    ['deskclassbringnone', 'deskclassbringlabel', 'deskclassback', 'deskclasstoday', 'deskclasstodaynone',
        'deskclasstooklabel', 'deskclasshaslabel', 'deskclassreturned', 'deskclasslent', 'deskclassundo', 'deskclassundone',
        'deskclasswho', 'deskclasscancel', 'deskclasshas', 'deskclassbrought', 'deskclassbackdone', 'deskclasstakes',
        'deskclasspass', 'deskclassfind', 'deskclassfindhint', 'deskclassfound', 'deskclassfoundnone', 'deskclassnonefree',
        'deskclassforce', 'deskclassfor', 'deskclassclose', 'deskclassnotclass', 'deskclasstapfirst', 'deskclassfailed',
        'deskclassdoneheading', 'deskclassdonelent', 'deskclassdonelentone', 'deskclassdoneback', 'deskclassdonebackone',
        'deskclassdonenone', 'deskclassagain', 'deskclassanother', 'deskclassdesk'] as $key
) {
    $strings[$key] = $str($key);
}
$tools = shell::readers_tools($library);
// The end says how the class's challenge goes, where it has one.
$challenge = \local_oksigeniaayvurenda\local\challenges::of((int) $library->entityid, $group);
shell::output($str('deskclassheading') . ': ' . $group, $OUTPUT->render_from_template(
    'local_oksigeniaayvurenda/desk_class',
    $data
), $library, '', [
    'search' => false,
    'scripts' => ['camera', 'deskclass'],
    'styles' => ['clases'],
    'config' => [
        'ajaxurl' => shell::service('desk_action'),
        'sesskey' => sesskey(),
        'strings' => $strings + $tools['strings'],
        'classvisit' => [
            'group' => $group,
            'children' => classvisit::children($library, $group),
            // The books children of this age take most, free now: with none, the panel shows only the field.
            'suggest' => \local_oksigeniaayvurenda\local\classboxes::suggest($library, $group),
            'suggestlabel' => $str('deskclasssuggest'),
            'otherurl' => $several ? $url()->out(false) : '',
            'deskurl' => $staff ? (new moodle_url('/local/oksigeniaayvurenda/desk.php', ['library' => $library->slug]))
                ->out(false) : '',
            'challenge' => $challenge ? $str('deskclasschallenge', \local_oksigeniaayvurenda\local\challenges::march($challenge))
                : '',
        ],
    ] + $tools['config'],
]);
