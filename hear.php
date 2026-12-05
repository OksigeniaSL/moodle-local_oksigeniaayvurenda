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
 * «Leyó para los pequeños»: the page where a family hears what their reader read for the little ones, from the link they
 * were sent; and the book their child took home, read aloud, from the note of that afternoon. Without an account and
 * without Moodle around it: the cover, who read it, the player and the library. Its address carries a seal instead of a
 * session, and opens only that voice while it is published.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.RequireLogin.Missing -- The seal stands for the session a family does not have.
define('NO_MOODLE_COOKIES', true);

require(__DIR__ . '/../../config.php');

use local_oksigeniaayvurenda\local\digital;
use local_oksigeniaayvurenda\local\forlittle;
use local_oksigeniaayvurenda\local\listens;
use local_oksigeniaayvurenda\local\loanday;
use local_oksigeniaayvurenda\local\mail;
use local_oksigeniaayvurenda\local\voices;

$id = required_param('i', PARAM_INT);
$seal = required_param('s', PARAM_ALPHANUM);
$play = optional_param('play', 0, PARAM_BOOL);

$heard = forlittle::heard($id, $seal);
// Or the book a young reader took home, from the note of that afternoon: a reading of the library, not of their own.
$aloud = $heard ? null : loanday::heard($id, $seal);
$heard = $heard ?? $aloud;
if (!$heard) {
    http_response_code(404);
    die;
}
// A reading in parts is heard whole, one part after another: each part, sealed by the link of the reading, by its place.
$parts = voices::sequence($heard['voice'], fn($part) => ($aloud || !empty($part->forlittle)) && voices::may_share($part)
    && digital::file($part));
$parts = $parts ?: [$heard['voice']];
// A part heard for a while (app/escuchar.js): one more listen, never who.
$sent = data_submitted();
if ($sent && !empty($sent->heard)) {
    voices::heard($parts[min(max(0, (int) ($sent->p ?? 0)), count($parts) - 1)], 0);
    http_response_code(204);
    die;
}
if ($play) {
    $part = $parts[min(max(0, optional_param('p', 0, PARAM_INT)), count($parts) - 1)];
    @header('X-Content-Type-Options: nosniff');
    send_stored_file(digital::file($part), 0, 0, false, ['cacheability' => 'private']);
}
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/oksigeniaayvurenda/hear.php', ['i' => $id, 's' => $seal]));
$reader = $heard['reader'];
$user = $reader && $reader->userid ? \core_user::get_user((int) $reader->userid) : null;
$name = $reader ? (string) ($user->firstname ?? $reader->firstname) : '';
$title = format_string($heard['record']->title, true, ['escape' => false]);
// A book read aloud says who reads it only as its reader signed it; unsigned, the book itself leads the sentence.
$signed = $aloud ? trim(format_string((string) $heard['voice']->signature, true, ['escape' => false])) : '';
$library = format_string($heard['library']->name, true, ['escape' => false]);
$str = fn(string $key, $a = null) => get_string($key, 'local_oksigeniaayvurenda', $a);
$book = mail::book((int) $heard['record']->id, $title);
$app = fn(string $file) => (new moodle_url('/local/oksigeniaayvurenda/app/' . $file))->out(false);
@header('Content-Type: text/html; charset=utf-8');
@header('Cache-Control: private, no-store');
@header('X-Content-Type-Options: nosniff');
@header('Referrer-Policy: no-referrer');
@header('X-Robots-Tag: noindex, nofollow');
echo $OUTPUT->render_from_template('local_oksigeniaayvurenda/hear', [
    'lang' => str_replace('_', '-', current_language()),
    'title' => $aloud ? $str('hearbooktitle', $title) : $str('forlittlesubject', (object) ['child' => $name]),
    'ogdescription' => $str('familypageogdesc', $library),
    // The cover as the notices carry it, sealed: what a chat shows before the link is opened.
    'ogimage' => $book['cover'],
    'url' => $PAGE->url->out(false),
    'css' => $app('escuchar.css'),
    'listenscss' => $app('escuchas.css'),
    // How many have heard it, as an audience: a reading in parts, as many as its most heard part (everyone starts there).
    'listens' => listens::reading($parts, 'family') ?? false,
    'js' => $app('escuchar.js'),
    'emblem' => $app('emblema.svg'),
    'library' => $library,
    'cover' => $book['cover'],
    'coveralt' => $str('familypagecover', $title),
    'coverbg' => $book['coverbg'],
    'coverink' => $book['coverink'],
    'booktitle' => $title,
    'name' => $aloud ? ($signed !== '' ? $signed : '«' . $title . '»') : $name,
    'sentence' => $aloud ? ($signed !== '' ? $str('hearbooksigned', $title) : $str('hearbookunsigned'))
        : $str('familypagesentence', $title),
    'audio' => (new moodle_url('/local/oksigeniaayvurenda/hear.php', ['i' => $id, 's' => $seal, 'play' => 1]))->out(false),
    'heardurl' => (new moodle_url('/local/oksigeniaayvurenda/hear.php', ['i' => $id, 's' => $seal]))->out(false),
    // The rest of the reading, in order, for the page to go on by itself; and how many parts, said once.
    'parts' => implode(' ', array_map(fn($i) => (new moodle_url('/local/oksigeniaayvurenda/hear.php', ['i' => $id, 's' => $seal,
        'play' => 1, 'p' => $i]))->out(false), array_keys($parts))),
    'partsline' => count($parts) > 1 ? $str('familypageparts', count($parts)) : '',
    'play' => $str('familypageplay'),
    'pause' => $str('familypagepause'),
    'seek' => $str('familypageseek'),
    'share' => $str('familypagesend'),
    'sharetitle' => $aloud ? $str('hearbooktitle', $title) : $str('familypagesharetitle', (object) ['name' => $name,
        'title' => $title]),
    'sharetext' => $aloud ? $str('hearbooksharetext') : $str('familypagesharetext', $name),
    'copied' => $str('familypagecopied'),
    'foot' => $str($aloud ? 'hearbookfoot' : 'familypagefoot'),
    'footlink' => $str('familypagefootlink'),
]);
