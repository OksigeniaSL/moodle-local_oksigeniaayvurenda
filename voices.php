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
 * Voices waiting for approval, the families' permissions, and how long the centre keeps voices.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_oksigeniaayvurenda\core\digital_rules;
use local_oksigeniaayvurenda\local\access;
use local_oksigeniaayvurenda\local\catalogue;
use local_oksigeniaayvurenda\local\desk;
use local_oksigeniaayvurenda\local\digital;
use local_oksigeniaayvurenda\local\gestures;
use local_oksigeniaayvurenda\local\shell;
use local_oksigeniaayvurenda\local\voices;

require(__DIR__ . '/../../config.php');

$ref = \local_oksigeniaayvurenda\local\shell::library_ref();
require_login(null, false);
$library = catalogue::library($ref);
$context = access::context($library);
shell::require('local/oksigeniaayvurenda:view', $library);
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/oksigeniaayvurenda/voices.php', ['library' => $ref] +
    (optional_param('help', 0, PARAM_BOOL) ? ['help' => 1] : [])));

if (!$library) {
    throw new moodle_exception('nolibrary', 'local_oksigeniaayvurenda');
}
$str = \local_oksigeniaayvurenda\local\skins::speaker($library ?? null);
$manage = has_capability('local/oksigeniaayvurenda:manage', $context);
$notice = '';
$set = optional_param('set', '', PARAM_ALPHA);
if ($manage && $set !== '' && data_submitted() && confirm_sesskey()) {
    // The settings, each gesture only what it changes; back to its card, which says it is kept.
    $settings = json_decode((string) $DB->get_field(
        'local_oksigeniaayvurenda_entity',
        'settings',
        ['id' => $library->entityid]
    ), true) ?: [];
    $keep = gestures::number('keepdays');
    if ($set === 'keep' && $keep !== null) {
        // 0 keeps voices until whoever recorded them deletes them.
        $settings['voicekeepdays'] = $keep <= 0 ? 0 : max(30, min(3650, $keep));
    }
    if ($set === 'hear') {
        $on = (array) ($settings['voicefamilyoptions'] ?? voices::FAMILYAUDIENCES);
        foreach (optional_param_array('option', [], PARAM_INT) as $option => $value) {
            $on = $value ? array_merge($on, [$option]) : array_diff($on, [$option]);
        }
        $settings['voicefamilyoptions'] = array_values(array_intersect(voices::FAMILYAUDIENCES, $on));
    }
    if ($set === 'text') {
        $settings['voicetext'] = trim(optional_param('voicetext', '', PARAM_TEXT));
    }
    $DB->set_field('local_oksigeniaayvurenda_entity', 'settings', json_encode($settings), ['id' => $library->entityid]);
    \local_oksigeniaayvurenda\event\voice_settings_changed::fire((int) $library->entityid);
    $anchor = ['keep' => 'ayv-nr-guardan', 'hear' => 'ayv-nr-oyen', 'text' => 'ayv-nr-texto'][$set] ?? 'ayv-nr-guardan';
    redirect(new moodle_url($PAGE->url, ['saved' => $anchor], $anchor));
}
if (data_submitted() && confirm_sesskey()) {
    $do = required_param('do', PARAM_ALPHA);
    $item = digital::get(required_param('item', PARAM_INT), $library);
    if ($item->kind !== 'voice' || !voices::can_approve($item, (int) $USER->id)) {
        shell::refuse(get_string('voicenotyours', 'local_oksigeniaayvurenda'), $library);
    }
    if (
        $do === 'approve' && !in_array(optional_param('reach', '', PARAM_ALPHA), voices::reach_steps($item, voices::invite_of(
            (int) $item->id
        )), true)
    ) {
        // Nothing is approved for nobody by not choosing: the button waits for a step, and so does this.
        $notice = $str('voicereachchoosefirst');
    } else if ($do === 'approve') {
        // One step of who hears it, each reaching everyone the one before reaches.
        $reach = optional_param('reach', '', PARAM_ALPHA);
        $invite = voices::invite_of((int) $item->id);
        $choices = ['licence' => optional_param('licence', 'rights', PARAM_ALPHANUMEXT),
            'audience' => voices::reach_audience($reach, $invite),
            'signature' => optional_param('signature', '', PARAM_TEXT)];
        // The new parts of one reading, all at once and with the same choices: those the card showed, never one that came
        // while it was being heard and nobody has heard.
        $together = [$item];
        $shown = array_map('intval', optional_param_array('parts', [], PARAM_INT));
        if (optional_param('all', 0, PARAM_BOOL) && $item->part !== null && $item->createdby && $shown) {
            $together = array_filter(
                voices::pending($library, (int) $USER->id),
                fn($v) => (int) $v->recordid === (int) $item->recordid && (int) $v->createdby === (int) $item->createdby
                    && $v->part !== null && in_array((int) $v->id, $shown, true)
            );
        }
        // A reading is heard as one: the parts approved before take what is chosen now.
        $together = array_merge($together, voices::reading_published($item));
        foreach ($together as $one) {
            voices::approve((int) $one->id, $library, $choices);
        }
        // What came of it, said: who hears it now, with a free licence or without.
        $item = digital::get((int) $item->id, $library);
        $notice = $str('voiceapprovednow') . ' ' . voices::reach_says(
            voices::reach_of(array_filter(explode(',', (string) $item->audience))),
            $item,
            $str,
            voices::reach_counts((int) $library->entityid, voices::class_of($item)),
            (int) $USER->id,
            'heard'
        ) . '.';
        if ($reach === 'public' && !digital_rules::can_be_public((string) $item->licence)) {
            $notice .= ' ' . $str('voicereachnotfree');
        }
    } else if ($do === 'reject') {
        voices::remove($item);
        $notice = $str('voicerejected');
    } else if ($do === 'permission' && $item->readerid) {
        voices::permission((int) $item->readerid, (bool) optional_param('given', 0, PARAM_BOOL), (int) $USER->id);
        $notice = $str('voicessaved');
    }
}
$desk = new desk($library, 0);
$pending = [];
// One reading already approved, to change who hears it: its parts in one card, without the rest.
$again = optional_param('reading', 0, PARAM_INT) ? digital::get(required_param('reading', PARAM_INT), $library) : null;
if ($again && ($again->kind !== 'voice' || $again->status !== 'published' || !voices::can_approve($again, (int) $USER->id))) {
    shell::refuse(get_string('voicenotyours', 'local_oksigeniaayvurenda'), $library);
}
$counted = [];
// The new parts of one person's reading of a book go in one card, in the book's order, approved together.
$cards = [];
foreach ($again ? [] : voices::pending($library, (int) $USER->id) as $item) {
    $key = $item->part !== null && $item->createdby ? 'r' . $item->createdby . '-' . $item->recordid : 'i' . $item->id;
    $cards[$key][] = $item;
}
if ($again) {
    $cards['again'] = array_merge([$again], voices::reading_published($again));
    $booktitle = (string) $DB->get_field('local_oksigeniaayvurenda_record', 'title', ['id' => $again->recordid]);
    foreach ($cards['again'] as $one) {
        $one->booktitle = $booktitle;
    }
}
foreach ($cards as $group) {
    usort($group, fn($a, $b) => [(int) $a->part, (int) $a->timecreated] <=> [(int) $b->part, (int) $b->timecreated]);
    $item = $group[0];
    $who = $item->readerid ? $desk->reader((int) $item->readerid) : ['name' => '', 'group' => '', 'type' => 'staff'];
    // Someone of the staff who recorded says so: never a voice without who read it.
    if (!$item->readerid && $item->createdby && ($by = core_user::get_user((int) $item->createdby))) {
        $who['name'] = $str('voicebystaff', fullname($by));
    }
    // A part read twice: the newest take replaces the other once approved, and the page says which is which.
    $takes = array_count_values(array_map(fn($v) => (string) $v->part, $group));
    $seen = [];
    $parts = [];
    foreach (array_reverse($group) as $v) {
        $twice = $v->part !== null && $takes[(string) $v->part] > 1;
        $newest = $twice && !isset($seen[(string) $v->part]);
        $seen[(string) $v->part] = true;
        $parts[] = ['partid' => (int) $v->id, 'parttitle' => voices::part_label($v), 'parturl' => digital::file_url($v),
            'parttake' => $twice ? $str($newest ? 'voicetakenewer' : 'voicetakeolder') : ''];
    }
    $parts = array_reverse($parts);
    // A family who recorded with a link chose who else may hear it: that is the most the approval gives.
    $invite = voices::invite_of((int) $item->id);
    $class = voices::class_of($item);
    if ($invite) {
        $who['name'] = $str('voicefamilyfrom', (string) $invite->name);
    }
    // Who hears it, as steps: what the parts approved before have, or what the family chose; a grown-up's voice, the
    // whole centre; a student's, their class.
    $steps = voices::reach_steps($item, $invite);
    $share = $steps !== ['none'];
    $classkey = $class ? $class['yearid'] . '/' . $class['group'] : '';
    $counted[$classkey] = $counted[$classkey] ?? voices::reach_counts((int) $library->entityid, $class);
    // Without the family's permission the steps are still there to see, shut but for the first: what it would reach.
    $shown = $share || $invite ? $steps : array_values(array_diff(array_keys(voices::REACH), $class ? [] : ['class']));
    $before = $again ? array_slice($group, 1) : voices::reading_published($item);
    $now = $again ? $again : ($before[0] ?? null);
    $chosen = $invite ? array_values(array_filter(explode(',', (string) $invite->audience))) : [];
    // A reading approved for the first time has no step chosen: whoever approves chooses one, and the button waits.
    $default = match (true) {
        !$share => 'none',
        $now !== null => voices::reach_of(array_filter(explode(',', (string) $now->audience))),
        default => '',
    };
    if ($default !== '' && !in_array($default, $steps, true)) {
        $default = 'none';
    }
    // Whoever recorded it, by name: whoever approves is someone else, and «you» would point at them.
    $byuser = $item->createdby ? core_user::get_user((int) $item->createdby) : null;
    $recorder = $invite ? (string) $invite->name : ($item->readerid ? (string) ($desk->reader((int) $item->readerid)['name'] ?? '')
        : ($byuser ? fullname($byuser) : ''));
    $when = $again ? 'voicewhensave' : 'voicewhenapprove';
    $will = fn(string $step) => $str($when, voices::reach_says(
        $step,
        $item,
        $str,
        $counted[$classkey],
        (int) $USER->id,
        'will',
        $recorder
    ));
    $licence = $now ? (string) $now->licence : 'rights';
    $pending[] = [
        'id' => (int) $item->id,
        'book' => $item->booktitle,
        'title' => voices::part_label($item),
        'who' => trim($who['name'] . ($who['group'] !== '' ? ' (' . $who['group'] . ')' : '')),
        'url' => digital::file_url($item),
        'share' => $share,
        'steps' => array_map(fn($step) => [
            'step' => $step,
            'label' => $str('voicereach' . $step),
            'says' => voices::reach_says($step, $item, $str, $counted[$classkey], (int) $USER->id, '', $recorder),
            'checked' => $step === $default,
            'shut' => !in_array($step, $steps, true),
            'free' => $step === 'public',
            // What the line over the button will say with this step; anyone with someone else's rights, the families.
            'will' => $will($step),
            'willrights' => $step === 'public' ? $will('families') : '',
        ], $shown),
        'will' => $default === '' ? '' : ($default === 'public' && !digital_rules::can_be_public($licence)
            ? $will('families') : $will($default)),
        // What is chosen now goes to the parts approved before too.
        'whole' => !$again && $before ? $str(count($before) === 1 ? 'voicereachwholeone' : 'voicereachwhole', count($before)) : '',
        'again' => (bool) $again,
        'minor' => $item->readerid && $who['type'] === 'student',
        'permission' => $item->readerid ? voices::has_permission((int) $item->readerid) : false,
        // A voice is heard, not read: its own words for someone else's rights.
        // Four words a teacher knows first; the sigla of each free licence with conditions, folded under them.
        // Only for anyone to hear it: what is read has to be free, and three words a teacher knows come first, with the
        // sigla of each free licence with conditions folded under them.
        'licences' => array_map(fn($l) => ['value' => $l, 'label' => $str(match ($l) {
            'cc-by' => 'licencefree',
            default => 'licence' . str_replace('-', '', $l),
        }), 'selected' => $l === $licence], ['pd', 'cc-by', 'own']),
        'licencesother' => array_map(
            fn($l) => ['value' => $l, 'label' => $str('licence' . str_replace('-', '', $l)), 'selected' => $l === $licence],
            array_values(array_diff(digital_rules::LICENCES, ['pd', 'cc-by', 'own', 'rights']))
        ),
        'otheropen' => !in_array($licence, ['pd', 'cc-by', 'own', 'rights'], true),
        'privatehint' => $str($invite ? 'voicefamilyprivate' : 'voiceprivatehint'),
        // The signature is read here first: it shows only once approved, as it is left here.
        'signature' => (string) $item->signature,
        // Whom what is approved reaches: the little ones, and their family.
        'marks' => $item->forlittle ? ['bud' => \local_oksigeniaayvurenda\local\screens::art('carne/flor/capullo'),
            'little' => $str('voicemarklittle'), 'family' => $item->tellfamily ? $str('voicemarkfamily') : ''] : null,
        'hasparts' => count($group) > 1,
        'parts' => count($group) > 1 ? $parts : [],
        // What stays once approved: the parts, not the takes.
        'approvelabel' => $again ? $str('voicereachsave') : (count($group) > 1 ? $str('voiceapproveparts', count($takes))
            : $str('voiceapprove')),
    ];
    if (count($group) > 1) {
        $pending[count($pending) - 1]['title'] = $str($again ? 'voicereadingall' : 'voicereadingnew', count($group));
    }
}
$settings = json_decode(
    (string) $DB->get_field('local_oksigeniaayvurenda_entity', 'settings', ['id' => $library->entityid]),
    true
) ?: [];
$data = [
    'heading' => $str('voicestitle'),
    'intro' => $str('voicesintro'),
    'notice' => $notice,
    'action' => $PAGE->url->out(false),
    'sesskey' => sesskey(),
    'pending' => $pending,
    'haspending' => (bool) $pending,
    // Changing who hears one reading: that card alone, without the centre's settings under it.
    'manage' => $manage && !$again,
    'infourl' => (new moodle_url('/local/oksigeniaayvurenda/voicesinfo.php', ['library' => $library->slug]))->out(false),
];
// Nothing to listen to: the memory says so.
$data['quiet'] = !$pending ? \local_oksigeniaayvurenda\local\characters::say(
    (int) $library->entityid,
    'memory',
    'voicesquiet',
    [],
    'lee'
) : null;
// The settings in sight, for whoever manages: three cards, each gesture kept at once.
$saved = optional_param('saved', '', PARAM_ALPHANUMEXT);
$entityid = (int) $library->entityid;
$keepdays = voices::keepdays($entityid);
$years = max(1, (int) round($keepdays / 365));
$keepword = $keepdays === 0 ? '' : (in_array($keepdays, [365, 730, 1095, 1825], true)
    ? \core_text::strtolower($str('voiceskeep' . $keepdays)) : $str('voiceskeepdaysn', $keepdays));
$form = 'ayv-nr-guardan-f';
$keepgroups = [gestures::group('', [], [gestures::light(
    $form,
    'keepdays',
    $keepdays === 0 ? voices::KEEPDAYS : 0,
    $keepdays === 0,
    $str('voiceskeeplight')
)], [])];
if ($keepdays !== 0) {
    array_unshift($keepgroups, gestures::group('', [gestures::step(
        $form,
        'keepdays',
        $str('voiceskeepdays'),
        $keepdays,
        365,
        3650,
        365,
        (string) $years,
        $str($years === 1 ? 'voicesunityear' : 'voicesunityears'),
        $str
    )], [], []));
}
$on = (array) ($settings['voicefamilyoptions'] ?? voices::FAMILYAUDIENCES);
$upper = fn(string $text) => \core_text::strtoupper(\core_text::substr($text, 0, 1)) . \core_text::substr($text, 1);
$offered = \local_oksigeniaayvurenda\local\skins::no_classes($entityid)
    ? array_diff(voices::FAMILYAUDIENCES, ['class']) : voices::FAMILYAUDIENCES;
$owntext = trim((string) ($settings['voicetext'] ?? ''));
$data['savedword'] = $str('hiwsaved');
$data['settings'] = !$manage ? [] : [
    gestures::card('ayv-nr-guardan', 'keep', $str('voiceskeeptitle'), $keepdays === 0 ? $str('voiceskeepsaysforever')
        : $str('voiceskeepsays', $keepword), $saved === 'ayv-nr-guardan', $keepgroups),
    gestures::card(
        'ayv-nr-oyen',
        'hear',
        $str('voiceshear'),
        $str('voiceshearsays'),
        $saved === 'ayv-nr-oyen',
        [gestures::group(
            '',
            [],
            array_map(
                fn($option) => gestures::lamp(
                    'ayv-nr-oyen-f',
                    'option[' . $option . ']',
                    in_array($option, $on, true),
                    $upper($str('voicefamilyshort' . $option))
                ),
                array_values($offered)
            ),
            []
        )]
    ),
    gestures::card(
        'ayv-nr-texto',
        'text',
        $str('voicestextcard'),
        $str($owntext !== '' ? 'voicestextown' : 'voicestextnone'),
        $saved === 'ayv-nr-texto',
        [],
        [
            'text' => ['summary' => $str($owntext !== '' ? 'voicestextchange' : 'voicestextadd'), 'open' => false,
                'label' => $str('voicestext'), 'name' => 'voicetext', 'value' => $owntext, 'hint' => $str('voicestextblank'),
                'save' => $str('voicessave')],
            'link' => ['lead' => $str('voicestextsee'), 'url' => $data['infourl'], 'label' => $str('voiceinfo')],
        ]
    ),
];
foreach (
    ['voicesnone', 'voiceapprove', 'voicereject', 'voicelicence', 'voicelicenceother', 'voicereach', 'voicereachfree',
        'voicereachrights', 'voicereachchoose',
        'voicepermissiongive', 'voicepermissiontake', 'voicepermissionhas', 'voicepermissionnot', 'voicessettings',
        'voiceskeepdays', 'voicestext', 'voicestexthint', 'voicessave', 'voiceinfo', 'voicesignaturereview',
        'voicesignaturereviewhint', 'voicesfamilyoptions', 'holdschange', 'offsiteclose'] as $key
) {
    $data[$key] = $str($key);
}
shell::output(
    $str('voicestitle'),
    $OUTPUT->render_from_template('local_oksigeniaayvurenda/voices', $data),
    $library,
    '',
    ['search' => false, 'nav' => optional_param('help', 0, PARAM_BOOL) ? [] : [
        ['url' => (new moodle_url('/local/oksigeniaayvurenda/help.php', ['library' => $library->slug, 'piece' => 'voices']))
            ->out(false), 'label' => $str('helpnav')],
    ]]
);
