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
 * The shelf of a classroom library: a name and a cover lend a book; a lent cover brings it back.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_oksigeniaayvurenda\local\access;
use local_oksigeniaayvurenda\local\catalogue;
use local_oksigeniaayvurenda\local\desk;
use local_oksigeniaayvurenda\local\shelf;
use local_oksigeniaayvurenda\local\shell;
use local_oksigeniaayvurenda\local\zones;

require(__DIR__ . '/../../config.php');

$ref = \local_oksigeniaayvurenda\local\shell::library_ref();
$readerid = optional_param('reader', 0, PARAM_INT);
$view = optional_param('view', '', PARAM_ALPHA);
// Come from «Who is missing» in «My class»: the way back there, through every step of the page.
$back = optional_param('back', '', PARAM_LOCALURL);
require_login(null, false);
$library = catalogue::library($ref);
$context = access::context($library);
shell::require('local/oksigeniaayvurenda:view', $library);
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/oksigeniaayvurenda/shelf.php', ['library' => $ref]));

if (!$library) {
    shell::missing(get_string('nolibrary', 'local_oksigeniaayvurenda'));
}
// A pupil, or a teacher who is not this class's tutor, that got here by its address: a page of the library, not Moodle's.
if (!shelf::can_use($library, (int) $USER->id)) {
    shell::refuse(get_string('shelfnotyours', 'local_oksigeniaayvurenda'), $library);
}
$str = fn(string $key, $a = null) => get_string($key, 'local_oksigeniaayvurenda', $a);
$url = fn(array $params = []) => new moodle_url('/local/oksigeniaayvurenda/shelf.php', ['library' => $library->slug]
    + ($back !== '' ? ['back' => $back] : []) + $params);
$now = time();

if (data_submitted() && confirm_sesskey()) {
    $do = required_param('do', PARAM_ALPHA);
    $itemid = optional_param('item', 0, PARAM_INT);
    $params = [];
    if ($do === 'lend' && $readerid) {
        $loanid = shelf::lend($library, $itemid, $readerid, (int) $USER->id, $now);
        $params = $loanid ? ['done' => 'lent', 'loan' => $loanid] : ['done' => 'notlent'];
    } else if ($do === 'back') {
        $loanid = shelf::give_back($library, $itemid, (int) $USER->id, $now);
        $params = $loanid ? ['done' => 'back', 'loan' => $loanid] : [];
        $readerid = 0;
    } else if ($do === 'lotback') {
        $back = \local_oksigeniaayvurenda\local\lots::give_back(\local_oksigeniaayvurenda\local\lots::get(
            required_param('lot', PARAM_INT),
            $library
        ), $now);
        $params = ['done' => 'lotback', 'home' => $back['home'], 'pending' => count($back['pending'])];
    } else if ($do === 'note') {
        // What the child said of the book on bringing it back, as at the desk: it counts for the class's challenge.
        $loan = $DB->get_record('local_oksigeniaayvurenda_loan', ['id' => required_param('loan', PARAM_INT),
            'libraryid' => $library->id], '*', MUST_EXIST);
        (new desk($library, (int) $USER->id, $now))->note((int) $loan->id, optional_param('note', '', PARAM_ALPHA));
        $params = ['done' => 'back', 'loan' => $loan->id];
        $readerid = 0;
    } else if ($do === 'undo') {
        $loan = $DB->get_record('local_oksigeniaayvurenda_loan', ['id' => required_param('loan', PARAM_INT),
            'libraryid' => $library->id], '*', MUST_EXIST);
        (new desk($library, (int) $USER->id, $now))->undo((int) $loan->id, required_param('what', PARAM_ALPHA));
        $params = ['done' => 'undone'];
    }
    // The board asks without leaving the page (app/pizarra.js): what happened, as JSON.
    if (optional_param('json', 0, PARAM_BOOL)) {
        $answer = ['ok' => in_array($do, ['note', 'undo', 'lotback'], true) || !empty($params['loan']),
            'loan' => (int) ($params['loan'] ?? 0)];
        @header('Content-Type: application/json; charset=utf-8');
        echo json_encode($answer, JSON_UNESCAPED_UNICODE);
        exit;
    }
    // Back on the shelf, the page opens where it says so, with what the child thought of the book; else, at the books.
    // Lent to one who was missing in «My class»: what was lent, with the way back to the rest.
    $anchor = (in_array($do, ['back', 'note'], true) || ($do === 'lend' && $back !== '')) && !empty($params['loan'])
        ? 'ayv-done' : 'ayv-what';
    redirect(new moodle_url($url(($readerid ? ['reader' => $readerid] : []) + $params), null, $anchor));
}

$groups = shelf::groups($library);
$group = implode(', ', $groups);
$several = count($groups) > 1;
$nav = [['url' => (new moodle_url('/local/oksigeniaayvurenda/index.php', ['library' => $library->slug]))->out(false),
    'label' => $str('deskcatalogue')]];
if (has_capability('local/oksigeniaayvurenda:catalogue', $context)) {
    $nav[] = ['url' => (new moodle_url('/local/oksigeniaayvurenda/add.php', ['library' => $library->slug]))->out(false),
        'label' => $str('addnav')];
}

// On the board: the covers first, the faces of the class to take one, three faces to say how it was; nothing per child.
if ($view === 'board') {
    $children = shelf::children($library, $now);
    $faces = [];
    foreach ($children as $child) {
        $faces[$child['id']] = $child;
    }
    // Two children called the same: the first letter of the surname.
    $count = array_count_values(array_column($children, 'firstname'));
    $call = function (array $child) use ($count): string {
        $rest = trim(\core_text::substr($child['name'], \core_text::strlen($child['firstname'])));
        return $count[$child['firstname']] > 1 && $rest !== ''
            ? $child['firstname'] . ' ' . \core_text::substr($rest, 0, 1) . '.' : $child['firstname'];
    };
    $free = [];
    $lent = [];
    foreach (shelf::books($library) as $book) {
        if ($book['loanid']) {
            $face = $faces[$book['readerid']] ?? null;
            $lent[] = $book + ['reader' => $book['readerid'], 'label' => $str('shelfboardbackone'),
                'face' => $face ? ['photo' => $face['photo'], 'initial' => $face['initial']] : false];
        } else {
            $free[] = $book + ['label' => $str('shelfboardtakeone')];
        }
    }
    $data = [
        'heading' => $str('shelfboardheading', $group !== '' ? $group : format_string($library->name, true, ['escape' => false])),
        'tutorurl' => $url()->out(false), 'tutorlabel' => $str('shelfboardtutor'), 'fulllabel' => $str('shelfboardfull'),
        'action' => $url()->out(false), 'sesskey' => sesskey(), 'takelabel' => $str('shelfboardtakelabel'),
        'backlabel' => $str('shelfboardbacklabel'), 'free' => $free, 'hasfree' => (bool) $free,
        'nonefree' => $str('shelfboardnonefree'), 'lent' => $lent, 'haslent' => (bool) $lent,
    ];
    $herald = (\local_oksigeniaayvurenda\local\characters::of((int) $library->entityid)['herald']['sex'] ?? 'm') === 'f'
        ? 'herald-f' : 'herald-m';
    $boardvoices = [];
    foreach (['who', 'yours', 'how', 'first', 'loved', 'unfinished', 'more'] as $clip) {
        $folder = in_array($clip, ['loved', 'unfinished', 'more'], true) ? 'reader' : $herald;
        $spoken = \local_oksigeniaayvurenda\local\screens::spoken('pizarra/' . $folder . '/'
            . substr(current_language(), 0, 2) . '/' . $clip);
        if ($spoken !== null) {
            $boardvoices[$clip] = $spoken;
        }
    }
    $strings = [];
    foreach (
        ['shelfboardtakeone', 'shelfboardbackone', 'shelfboardnonefree', 'shelfboardbacklabel', 'shelfboardwho',
            'shelfboardyours', 'shelfboardnotme', 'shelfboardcancel', 'shelfboardfirst', 'shelfboardok', 'shelfboardhow',
            'shelfboardloved', 'shelfboardunfinished', 'shelfboardmore', 'shelfboardskip', 'shelfboardkeep',
            'shelfboardlisten'] as $key
    ) {
        $strings[$key] = $str($key);
    }
    shell::output($data['heading'], $OUTPUT->render_from_template(
        'local_oksigeniaayvurenda/shelf_board',
        $data
    ), $library, '', [
        'search' => false,
        'scripts' => ['pizarra'],
        'styles' => ['clases'],
        'config' => [
            'strings' => $strings,
            'board' => [
                'action' => $url()->out(false),
                'sesskey' => sesskey(),
                'children' => array_map(fn($child) => ['id' => $child['id'], 'firstname' => $child['firstname'],
                    'callname' => $call($child), 'photo' => $child['photo'], 'initial' => $child['initial']], $children),
                // The voices of the board: the centre's herald asks, a child answers. Where there are none in the
                // language, each screen shows its words.
                'voices' => $boardvoices,
            ],
        ],
    ]);
    exit;
}

if ($view === 'read') {
    $data = ['heading' => $str('shelfread'), 'group' => $group, 'children' => array_map(fn($c) => $c + ['showgroup' => $several,
        'hasbooks' => (bool) $c['books'], 'list' => implode(', ', $c['books'])], shelf::read($library, $now)),
        'none' => $str('shelfreadnone'), 'back' => $url()->out(false), 'backlabel' => $str('shelfbacktoit')];
    shell::output(
        $str('shelfread'),
        $OUTPUT->render_from_template('local_oksigeniaayvurenda/shelfread', $data),
        $library,
        '',
        ['search' => false, 'nav' => $nav]
    );
    exit;
}

$children = shelf::children($library, $now);
$chosen = null;
foreach ($children as $child) {
    if ($child['id'] === $readerid) {
        $chosen = $child;
    }
}
$done = optional_param('done', '', PARAM_ALPHA);
$notice = '';
$undo = null;
$notes = null;
if (in_array($done, ['lent', 'back'], true)) {
    $loan = $DB->get_record('local_oksigeniaayvurenda_loan', ['id' => optional_param('loan', 0, PARAM_INT),
        'libraryid' => $library->id]);
    if ($loan) {
        $title = $DB->get_field_sql('SELECT r.title FROM {local_oksigeniaayvurenda_item} i
            JOIN {local_oksigeniaayvurenda_record} r ON r.id = i.recordid WHERE i.id = ?', [$loan->itemid]);
        $who = (new desk($library, 0, $now))->reader((int) $loan->readerid)['name'];
        $notice = $str($done === 'lent' ? 'shelflent' : 'shelfreturned', (object) ['title' => $title, 'name' => $who]);
        $undo = ['loan' => (int) $loan->id, 'what' => $done === 'lent' ? 'lent' : 'returned'];
        // Back, what they thought of it: a touch, and another touch takes it away.
        if ($done === 'back' && $loan->timereturned) {
            $notes = ['loan' => (int) $loan->id, 'label' => $str('shelfnotes'), 'chips' => array_map(fn($note) => [
                'value' => $loan->returnnote === $note ? '' : $note,
                'label' => $str('note' . $note),
                'pressed' => $loan->returnnote === $note ? 'true' : 'false',
            ], desk::NOTES)];
        }
    }
} else if ($done === 'lotback') {
    $notice = \local_oksigeniaayvurenda\local\skins::say(
        (int) $library->entityid,
        'shelflotback',
        (object) ['home' => optional_param('home', 0, PARAM_INT),
        'pending' => optional_param(
            'pending',
            0,
            PARAM_INT
        )]
    );
} else if ($done === 'undone') {
    $notice = $str('shelfundone');
} else if ($done === 'notlent') {
    $notice = $str('shelfnotlent');
}
$date = fn(?int $time) => $time ? zones::date($time, 'strftimedateshort', $library) : '—';
$boxes = [];
// A box whose name already says it is a box («Box for 1º C», as «A box for each class» names them) goes without saying it
// twice.
$boxword = \core_text::strtolower((string) strtok(get_string('classboxesbox', 'local_oksigeniaayvurenda', ''), ' '));
foreach (\local_oksigeniaayvurenda\local\lots::of_library($library)['received'] as $box) {
    if ($box['lot']->status === 'out') {
        $named = $boxword !== '' && \core_text::strpos(\core_text::strtolower((string) $box['lot']->name), $boxword) === 0;
        $boxes[] = ['id' => (int) $box['lot']->id, 'line' => $str($named ? 'shelfboxnamed' : 'shelfbox', (object) [
            'name' => $box['lot']->name,
            'from' => format_string((string) $DB->get_field(
                'local_oksigeniaayvurenda_library',
                'name',
                ['id' => $box['lot']->libraryid]
            ), true, ['escape' => false]), 'due' => $date($box['lot']->timedue), 'copies' => $box['copies'],
            'lent' => $box['lent']])];
    }
}
// With several groups, the names go under each group.
$whogroups = [];
foreach ($children as $child) {
    $key = $several ? $child['group'] : '';
    $whogroups[$key] = $whogroups[$key] ?? ['label' => $key, 'names' => []];
    $whogroups[$key]['names'][] = $child + ['url' => $url(['reader' => $child['id']])->out(false) . '#ayv-what',
        'current' => $chosen !== null && $child['id'] === $chosen['id']];
}
$whogroups = array_values($whogroups);
$books = array_map(fn($b) => $b + ['lentlabel' => $b['lent'] !== '' ? $str('shelflentto', $b['lent']) : '',
    'canlend' => $b['lent'] === '' && $chosen !== null], shelf::books($library));
$data = [
    'heading' => $str('shelftitle', $group !== '' ? $group : format_string($library->name, true, ['escape' => false])),
    'notice' => $notice,
    'undo' => $undo,
    'notes' => $notes,
    'action' => $url($readerid ? ['reader' => $readerid] : [])->out(false),
    'sesskey' => sesskey(),
    // A name takes the page down to the books, which on a phone are below a whole class of names.
    'whogroups' => $whogroups,
    'haschildren' => (bool) $children,
    'books' => $books,
    'hasbooks' => (bool) $books,
    'hint' => $chosen ? $str('shelfchosen', $chosen['name']) : $str('shelfchoosefirst'),
    'nogroup' => $group === '' ? $str('shelfnogroup') : '',
    'nochildren' => $group !== '' && !$children ? $str('shelfnochildren', $group) : '',
    'empty' => $str('shelfempty'),
    'readurl' => $url(['view' => 'read'])->out(false),
    'boardurl' => $url(['view' => 'board'])->out(false),
    'boardlabel' => $str('shelfboardopen'),
    'boxes' => $boxes,
    // Come from «Who is missing» in «My class»: the way back there.
    'backurl' => $back,
    'backlabel' => $str('shelfbackmissing'),
];
foreach (['shelfwho', 'shelfwhat', 'shelfundo', 'shelfread', 'shelftapback', 'shelfboxback'] as $key) {
    $data[$key] = $str($key);
}
shell::output(
    $data['heading'],
    $OUTPUT->render_from_template('local_oksigeniaayvurenda/shelf', $data),
    $library,
    '',
    ['search' => false, 'nav' => $nav]
);
