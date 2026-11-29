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
 * The daily copy of a library.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_oksigeniaayvurenda\local;

use local_oksigeniaayvurenda\core\export\dublincore;
use local_oksigeniaayvurenda\core\export\ris;
use local_oksigeniaayvurenda\core\marc\encoder;
use local_oksigeniaayvurenda\core\marc\iso2709;
use local_oksigeniaayvurenda\core\marc\marcxml;
use local_oksigeniaayvurenda\core\spreadsheet;

/**
 * Every day, everything an entity's libraries hold, in open formats (CSV in a zip, with a note of what each file is,
 * and the catalogue in MARC21, which any library program imports),
 * kept in the site for the library staff to download with one tap. It does not depend on Moodle's own backups, which
 * only the site administrator sees: when a service goes down, the library has yesterday's copy at hand. The last seven
 * are kept.
 */
final class copies {
    /** @var string Prefix of the plugin tables. */
    private const T = 'local_oksigeniaayvurenda_';

    /** @var int Copies kept for each entity. */
    public const KEEP = 7;

    /** @var int How many copies made by hand are kept, apart: they never push out the nightly ones. */
    public const KEEPHAND = 2;

    /** @var string The end of the name of a copy made by hand. */
    private const HAND = '-a-mano';

    /** @var string[] Tables of an entity, and how to find its rows. Every table of the plugin is here or in LEFT_OUT. */
    public const TABLES = [
        'entity' => 'id = :entityid',
        'library' => 'entityid = :entityid',
        'year' => 'entityid = :entityid',
        'authority' => 'entityid = :entityid',
        'record' => 'entityid = :entityid',
        'recauth' => 'recordid IN (SELECT id FROM {local_oksigeniaayvurenda_record} WHERE entityid = :entityid)',
        'item' => 'entityid = :entityid',
        'reader' => 'entityid = :entityid',
        'member' => 'readerid IN (SELECT id FROM {local_oksigeniaayvurenda_reader} WHERE entityid = :entityid)',
        'keepsake' => 'readerid IN (SELECT id FROM {local_oksigeniaayvurenda_reader} WHERE entityid = :entityid)',
        // The hidden books found in the visit, which give the seal of the card, as what a reader won.
        'find' => 'entityid = :entityid',
        // The blind dates: the library's wrapped books with their clues, and who took each home.
        'blind' => 'entityid = :entityid',
        // The booklets for the families, so that a centre restored does not send them again.
        'booklet' => 'entityid = :entityid',
        'quest' => 'libraryid IN (SELECT id FROM {local_oksigeniaayvurenda_library} WHERE entityid = :entityid)',
        'activity' => 'libraryid IN (SELECT id FROM {local_oksigeniaayvurenda_library} WHERE entityid = :entityid)',
        'questreader' => 'readerid IN (SELECT id FROM {local_oksigeniaayvurenda_reader} WHERE entityid = :entityid)',
        'loan' => 'libraryid IN (SELECT id FROM {local_oksigeniaayvurenda_library} WHERE entityid = :entityid)',
        'hold' => 'libraryid IN (SELECT id FROM {local_oksigeniaayvurenda_library} WHERE entityid = :entityid)',
        'stocktake' => 'libraryid IN (SELECT id FROM {local_oksigeniaayvurenda_library} WHERE entityid = :entityid)',
        // Voices never leave the site: not even who recorded what goes into the copy.
        'digital' => "entityid = :entityid AND kind <> 'voice'",
        'lot' => 'libraryid IN (SELECT id FROM {local_oksigeniaayvurenda_library} WHERE entityid = :entityid)',
        'lotitem' => 'lotid IN (SELECT t.id FROM {local_oksigeniaayvurenda_lot} t
            JOIN {local_oksigeniaayvurenda_library} l ON l.id = t.libraryid WHERE l.entityid = :entityid)',
        'withdrawal' => 'libraryid IN (SELECT id FROM {local_oksigeniaayvurenda_library} WHERE entityid = :entityid)',
        'withdrawn' => 'withdrawalid IN (SELECT w.id FROM {local_oksigeniaayvurenda_withdrawal} w
            JOIN {local_oksigeniaayvurenda_library} l ON l.id = w.libraryid WHERE l.entityid = :entityid)',
        'stockread' => 'stocktakeid IN (SELECT s.id FROM {local_oksigeniaayvurenda_stocktake} s
            JOIN {local_oksigeniaayvurenda_library} l ON l.id = s.libraryid WHERE l.entityid = :entityid)',
        'rule' => 'libraryid IN (SELECT id FROM {local_oksigeniaayvurenda_library} WHERE entityid = :entityid)',
        'challenge' => 'yearid IN (SELECT id FROM {local_oksigeniaayvurenda_year} WHERE entityid = :entityid)',
        'review' => 'entityid = :entityid',
        'wish' => 'entityid = :entityid',
        'ill' => 'libraryid IN (SELECT id FROM {local_oksigeniaayvurenda_library} WHERE entityid = :entityid)',
        'purchaseorder' => 'libraryid IN (SELECT id FROM {local_oksigeniaayvurenda_library} WHERE entityid = :entityid)',
        'purchase' => 'libraryid IN (SELECT id FROM {local_oksigeniaayvurenda_library} WHERE entityid = :entityid)',
        'purchasewho' => 'purchaseid IN (SELECT p.id FROM {local_oksigeniaayvurenda_purchase} p
            JOIN {local_oksigeniaayvurenda_library} l ON l.id = p.libraryid WHERE l.entityid = :entityid)',
        'budget' => 'libraryid IN (SELECT id FROM {local_oksigeniaayvurenda_library} WHERE entityid = :entityid)',
        'sanction' => 'entityid = :entityid',
        'formatask' => 'entityid = :entityid',
        'roomread' => 'libraryid IN (SELECT id FROM {local_oksigeniaayvurenda_library} WHERE entityid = :entityid)',
        'bankset' => 'libraryid IN (SELECT id FROM {local_oksigeniaayvurenda_library} WHERE entityid = :entityid)',
        'banktitle' => 'setid IN (SELECT s.id FROM {local_oksigeniaayvurenda_bankset} s
            JOIN {local_oksigeniaayvurenda_library} l ON l.id = s.libraryid WHERE l.entityid = :entityid)',
        'tutor' => 'yearid IN (SELECT id FROM {local_oksigeniaayvurenda_year} WHERE entityid = :entityid)',
        'source' => 'entityid = :entityid',
        // The readings of the courses and what hangs from them: years of work of whoever teaches.
        'readinglist' => 'libraryid IN (SELECT id FROM {local_oksigeniaayvurenda_library} WHERE entityid = :entityid)',
        'readingitem' => 'listid IN (SELECT r.id FROM {local_oksigeniaayvurenda_readinglist} r
            JOIN {local_oksigeniaayvurenda_library} l ON l.id = r.libraryid WHERE l.entityid = :entityid)',
        'reserve' => 'libraryid IN (SELECT id FROM {local_oksigeniaayvurenda_library} WHERE entityid = :entityid)',
        'fragment' => "digitalid IN (SELECT id FROM {local_oksigeniaayvurenda_digital} WHERE entityid = :entityid
            AND kind <> 'voice')",
        'keeper' => 'libraryid IN (SELECT id FROM {local_oksigeniaayvurenda_library} WHERE entityid = :entityid)',
        'ltiplatform' => 'entityid = :entityid',
        'lticontext' => 'platformid IN (SELECT id FROM {local_oksigeniaayvurenda_ltiplatform} WHERE entityid = :entityid)',
    ];

    /** @var string[] The tables a copy leaves out on purpose, and why. */
    public const LEFT_OUT = [
        'voiceconsent' => 'voices never leave the site, nor who may record',
        'voiceinvite' => 'voices never leave the site, nor who was asked to record',
        'selfpost' => 'the key of a self-loan station opens it without an account',
        'relay' => 'a phone paired with a desk for a few minutes',
        'digitalread' => 'where each person goes in a digital book, by Moodle account',
        'mailstop' => 'the «no more mail» of an adult without an account is a hash of an address, kept by the site that sent',
        'move' => 'what is needed to undo a move of copies for a while, not the places they are in now',
        'proposal' => 'suggestions about the tool, with pictures of screens, belong to whoever looks after the site',
        'note' => 'notes pinned on the screens are the site\'s, kept by scope, not data of the library',
        'help' => 'the help a piece got from an answer, and its counts, is the site\'s',
    ];

    /**
     * Makes a copy of an entity: the night's, of which the last seven are kept, or one by hand, of which the last two are
     * kept apart, so that a few clicks in a day do not push the nightly ones out.
     *
     * @param int $entityid
     * @param int|null $now
     * @param bool $byhand
     * @return \stored_file
     */
    public static function make(int $entityid, ?int $now = null, bool $byhand = false): \stored_file {
        global $DB, $CFG;
        $now = $now ?? time();
        $dir = make_request_directory();
        $zip = new \ZipArchive();
        $zippath = $dir . '/copy.zip';
        $zip->open($zippath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $counts = [];
        foreach (self::TABLES as $table => $where) {
            $path = $dir . '/' . $table . '.csv';
            $handle = fopen($path, 'w');
            // A byte-order mark so that spreadsheets open accents right.
            fwrite($handle, "\xEF\xBB\xBF");
            $columns = array_keys($DB->get_columns(self::T . $table));
            fputcsv($handle, $columns, ',', '"', '');
            $rows = $DB->get_recordset_select(self::T . $table, $where, ['entityid' => $entityid], 'id');
            $count = 0;
            foreach ($rows as $row) {
                if ($table === 'entity') {
                    $row->settings = self::shareable((string) $row->settings);
                }
                fputcsv($handle, array_map(fn($c) => $row->$c, $columns), ',', '"', '');
                $count++;
            }
            $rows->close();
            fclose($handle);
            $zip->addFile($path, $table . '.csv');
            $counts[$table] = $count;
        }
        $entity = $DB->get_record(self::T . 'entity', ['id' => $entityid], '*', MUST_EXIST);
        $counts['marc'] = self::marc($entityid, format_string($entity->name, true, ['escape' => false]), $dir);
        $zip->addFile($dir . '/catalogo.mrc', 'catalogo.mrc');
        $zip->addFile($dir . '/catalogo.xml', 'catalogo.xml');
        $zip->addFile($dir . '/catalogo-dc.xml', 'catalogo-dc.xml');
        $zip->addFile($dir . '/catalogo.ris', 'catalogo.ris');
        // To go to Koha, the free program: it only makes copies from its 952, and has its own lists of people and loans.
        $counts += self::koha($entityid, $dir);
        $zip->addFile($dir . '/koha-catalogo.mrc', 'koha/catalogo.mrc');
        $zip->addFile($dir . '/koha-lectores.csv', 'koha/lectores.csv');
        $zip->addFile($dir . '/koha-prestamos.koc', 'koha/prestamos.koc');
        // The names of every reader with an account, also those who left: the library keeps them in the account only,
        // and a recovered copy would bring them back nameless.
        $counts['accounts'] = self::accounts($entityid, $dir . '/cuentas.csv');
        $zip->addFile($dir . '/cuentas.csv', 'cuentas.csv');
        $zip->addFromString('koha/LEEME.txt', get_string('copykoha', 'local_oksigeniaayvurenda'));
        $zip->addFromString('LEEME.txt', get_string('copyreadme', 'local_oksigeniaayvurenda', (object) [
            'entity' => format_string($entity->name, true, ['escape' => false]),
            'date' => userdate($now, get_string('strftimedatetime', 'langconfig')),
            'counts' => json_encode($counts, JSON_PRETTY_PRINT),
            'release' => \core_plugin_manager::instance()->get_plugin_info('local_oksigeniaayvurenda')->release,
        ]));
        $zip->close();

        $fs = get_file_storage();
        $context = \context_system::instance();
        $filename = 'ayvurenda-' . $entityid . '-' . date('Ymd-His', $now) . ($byhand ? self::HAND : '') . '.zip';
        // Two copies in the same second (the task and the button at once): the newer one takes the name.
        $same = $fs->get_file($context->id, 'local_oksigeniaayvurenda', 'copies', $entityid, '/', $filename);
        if ($same) {
            $same->delete();
        }
        $file = $fs->create_file_from_pathname([
            'contextid' => $context->id,
            'component' => 'local_oksigeniaayvurenda',
            'filearea' => 'copies',
            'itemid' => $entityid,
            'filepath' => '/',
            'filename' => $filename,
            'timecreated' => $now,
            'timemodified' => $now,
        ], $zippath);
        $kind = array_values(array_filter(self::list($entityid), fn($f) => self::by_hand($f) === $byhand));
        foreach (array_slice($kind, $byhand ? self::KEEPHAND : self::KEEP) as $old) {
            $old->delete();
        }
        return $file;
    }

    /**
     * Whether a copy was made by hand.
     *
     * @param \stored_file $file
     * @return bool
     */
    public static function by_hand(\stored_file $file): bool {
        return str_ends_with($file->get_filename(), self::HAND . '.zip');
    }

    /**
     * A centre's settings without where its copies go or how its connectors enter: a copy does not need them to come back.
     *
     * @param string $settings
     * @return string
     */
    private static function shareable(string $settings): string {
        $all = json_decode($settings, true) ?: [];
        foreach (['offsite', 'cifra', 'onerosterapi', 'ltiregister'] as $name) {
            unset($all[$name]);
        }
        return (string) json_encode($all);
    }

    /**
     * The catalogue in MARC21, as ISO 2709 (catalogo.mrc) and MARCXML (catalogo.xml), and also in Dublin Core
     * (catalogo-dc.xml) and RIS (catalogo.ris), a few hundred records at a time.
     *
     * @param int $entityid
     * @param string $entityname
     * @param string $dir Where to write them.
     * @return int Records written.
     */
    private static function marc(int $entityid, string $entityname, string $dir): int {
        global $DB;
        $mrc = fopen($dir . '/catalogo.mrc', 'w');
        $xml = fopen($dir . '/catalogo.xml', 'w');
        fwrite($xml, '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<collection xmlns="' . marcxml::NS . '">' . "\n");
        $dc = fopen($dir . '/catalogo-dc.xml', 'w');
        fwrite($dc, '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<collection>' . "\n");
        $ris = fopen($dir . '/catalogo.ris', 'w');
        $koha = fopen($dir . '/koha-catalogo.mrc', 'w');
        $count = 0;
        $last = 0;
        do {
            $records = $DB->get_records_select(
                self::T . 'record',
                'entityid = :entityid AND id > :last',
                ['entityid' => $entityid, 'last' => $last],
                'id',
                '*',
                0,
                500
            );
            if (!$records) {
                break;
            }
            [$in, $params] = $DB->get_in_or_equal(array_keys($records), SQL_PARAMS_NAMED);
            $authorities = [];
            $rows = $DB->get_recordset_sql(
                'SELECT ra.id, ra.recordid, a.kind, a.label, a.code
                   FROM {' . self::T . 'recauth} ra
                   JOIN {' . self::T . 'authority} a ON a.id = ra.authorityid
                  WHERE ra.recordid ' . $in . '
               ORDER BY ra.recordid, ra.sortorder, ra.id',
                $params
            );
            foreach ($rows as $row) {
                // A class goes by its number (080 and 082 of MARC are numbers), its name only when it has none.
                $authorities[$row->recordid][$row->kind][] = $row->kind === 'class' && trim((string) $row->code) !== ''
                    ? (string) $row->code : $row->label;
            }
            $rows->close();
            $items = [];
            $rows = $DB->get_recordset_sql(
                'SELECT i.id, i.recordid, i.barcode, i.serial, i.callnumber1, i.callnumber2, i.callnumber3, i.regnumber,
                        i.itemtype, i.timeacquired, b.name AS library, l.label AS location
                   FROM {' . self::T . 'item} i
                   JOIN {' . self::T . 'library} b ON b.id = i.libraryid
              LEFT JOIN {' . self::T . 'authority} l ON l.id = i.locationid
                  WHERE i.recordid ' . $in . '
               ORDER BY i.recordid, i.id',
                $params
            );
            foreach ($rows as $row) {
                $items[$row->recordid][] = ['barcode' => $row->barcode, 'serial' => $row->serial,
                    'library' => format_string($row->library, true, ['escape' => false]), 'location' => $row->location,
                    'callnumber' => [$row->callnumber1, $row->callnumber2, $row->callnumber3],
                    'regnumber' => $row->regnumber, 'itemtype' => $row->itemtype,
                    'acquired' => $row->timeacquired ? date('Y-m-d', (int) $row->timeacquired) : ''];
            }
            $rows->close();
            foreach ($records as $record) {
                $marc = encoder::encode((array) $record, $authorities[$record->id] ?? [], $items[$record->id] ?? [], $entityname);
                fwrite($mrc, iso2709::write($marc));
                fwrite($xml, marcxml::element($marc) . "\n");
                fwrite($koha, iso2709::write(encoder::encode(
                    (array) $record,
                    $authorities[$record->id] ?? [],
                    $items[$record->id] ?? [],
                    format_string($entityname, true, ['escape' => false]),
                    true
                )));
                fwrite($dc, dublincore::element((array) $record, $authorities[$record->id] ?? []) . "\n");
                $first = ($items[$record->id] ?? [])[0]['callnumber'] ?? [];
                fwrite($ris, ris::entry((array) $record, $authorities[$record->id] ?? [], implode(' ', array_filter($first))));
                $count++;
                $last = (int) $record->id;
            }
        } while (count($records) === 500);
        fwrite($xml, '</collection>' . "\n");
        fwrite($dc, '</collection>' . "\n");
        fclose($mrc);
        fclose($koha);
        fclose($xml);
        fclose($dc);
        fclose($ris);
        return $count;
    }

    /**
     * The names of every reader of a centre who has an account, whatever their state.
     *
     * @param int $entityid
     * @param string $path Where to write them.
     * @return int Rows written.
     */
    private static function accounts(int $entityid, string $path): int {
        global $DB;
        $out = fopen($path, 'w');
        fputcsv($out, ['cardcode', 'firstname', 'lastname', 'email', 'status'], ',', '"', '');
        $count = 0;
        $rows = $DB->get_recordset_sql(
            'SELECT r.id, r.cardcode, r.status, u.firstname, u.lastname, u.email
               FROM {' . self::T . "reader} r
               JOIN {user} u ON u.id = r.userid
              WHERE r.entityid = :entityid AND r.status <> 'deleted'
           ORDER BY r.id",
            ['entityid' => $entityid]
        );
        foreach ($rows as $row) {
            fputcsv(
                $out,
                spreadsheet::row([$row->cardcode, $row->firstname, $row->lastname, $row->email, $row->status]),
                ',',
                '"',
                ''
            );
            $count++;
        }
        $rows->close();
        fclose($out);
        return $count;
    }

    /**
     * The readers in Koha's list of patrons, and the books out in a file of its offline circulation.
     *
     * @param int $entityid
     * @param string $dir Where to write them.
     * @return array Rows written: kohareaders, kohaloans.
     */
    private static function koha(int $entityid, string $dir): array {
        global $DB;
        $branch = encoder::koha_code((string) $DB->get_field_sql(
            'SELECT name FROM {' . self::T . 'library} WHERE entityid = :entityid ORDER BY id',
            ['entityid' => $entityid],
            IGNORE_MULTIPLE
        ));
        $now = time();
        $groups = $DB->get_records_sql_menu(
            'SELECT m.readerid, MAX(m.groupname)
               FROM {' . self::T . 'member} m
               JOIN {' . self::T . 'year} y ON y.id = m.yearid
              WHERE y.entityid = :entityid AND y.timestart <= :a AND y.timeend > :b
           GROUP BY m.readerid',
            ['entityid' => $entityid, 'a' => $now, 'b' => $now]
        );
        $kinds = ['student' => 'ST', 'teacher' => 'T', 'staff' => 'S', 'family' => 'PT'];
        $people = fopen($dir . '/koha-lectores.csv', 'w');
        fputcsv($people, ['cardnumber', 'surname', 'firstname', 'categorycode', 'branchcode', 'email', 'sort1'], ',', '"', '');
        $readers = 0;
        $rows = $DB->get_recordset_sql(
            'SELECT r.id, r.cardcode, r.readertype, r.firstname, r.lastname, r.email,
                    u.firstname AS ufirstname, u.lastname AS ulastname, u.email AS uemail
               FROM {' . self::T . "reader} r
          LEFT JOIN {user} u ON u.id = r.userid
              WHERE r.entityid = :entityid AND r.status = 'active'
           ORDER BY r.id",
            ['entityid' => $entityid]
        );
        foreach ($rows as $row) {
            // What a spreadsheet would run as a formula goes as plain text, as in the other lists.
            fputcsv($people, spreadsheet::row([
                $row->cardcode,
                $row->ulastname ?? $row->lastname,
                $row->ufirstname ?? $row->firstname,
                $kinds[$row->readertype] ?? 'PT',
                $branch,
                $row->uemail ?? $row->email,
                $groups[$row->id] ?? '',
            ]), ',', '"', '');
            $readers++;
        }
        $rows->close();
        fclose($people);
        $loans = fopen($dir . '/koha-prestamos.koc', 'w');
        fwrite($loans, "Version=1.0\tGenerator=Ayvurenda\tGeneratorVersion=" . get_config('local_oksigeniaayvurenda', 'release')
            . "\n");
        $out = 0;
        $rows = $DB->get_recordset_sql(
            'SELECT l.id, l.timeloaned, r.cardcode, i.barcode
               FROM {' . self::T . 'loan} l
               JOIN {' . self::T . 'reader} r ON r.id = l.readerid
               JOIN {' . self::T . 'item} i ON i.id = l.itemid
              WHERE r.entityid = :entityid AND l.timereturned IS NULL
           ORDER BY l.timeloaned, l.id',
            ['entityid' => $entityid]
        );
        foreach ($rows as $row) {
            fwrite($loans, date('Y-m-d H:i:s', (int) $row->timeloaned) . " 000\tissue\t{$row->cardcode}\t{$row->barcode}\n");
            $out++;
        }
        $rows->close();
        fclose($loans);
        return ['kohareaders' => $readers, 'kohaloans' => $out];
    }

    /**
     * The copies of an entity, the newest first.
     *
     * @param int $entityid
     * @return \stored_file[]
     */
    public static function list(int $entityid): array {
        $files = get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'local_oksigeniaayvurenda',
            'copies',
            $entityid,
            'timecreated DESC, id DESC',
            false
        );
        return array_values($files);
    }
}
