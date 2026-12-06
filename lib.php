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
 * Moodle callbacks.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Serves the daily copies to the library staff, the covers to whoever sees the catalogue, and the covers of books being
 * added to whoever adds them.
 *
 * @param stdClass $course
 * @param stdClass $cm
 * @param context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool false when the file is not served.
 */
function local_oksigeniaayvurenda_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $USER;
    // The picture of a suggestion, from the common kit: only for whoever reads the suggestions of its scope.
    if ($context->contextlevel == CONTEXT_SYSTEM && $filearea === \local_oksigeniaayvurenda\local\proposals::AREA) {
        require_login();
        if (!\local_oksigeniaayvurenda\local\proposals::can_read_id((int) $USER->id, (int) $args[0])) {
            return false;
        }
        $itemid = (int) array_shift($args);
        $file = get_file_storage()->get_file($context->id, 'local_oksigeniaayvurenda', $filearea, $itemid, '/', array_pop($args));
        if (!$file || $file->is_directory()) {
            return false;
        }
        send_stored_file($file, 0, 0, $forcedownload, ['cacheability' => 'private'] + $options);
    }
    $areas = ['copies', 'filecopies', 'cover', 'coverdraft', 'digital', 'libraryimage', 'portrait', 'cardlogo', 'reviewdrawing',
        'reviewvoice'];
    if ($context->contextlevel != CONTEXT_SYSTEM || !in_array($filearea, $areas, true)) {
        return false;
    }
    $itemid = (int) array_shift($args);
    // Someone without an account gets only what an open public window shows, and its covers.
    $anyone = !isloggedin() || isguestuser();
    // Only what an open window shows may be kept by a shared cache (a proxy, a school's network); the rest, by the browser
    // that asked for it alone (seg-anon 10).
    $shown = false;
    if ($filearea === 'digital') {
        // A digital book or recording: only for whom it is, and downloaded only where its licence allows.
        global $DB;
        $item = $DB->get_record('local_oksigeniaayvurenda_digital', ['id' => $itemid]);
        if (!$item) {
            return false;
        }
        if (!$anyone || !\local_oksigeniaayvurenda\local\window::shows($item)) {
            require_login(null, false);
            if (
                !\local_oksigeniaayvurenda\local\digital::visible(
                    $item,
                    \local_oksigeniaayvurenda\local\digital::viewer((int) $item->entityid, (int) $USER->id)
                )
            ) {
                return false;
            }
        }
        $forcedownload = $forcedownload && \local_oksigeniaayvurenda\core\digital_rules::can_download(
            $item->licence,
            (bool) $item->download
        );
        // Shown in the page only what is read or played; anything else (older files, whatever got in) is downloaded.
        $inline = in_array($item->format, ['epub', 'pdf', 'audio', 'video'], true);
    } else if ($filearea === 'copies') {
        // The daily copies of a centre (the item is the centre), with everyone's addresses: for whoever manages it.
        require_login(null, false);
        \local_oksigeniaayvurenda\local\access::require('local/oksigeniaayvurenda:manage', $itemid);
        \local_oksigeniaayvurenda\event\copy_downloaded::fire($itemid, null, ['how' => 'page']);
    } else if ($filearea === 'filecopies') {
        // The copy of a centre's files: for whoever manages it.
        require_login(null, false);
        \local_oksigeniaayvurenda\local\access::require('local/oksigeniaayvurenda:manage', $itemid);
        \local_oksigeniaayvurenda\event\copy_downloaded::fire($itemid, null, ['how' => 'files']);
    } else if ($filearea === 'libraryimage' || $filearea === 'portrait') {
        // A library's own picture, or its characters' portraits (the item is the centre): for whoever sees the library,
        // and for anyone where its public window is open.
        global $DB;
        $library = $filearea === 'libraryimage' ? $DB->get_record('local_oksigeniaayvurenda_library', ['id' => $itemid])
            : null;
        $entityid = $library ? (int) $library->entityid : ($filearea === 'portrait' ? $itemid : 0);
        if (!$entityid) {
            return false;
        }
        // A portrait is the centre's: open to anyone where one of its libraries has its window open (the public visit).
        $open = false;
        if ($anyone) {
            $windows = $library ? [$library] : $DB->get_records('local_oksigeniaayvurenda_library', ['entityid' => $entityid]);
            foreach ($windows as $window) {
                $open = $open || !empty(\local_oksigeniaayvurenda\local\window::settings($window)['open']);
            }
        }
        if (!$open) {
            require_login(null, false);
            \local_oksigeniaayvurenda\local\access::require('local/oksigeniaayvurenda:view', $entityid);
        }
        $shown = $open;
        $forcedownload = false;
    } else if ($filearea === 'cardlogo') {
        // A centre's logo: for whoever prints its cards.
        require_login(null, false);
        \local_oksigeniaayvurenda\local\access::require('local/oksigeniaayvurenda:desk', $itemid);
        $forcedownload = false;
    } else if ($filearea === 'reviewdrawing') {
        // A reader's drawing about a book: published, for whoever sees the library; before, for its author and the staff.
        global $DB;
        require_login(null, false);
        $review = $DB->get_record('local_oksigeniaayvurenda_review', ['id' => $itemid]);
        if (!$review) {
            return false;
        }
        if ($review->status === 'published') {
            \local_oksigeniaayvurenda\local\access::require('local/oksigeniaayvurenda:view', (int) $review->entityid);
        } else if (
            !\local_oksigeniaayvurenda\local\access::can('local/oksigeniaayvurenda:desk', (int) $review->entityid) &&
            (int) $DB->get_field('local_oksigeniaayvurenda_reader', 'userid', ['id' => $review->readerid]) !== (int) $USER->id
        ) {
            return false;
        }
        $forcedownload = false;
    } else if ($filearea === 'reviewvoice') {
        // A reader's voice about a book: a voice is personal data, so only for whom it may be.
        global $DB;
        require_login(null, false);
        $review = $DB->get_record('local_oksigeniaayvurenda_review', ['id' => $itemid]);
        if (!$review || !\local_oksigeniaayvurenda\local\reviews::can_hear($review, (int) $USER->id)) {
            return false;
        }
        $forcedownload = false;
    } else if ($filearea === 'cover') {
        // A record's cover: for whoever sees its centre's library, and for anyone where an open window shows it.
        $shown = $anyone && \local_oksigeniaayvurenda\local\window::shows_record($itemid);
        if (!$shown) {
            global $DB;
            require_login(null, false);
            $entityid = (int) $DB->get_field('local_oksigeniaayvurenda_record', 'entityid', ['id' => $itemid]);
            if (!$entityid) {
                return false;
            }
            \local_oksigeniaayvurenda\local\access::require('local/oksigeniaayvurenda:view', $entityid);
        }
        $forcedownload = false;
    } else {
        // A cover being chosen, kept for its user only.
        require_login(null, false);
        \local_oksigeniaayvurenda\local\access::require('local/oksigeniaayvurenda:catalogue', null);
        if ($itemid !== (int) $USER->id) {
            return false;
        }
        $forcedownload = false;
    }
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'local_oksigeniaayvurenda', $filearea, $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    // Never markup in the site's origin: a digital item that is not a work that reads or plays, and any HTML, SVG or
    // XML that got in, always as a download.
    $mime = (string) $file->get_mimetype();
    if (
        ($filearea === 'digital' && empty($inline)) || str_contains($mime, 'html') || str_contains($mime, 'xml')
        || str_contains($mime, 'svg') || str_starts_with($mime, 'text/')
    ) {
        $forcedownload = true;
    }
    // What it is, as the library says, never guessed by the browser from what is inside (seg-salida 3).
    @header('X-Content-Type-Options: nosniff');
    send_stored_file(
        $file,
        in_array($filearea, ['cover', 'libraryimage', 'portrait'], true) ? WEEKSECS : 0,
        0,
        $forcedownload,
        ['cacheability' => $shown ? 'public' : 'private'] + $options
    );
}

/**
 * The look of the library a user reads at, for Oksigenia Aty to dress the app with where many libraries share one
 * site: the name of their centre, its colour, its picture and its line. Null for whoever is not a reader.
 *
 * @param int $userid
 * @return array|null name, library, colour (#rrggbb), picture (address or null), tagline, url.
 */
function local_oksigeniaayvurenda_oksigeniaaty_user_brand(int $userid): ?array {
    return \local_oksigeniaayvurenda\local\brand::of_user($userid);
}

/**
 * What a reader's home shows of the library in Oksigenia Aty: their books out and what is set aside for them, and the way
 * into the library. Nothing for whoever is not a reader.
 *
 * @param int $userid
 * @return array A list of cards, as Aty's homecards class describes them.
 */
function local_oksigeniaayvurenda_oksigeniaaty_home_cards(int $userid): array {
    return \local_oksigeniaayvurenda\local\mine::home_cards($userid);
}

/**
 * Whether someone may enter Oksigenia Aty, by the plans of their centres.
 *
 * @param int $userid
 * @return bool
 */
function local_oksigeniaayvurenda_oksigeniaaty_user_allowed(int $userid): bool {
    return \local_oksigeniaayvurenda\local\plans::app_allowed($userid);
}

/**
 * What a family sees in Oksigenia Aty of a child's library. Aty has checked that this adult is of this child's family;
 * checked here too, whatever the caller did, as the family record (Oksigenia Family) says.
 *
 * @param int $adultuserid
 * @param int $childuserid
 * @return array A list of cards, as Aty's homecards class describes them.
 */
function local_oksigeniaayvurenda_oksigeniaaty_child_cards(int $adultuserid, int $childuserid): array {
    if (!\local_oksigeniaayvurenda\output\mobile::is_family($adultuserid, $childuserid)) {
        return [];
    }
    return \local_oksigeniaayvurenda\local\mine::child_cards($childuserid);
}

/**
 * What the library posts in the organisation's channel through Oksigenia Marandu: a book it recommends and the big
 * numbers of its year. An empty array leaves to the site whether each goes after review (by default) or by itself.
 *
 * @return array[] The kinds of post, each with its options.
 */
function local_oksigeniaayvurenda_oksigeniamarandu_posts(): array {
    return ['book' => [], 'big_number' => []];
}

/**
 * The library's card in «Your work» (Oksigenia Tembiapo, block_oksigeniatembiapo): for whoever lends, keeps a library or
 * manages, its door, a line of numbers and what has to be solved; nothing for anyone else.
 *
 * @param int $userid
 * @return array A list of cards: key, title, url, status, alerts (text, url, level, count, due) and actions (label, url,
 *     count, level).
 */
function local_oksigeniaayvurenda_oksigenia_work(int $userid): array {
    return \local_oksigeniaayvurenda\local\work::cards($userid);
}

/**
 * «Readings» in a course's menu: for whoever can change the course, always (to make its list); for the rest, when the
 * course has some.
 *
 * @param navigation_node $navigation
 * @param stdClass $course
 * @param context $context
 */
function local_oksigeniaayvurenda_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context): void {
    global $DB;
    if ((int) $course->id === (int) SITEID) {
        return;
    }
    $list = \local_oksigeniaayvurenda\local\readings::of_course((int) $course->id);
    // A pupil of the course sees its readings even before the night makes them a reader (on a shared site, being in the
    // course is what they have), unless its library is still getting ready.
    $pupil = $list && is_enrolled($context, null, '', true) && !\local_oksigeniaayvurenda\local\access::closed(
        (int) $DB->get_field('local_oksigeniaayvurenda_library', 'entityid', ['id' => $list->libraryid])
    );
    // Nobody's course shows it while every library they could reach is still getting ready for its readers.
    if (!$pupil && !\local_oksigeniaayvurenda\local\access::sees_any()) {
        return;
    }
    if (has_capability('moodle/course:update', $context)) {
        if (!$list && !$DB->record_exists_select('local_oksigeniaayvurenda_library', 'kind <> :bank', ['bank' => 'bank'])) {
            return;
        }
    } else if (!$list || !$DB->record_exists('local_oksigeniaayvurenda_readingitem', ['listid' => $list->id])) {
        return;
    }
    $navigation->add(
        get_string('readingsnav', 'local_oksigeniaayvurenda'),
        new moodle_url('/local/oksigeniaayvurenda/readings.php', ['course' => $course->id]),
        navigation_node::TYPE_CUSTOM,
        null,
        'local_oksigeniaayvurenda_readings',
        new pix_icon('i/book', '')
    );
}

/**
 * The help of each named piece of the screens (data-oks-anchor), for «I don't understand something».
 *
 * @param string $ambito The scope of the page, as local_oksigeniaayvurenda_oks_ambito() gave it; '' if not known.
 * @return array[] By the name of the piece: titulo, texto and, if it has one, pasos.
 */
function local_oksigeniaayvurenda_oks_ayudas(string $ambito = ''): array {
    return \local_oksigeniaayvurenda\local\anchors::helps($ambito);
}

/**
 * The scope of a page for someone, so that what a centre pins, asks or proposes stays in that centre on a shared site.
 *
 * @param int $userid
 * @param string $pagina The address of the page.
 * @return string
 */
function local_oksigeniaayvurenda_oks_ambito(int $userid, string $pagina): string {
    return \local_oksigeniaayvurenda\local\anchors::scope($userid, $pagina);
}

/**
 * Who answers the doubts and reads the proposals of a scope: whoever manages the library of that centre.
 *
 * @param string $ambito
 * @return int[]
 */
function local_oksigeniaayvurenda_oks_personas(string $ambito): array {
    return \local_oksigeniaayvurenda\local\anchors::people($ambito);
}
