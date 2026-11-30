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
use local_oksigeniaayvurenda\local\busy;
use local_oksigeniaayvurenda\local\catalogue;
use local_oksigeniaayvurenda\local\catalogued;
use local_oksigeniaayvurenda\local\cataloguer;
use local_oksigeniaayvurenda\local\covers;
use local_oksigeniaayvurenda\local\lookup;
use local_oksigeniaayvurenda\local\plan_full;
use local_oksigeniaayvurenda\local\screens;

/**
 * The questions of the screen that adds books (what the catalogues say of an ISBN or of some words, save, undo), and the
 * classes and subjects offered while they are typed in a record. Its answers come in many shapes, so they go back in JSON,
 * as core_courseformat_get_state gives the state of a course.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class add_action extends external_api {
    /** @var string[] What each action cannot go without. */
    private const NEEDS = [
        'lookup' => ['isbn'],
        'searchone' => ['source'],
        'undo' => ['recordid', 'itemids'],
    ];

    /**
     * The library, the action and what it needs; what an action does not use is left out. What a person typed comes as
     * it is and is cleaned as text here, as the screen always sent it.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        $typed = fn(string $what) => new external_value(PARAM_RAW, $what, VALUE_DEFAULT, '');
        $int = fn(string $what, int $default = 0) => new external_value(PARAM_INT, $what, VALUE_DEFAULT, $default);
        return new external_function_parameters([
            'library' => new external_value(PARAM_ALPHANUMEXT, 'The library, by its short name'),
            'action' => new external_value(PARAM_ALPHA, 'lookup, searchwhere, searchone, searchspell, pick, save, classes, '
                . 'subjects or undo'),
            'isbn' => $typed('The ISBN read or typed (lookup, save)'),
            'q' => $typed('The words typed (searchone, searchspell, classes, subjects)'),
            'source' => new external_value(PARAM_ALPHANUMEXT, 'The catalogue asked (searchone)', VALUE_DEFAULT, ''),
            'pick' => new external_value(PARAM_ALPHANUM, 'A book chosen from a search (pick, save)', VALUE_DEFAULT, ''),
            'target' => new external_value(
                PARAM_ALPHANUMEXT,
                'The library of the centre the copies go to (save)',
                VALUE_DEFAULT,
                ''
            ),
            'recordid' => $int('The record the copies are added to, or that is undone'),
            'title' => $typed('The title, as typed or corrected (save)'),
            'subtitle' => $typed('The subtitle (save)'),
            'year' => $typed('The year (save)'),
            'author' => $typed('The author (save)'),
            'publisher' => $typed('The publisher (save)'),
            'pages' => $int('The pages (save)'),
            'confirmnew' => new external_value(
                PARAM_BOOL,
                'It is another book, although one is called the same (save)',
                VALUE_DEFAULT,
                false
            ),
            'count' => $int('How many copies (save)', 1),
            'barcodes' => $typed('The codes of the copies, when they are read and not made (save)'),
            'callnumber1' => $typed('The first line of the spine (save)'),
            'callnumber2' => $typed('The second line of the spine (save)'),
            'callnumber3' => $typed('The third line of the spine (save)'),
            'locationid' => $int('Where the copies go (save)'),
            'itemtype' => new external_value(PARAM_ALPHANUMEXT, 'What kind of copy (save)', VALUE_DEFAULT, 'normal'),
            'itemids' => new external_value(PARAM_SEQUENCE, 'The copies that are undone (undo)', VALUE_DEFAULT, ''),
            'newrecord' => new external_value(PARAM_BOOL, 'The record was new and goes too (undo)', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Does it, for whoever may catalogue in that library.
     *
     * @param string $library
     * @param string $action
     * @param string $isbn
     * @param string $q
     * @param string $source
     * @param string $pick
     * @param string $target
     * @param int $recordid
     * @param string $title
     * @param string $subtitle
     * @param string $year
     * @param string $author
     * @param string $publisher
     * @param int $pages
     * @param bool $confirmnew
     * @param int $count
     * @param string $barcodes
     * @param string $callnumber1
     * @param string $callnumber2
     * @param string $callnumber3
     * @param int $locationid
     * @param string $itemtype
     * @param string $itemids
     * @param bool $newrecord
     * @return array The answer, in JSON.
     */
    public static function execute(
        string $library,
        string $action,
        string $isbn = '',
        string $q = '',
        string $source = '',
        string $pick = '',
        string $target = '',
        int $recordid = 0,
        string $title = '',
        string $subtitle = '',
        string $year = '',
        string $author = '',
        string $publisher = '',
        int $pages = 0,
        bool $confirmnew = false,
        int $count = 1,
        string $barcodes = '',
        string $callnumber1 = '',
        string $callnumber2 = '',
        string $callnumber3 = '',
        int $locationid = 0,
        string $itemtype = 'normal',
        string $itemids = '',
        bool $newrecord = false
    ): array {
        $args = self::validate_parameters(self::execute_parameters(), [
            'library' => $library,
            'action' => $action,
            'isbn' => $isbn,
            'q' => $q,
            'source' => $source,
            'pick' => $pick,
            'target' => $target,
            'recordid' => $recordid,
            'title' => $title,
            'subtitle' => $subtitle,
            'year' => $year,
            'author' => $author,
            'publisher' => $publisher,
            'pages' => $pages,
            'confirmnew' => $confirmnew,
            'count' => $count,
            'barcodes' => $barcodes,
            'callnumber1' => $callnumber1,
            'callnumber2' => $callnumber2,
            'callnumber3' => $callnumber3,
            'locationid' => $locationid,
            'itemtype' => $itemtype,
            'itemids' => $itemids,
            'newrecord' => $newrecord,
        ]);
        $where = catalogue::library($args['library']);
        if (!$where) {
            throw new \moodle_exception('nolibrary', 'local_oksigeniaayvurenda');
        }
        self::validate_context(access::context($where));
        access::require('local/oksigeniaayvurenda:catalogue', $where);
        foreach (self::NEEDS[$args['action']] ?? [] as $need) {
            if (empty($args[$need])) {
                throw new \invalid_parameter_exception($need . ' is needed for ' . $args['action']);
            }
        }
        // What a person typed, cleaned as text.
        foreach (
            ['isbn', 'q', 'title', 'subtitle', 'year', 'author', 'publisher', 'barcodes', 'callnumber1', 'callnumber2',
            'callnumber3'] as $field
        ) {
            $args[$field] = clean_param($args[$field], PARAM_TEXT);
        }
        \core_php_time_limit::raise(60);
        return ['json' => json_encode(self::answer($where, $args), JSON_UNESCAPED_UNICODE)];
    }

    /**
     * The answer of each action.
     *
     * @param \stdClass $library
     * @param array $args As validated.
     * @return array
     */
    private static function answer(\stdClass $library, array $args): array {
        $entityid = (int) $library->entityid;
        $str = fn(string $key, $a = null) => get_string($key, 'local_oksigeniaayvurenda', $a);
        switch ($args['action']) {
            case 'lookup':
                $found = lookup::isbn($entityid, $args['isbn']);
                if (!$found['valid']) {
                    return ['kind' => 'notisbn', 'isbn' => $found['isbn']];
                }
                return self::book(
                    $library,
                    $found['isbn'],
                    $found['description'] ?? ['record' => ['title' => ''], 'authorities' => []],
                    ['found' => $found['found'], 'source' => $found['sourcename'], 'tried' => $found['tried'],
                        'cover' => $found['cover']]
                );
            case 'searchwhere':
                // Which catalogues a search asks: the screen asks them itself, a few at a time, and shows how it goes.
                $where = lookup::word_sources($entityid);
                return ['kind' => 'where', 'sources' => $where, 'enough' => lookup::ENOUGH, 'most' => lookup::FOUND,
                    'tried' => $where ? self::join(array_column($where, 'name'), $str('addor')) : $str('practicecatalogue')];
            case 'searchone':
                return ['kind' => 'results', 'items' => array_map(fn($f) => [
                    'pick' => $f['pick'],
                    'same' => $f['same'],
                    'score' => $f['score'],
                    'source' => $f['source'],
                    'title' => $f['description']['record']['title'] . (!empty($f['description']['record']['subtitle'])
                        ? ': ' . $f['description']['record']['subtitle'] : ''),
                    'authors' => implode(' · ', $f['description']['authorities']['author'] ?? []),
                    'facts' => implode(' · ', array_filter([
                        $f['description']['authorities']['publisher'][0] ?? '',
                        $f['description']['record']['pubyear'] ?? '',
                        $f['description']['record']['isbn'] ?? '',
                    ])),
                ], lookup::words_in($entityid, $args['q'], $args['source']))];
            case 'searchspell':
                // Nothing found: what it may have been meant to say.
                return ['kind' => 'spelled', 'near' => lookup::spelled($entityid, $args['q'])];
            case 'pick':
                // One of them, or none (to write it by hand).
                $chosen = lookup::picked($args['pick']);
                $description = $chosen['description'] ?? ['record' => ['title' => ''], 'authorities' => []];
                return self::book(
                    $library,
                    (string) ($description['record']['isbn'] ?? ''),
                    $description,
                    ['found' => (bool) $chosen, 'source' => $chosen['source'] ?? '', 'tried' => [],
                        'cover' => !empty($description['record']['isbn'])
                            ? ($description['extra']['cover'] ?? \local_oksigeniaayvurenda\core\sources\openlibrary::cover_url(
                                (string) $description['record']['isbn']
                            )) : null]
                ) + ['pick' => $chosen ? $args['pick'] : ''];
            case 'save':
                return self::save($library, $args);
            case 'classes':
                // The class while it is typed: the numbers that fit a word, or those that start with a number.
                return ['kind' => 'classes', 'classes' => array_map(
                    fn($class) => $class + ['note' => $class['used']
                    ? $str($class['used'] === 1 ? 'classusedone' : 'classused', $class['used'])
                    : ($class['count'] ? $str($class['count'] === 1 ? 'classbooksone' : 'classbooks', $class['count']) : '')],
                    \local_oksigeniaayvurenda\local\classify::suggest($library, $args['q'])
                )];
            case 'subjects':
                // The subjects the centre uses that start like what is typed, the most used first.
                return ['kind' => 'subjects', 'subjects' => array_map(
                    fn($subject) => ['label' => $subject['label'],
                    'note' => $subject['count'] === 1 ? $str('subjectsbookone') : $str(
                        'subjectsbooks',
                        screens::number($subject['count'])
                    )],
                    \local_oksigeniaayvurenda\local\subjects::suggest($entityid, $args['q'])
                )];
            case 'undo':
                $itemids = array_filter(array_map('intval', explode(',', $args['itemids'])));
                $done = cataloguer::undo($entityid, $args['recordid'], $itemids, $args['newrecord']);
                $answer = ['kind' => $done ? 'undone' : 'kept', 'message' => $str($done ? 'addundone' : 'addcantundo'),
                    'today' => $str('catalogedtodaylink', screens::number(catalogued::today($library)))];
                if ($done) {
                    catalogue::purge($entityid);
                }
                return $answer;
            default:
                throw new \invalid_parameter_exception('Unknown action: ' . $args['action']);
        }
    }

    /**
     * The answer of the screen.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'json' => new external_value(PARAM_RAW, 'The answer, in JSON'),
        ]);
    }

    /**
     * Saves a book with its copies: as a catalogue described it, with what the person typed or corrected over it.
     *
     * @param \stdClass $library
     * @param array $args
     * @return array saved, similar (the same book typed twice, unless the person says it is another) or error.
     */
    private static function save(\stdClass $library, array $args): array {
        global $DB, $USER;
        $entityid = (int) $library->entityid;
        $str = fn(string $key, $a = null) => get_string($key, 'local_oksigeniaayvurenda', $a);
        $isbn = clean_param($args['isbn'], PARAM_ALPHANUMEXT);
        $chosen = lookup::picked($args['pick']);
        $target = catalogue::library($args['target'] !== '' ? $args['target'] : $library->slug);
        if (!$target || (int) $target->entityid !== $entityid) {
            throw new \moodle_exception('nolibrary', 'local_oksigeniaayvurenda');
        }
        $recordid = $args['recordid'];
        if ($chosen) {
            // Chosen from a search by words: as that catalogue described it.
            $description = $chosen['description'];
            $isbn = (string) ($description['record']['isbn'] ?? '');
            $found = ['valid' => $isbn !== '', 'isbn' => $isbn, 'sourcename' => $chosen['source']];
        } else {
            $found = $isbn !== '' ? lookup::isbn($entityid, $isbn) : ['valid' => false, 'isbn' => ''];
            $description = $found['description'] ?? ['record' => ['isbn' => $found['valid'] ? $found['isbn'] : null],
                'authorities' => [], 'extra' => []];
        }
        // What the person typed or corrected wins over what the catalogue said.
        foreach (['title' => 'title', 'subtitle' => 'subtitle', 'year' => 'pubyear'] as $param => $field) {
            $value = trim($args[$param]);
            if ($value !== '') {
                $description['record'][$field] = $value;
            }
        }
        if ($args['pages'] > 0) {
            $description['record']['extent'] = $args['pages'] . ' p.';
        }
        foreach (['author' => 'author', 'publisher' => 'publisher'] as $param => $kind) {
            $value = trim($args[$param]);
            if ($value !== '' && !in_array($value, $description['authorities'][$kind] ?? [], true)) {
                $description['authorities'][$kind] = array_merge([$value], $description['authorities'][$kind] ?? []);
            }
        }
        if (trim((string) ($description['record']['title'] ?? '')) === '') {
            throw new \moodle_exception('addnotitle', 'local_oksigeniaayvurenda');
        }
        // A new record whose title (and author) the centre already has: the same book typed twice, unless the person says
        // it is another. A book with an ISBN, only against records without one: those with it were found by it.
        $noisbn = trim((string) ($description['record']['isbn'] ?? '')) === '';
        if (!$recordid && !$args['confirmnew']) {
            $similar = cataloguer::similar(
                $entityid,
                (string) $description['record']['title'],
                (array) ($description['authorities']['author'] ?? []),
                !$noisbn
            );
            if ($similar) {
                return ['kind' => 'similar', 'records' => $similar, 'message' => $str(
                    $noisbn ? 'addsimilar' : 'addsimilarnoisbn',
                    $similar[0]['title'] . ($similar[0]['author'] !== '' ? ', ' . $similar[0]['author'] : '')
                )];
            }
        }
        try {
            $added = cataloguer::add($target, $description, [
                'count' => $args['count'],
                'barcodes' => preg_split('/[\s,;]+/', $args['barcodes']) ?: [],
                'callnumber1' => $args['callnumber1'],
                'callnumber2' => $args['callnumber2'],
                'callnumber3' => $args['callnumber3'],
                'locationid' => $args['locationid'],
                'itemtype' => $args['itemtype'],
            ], $recordid);
        } catch (\invalid_parameter_exception $e) {
            $taken = preg_replace('/^.*taken:/', '', $e->debuginfo ?? $e->getMessage());
            return ['error' => $str('addtaken', $taken)];
        } catch (plan_full | busy $e) {
            return ['error' => $e->getMessage()];
        }
        if ($found['valid'] && ($added['newrecord'] || covers::url($added['recordid']) === null)) {
            covers::adopt((int) $USER->id, $found['isbn'], $added['recordid'], (string) ($found['sourcename'] ?? 'Open Library'));
        }
        $count = count($added['barcodes']);
        $copies = $count === 1 ? $str('addcopiesone', $added['barcodes'][0])
            : $str('addcopiesmany', (object) ['count' => $count, 'codes' => implode(', ', $added['barcodes'])]);
        $title = $DB->get_field('local_oksigeniaayvurenda_record', 'title', ['id' => $added['recordid']]);
        $answer = $added + [
            'kind' => 'saved',
            'message' => $str('addsaved', (object) ['title' => $title, 'copies' => $copies]),
            'cover' => covers::url($added['recordid']),
            'url' => (new \moodle_url('/local/oksigeniaayvurenda/record.php', ['library' => $target->slug,
                'id' => $added['recordid']]))->out(false),
            // The count of «Catalogued today», which the page made when it opened.
            'today' => $str('catalogedtodaylink', screens::number(catalogued::today($library))),
        ];
        catalogue::purge($entityid);
        return $answer;
    }

    /**
     * Names in a sentence: «A, B y C».
     *
     * @param string[] $names
     * @param string $last The word before the last one, with its spaces.
     * @return string
     */
    private static function join(array $names, string $last): string {
        $tail = array_pop($names);
        return $names ? implode(', ', $names) . $last . $tail : (string) $tail;
    }

    /**
     * A book on the screen: what a catalogue said of it, whether the library has it already, its spine and its cover.
     *
     * @param \stdClass $library
     * @param string $isbn Empty when it has none.
     * @param array $description
     * @param array $how found, source, tried (names), cover (an address or null).
     * @return array
     */
    private static function book(\stdClass $library, string $isbn, array $description, array $how): array {
        global $USER;
        $entityid = (int) $library->entityid;
        $existing = $isbn !== '' ? cataloguer::existing($entityid, $isbn) : [];
        $record = $description['record'];
        $cover = null;
        if ($existing) {
            $cover = covers::url($existing[0]['id']);
        } else if ($isbn !== '') {
            $cover = covers::draft((int) $USER->id, $isbn, $how['cover']);
        }
        return [
            'kind' => 'book',
            'isbn' => $isbn,
            'found' => $how['found'],
            'source' => $how['source'],
            'tried' => self::join($how['tried'], get_string('addor', 'local_oksigeniaayvurenda')),
            'title' => $existing ? $existing[0]['title'] : $record['title'],
            'subtitle' => $record['subtitle'] ?? '',
            'authors' => $description['authorities']['author'] ?? [],
            'publisher' => $description['authorities']['publisher'][0] ?? '',
            'year' => $record['pubyear'] ?? '',
            'extent' => $record['extent'] ?? '',
            'existing' => $existing,
            'remark' => \local_oksigeniaayvurenda\local\memory::cataloguing(
                $entityid,
                (string) ($existing ? $existing[0]['title'] : ($record['title'] ?? '')),
                (array) ($description['authorities']['author'] ?? [])
            ),
            'spine' => cataloguer::spine($library, $description, $existing[0]['id'] ?? 0),
            'spinebefore' => (bool) $existing,
            'cover' => $cover,
        ];
    }
}
