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
 * Upgrade steps.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrades the plugin from an older version.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_oksigeniaayvurenda_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026102300) {
        // The 0.1.0 had no tables: a site that had it gets them all now, as they are today. The steps after this one
        // see what is already there and leave it.
        if (!$dbman->table_exists(new xmldb_table('local_oksigeniaayvurenda_entity'))) {
            $dbman->install_from_xmldb_file(__DIR__ . '/install.xml');
        }
        upgrade_plugin_savepoint(true, 2026102300, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102400) {
        // The fingerprint of each imported row, so that a new import skips what did not change.
        $table = new xmldb_table('local_oksigeniaayvurenda_source');
        $field = new xmldb_field('hash', XMLDB_TYPE_CHAR, '40', null, null, null, null, 'localid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026102400, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102500) {
        // The librarian role, for sites that had the plugin before it existed.
        \local_oksigeniaayvurenda\local\roles::ensure_librarian();
        upgrade_plugin_savepoint(true, 2026102500, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102503) {
        // When the reader last heard about a late loan.
        $table = new xmldb_table('local_oksigeniaayvurenda_loan');
        $field = new xmldb_field('timenotified', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'returnnote');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // The tutor of each group in each school year.
        $table = new xmldb_table('local_oksigeniaayvurenda_tutor');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('yearid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('groupname', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timenotified', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('yearid', XMLDB_KEY_FOREIGN, ['yearid'], 'local_oksigeniaayvurenda_year', ['id']);
            $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
            $table->add_index('yeargroup', XMLDB_INDEX_UNIQUE, ['yearid', 'groupname']);
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026102503, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102601) {
        // Codes read with a phone, on their way to the desk.
        $table = new xmldb_table('local_oksigeniaayvurenda_relay');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('code', XMLDB_TYPE_CHAR, '200', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026102601, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102602) {
        // The state of material when it goes and when it comes back.
        $table = new xmldb_table('local_oksigeniaayvurenda_loan');
        foreach (['conditionout' => 'timenotified', 'conditionin' => 'conditionout'] as $name => $after) {
            $field = new xmldb_field($name, XMLDB_TYPE_CHAR, '20', null, null, null, null, $after);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026102602, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102711) {
        // Reservations: a reader waiting for a book, then a copy set aside.
        if (!$dbman->table_exists('local_oksigeniaayvurenda_hold')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_oksigeniaayvurenda_hold');
        }
        upgrade_plugin_savepoint(true, 2026102711, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102713) {
        // Stocktakes: going along the shelves reading the copies.
        foreach (['local_oksigeniaayvurenda_stocktake', 'local_oksigeniaayvurenda_stockread'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026102713, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102714) {
        // Weeding: records of the copies taken out of the collection.
        foreach (['local_oksigeniaayvurenda_withdrawal', 'local_oksigeniaayvurenda_withdrawn'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026102714, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102717) {
        // Boxes of copies one library lends to another.
        foreach (['local_oksigeniaayvurenda_lot', 'local_oksigeniaayvurenda_lotitem'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026102717, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102722) {
        // The digital collection: files and links of a record, and where each reader is in them.
        foreach (['local_oksigeniaayvurenda_digital', 'local_oksigeniaayvurenda_digitalread'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026102722, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102723) {
        // Voices: who recorded each one, and the families' permissions to share a minor's voice.
        $table = new xmldb_table('local_oksigeniaayvurenda_digital');
        $field = new xmldb_field('readerid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'status');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
            $dbman->add_key($table, new xmldb_key(
                'readerid',
                XMLDB_KEY_FOREIGN,
                ['readerid'],
                'local_oksigeniaayvurenda_reader',
                ['id']
            ));
        }
        if (!$dbman->table_exists('local_oksigeniaayvurenda_voiceconsent')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_oksigeniaayvurenda_voiceconsent');
        }
        upgrade_plugin_savepoint(true, 2026102723, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102724) {
        // One-time links for families to give a book a voice without an account.
        if (!$dbman->table_exists('local_oksigeniaayvurenda_voiceinvite')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_oksigeniaayvurenda_voiceinvite');
        }
        upgrade_plugin_savepoint(true, 2026102724, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102727) {
        // Voices: a signature, one class as audience, a link to delete them, and the student a family's link is for.
        $table = new xmldb_table('local_oksigeniaayvurenda_digital');
        $fields = [
            new xmldb_field('signature', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'readerid'),
            new xmldb_field('classyearid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'signature'),
            new xmldb_field('classgroup', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'classyearid'),
            new xmldb_field('deletetoken', XMLDB_TYPE_CHAR, '48', null, null, null, null, 'classgroup'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        $index = new xmldb_index('deletetoken', XMLDB_INDEX_NOTUNIQUE, ['deletetoken']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        // The voices recorded before get their link too.
        $voices = $DB->get_fieldset_select('local_oksigeniaayvurenda_digital', 'id', "kind = 'voice' AND deletetoken IS NULL");
        foreach ($voices as $id) {
            $DB->set_field('local_oksigeniaayvurenda_digital', 'deletetoken', bin2hex(random_bytes(24)), ['id' => $id]);
        }
        $table = new xmldb_table('local_oksigeniaayvurenda_voiceinvite');
        $field = new xmldb_field('readerid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'invitedby');
        if ($dbman->table_exists($table) && !$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
            $dbman->add_key($table, new xmldb_key(
                'readerid',
                XMLDB_KEY_FOREIGN,
                ['readerid'],
                'local_oksigeniaayvurenda_reader',
                ['id']
            ));
        }
        upgrade_plugin_savepoint(true, 2026102727, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102811) {
        // The learning platforms that open a library by LTI 1.3.
        if (!$dbman->table_exists('local_oksigeniaayvurenda_ltiplatform')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_oksigeniaayvurenda_ltiplatform');
        }
        upgrade_plugin_savepoint(true, 2026102811, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102816) {
        // The courses of a platform whose students a teacher brought.
        if (!$dbman->table_exists('local_oksigeniaayvurenda_lticontext')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_oksigeniaayvurenda_lticontext');
        }
        upgrade_plugin_savepoint(true, 2026102816, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102820) {
        // The challenges of the classes.
        if (!$dbman->table_exists('local_oksigeniaayvurenda_challenge')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_oksigeniaayvurenda_challenge');
        }
        upgrade_plugin_savepoint(true, 2026102820, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102833) {
        // What readers tell about books.
        if (!$dbman->table_exists('local_oksigeniaayvurenda_review')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_oksigeniaayvurenda_review');
        }
        upgrade_plugin_savepoint(true, 2026102833, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102834) {
        // The books classes choose as the reward for a challenge met.
        if (!$dbman->table_exists('local_oksigeniaayvurenda_wish')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_oksigeniaayvurenda_wish');
        }
        upgrade_plugin_savepoint(true, 2026102834, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102835) {
        // An older reader's review can be a recommendation for the young.
        $table = new xmldb_table('local_oksigeniaayvurenda_review');
        $field = new xmldb_field('forlittle', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'status');
        if ($dbman->table_exists($table) && !$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026102835, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102841) {
        // The books read in the library without being taken home.
        if (!$dbman->table_exists('local_oksigeniaayvurenda_roomread')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_oksigeniaayvurenda_roomread');
        }
        upgrade_plugin_savepoint(true, 2026102841, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102846) {
        // Each centre can have a course category of its own, where the roles of its staff are given.
        $table = new xmldb_table('local_oksigeniaayvurenda_entity');
        $field = new xmldb_field('categoryid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'settings');
        if ($dbman->table_exists($table) && !$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // The librarian role can then be given in a category, not only on the whole site.
        \local_oksigeniaayvurenda\local\roles::ensure_librarian();
        upgrade_plugin_savepoint(true, 2026102846, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026102855) {
        // Each copy keeps its place in the order of the shelf, for walking along the shelves.
        $table = new xmldb_table('local_oksigeniaayvurenda_item');
        $field = new xmldb_field('shelfkey', XMLDB_TYPE_CHAR, '200', null, null, null, null, 'timeacquired');
        if ($dbman->table_exists($table) && !$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $index = new xmldb_index('libraryshelfkey', XMLDB_INDEX_NOTUNIQUE, ['libraryid', 'shelfkey']);
        if ($dbman->table_exists($table) && !$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        foreach ($DB->get_fieldset_select('local_oksigeniaayvurenda_entity', 'id', '1 = 1') as $entityid) {
            \local_oksigeniaayvurenda\local\stacks::refresh_keys((int) $entityid);
        }
        upgrade_plugin_savepoint(true, 2026102855, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026103104) {
        // Who keeps one library only, at its desk.
        if (!$dbman->table_exists('local_oksigeniaayvurenda_keeper')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_oksigeniaayvurenda_keeper');
        }
        upgrade_plugin_savepoint(true, 2026103104, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026103109) {
        // The sets of a textbook bank and their titles.
        foreach (['local_oksigeniaayvurenda_bankset', 'local_oksigeniaayvurenda_banktitle'] as $table) {
            if (!$dbman->table_exists($table)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $table);
            }
        }
        upgrade_plugin_savepoint(true, 2026103109, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026103122) {
        // The reading lists of the courses and their books.
        foreach (['local_oksigeniaayvurenda_readinglist', 'local_oksigeniaayvurenda_readingitem'] as $table) {
            if (!$dbman->table_exists($table)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $table);
            }
        }
        upgrade_plugin_savepoint(true, 2026103122, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026103129) {
        // Copies on reserve for a course.
        if (!$dbman->table_exists('local_oksigeniaayvurenda_reserve')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_oksigeniaayvurenda_reserve');
        }
        upgrade_plugin_savepoint(true, 2026103129, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026103131) {
        // Digital items only for the students of a course.
        if (!$dbman->table_exists('local_oksigeniaayvurenda_fragment')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_oksigeniaayvurenda_fragment');
        }
        upgrade_plugin_savepoint(true, 2026103131, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026103136) {
        // Since 0.97.0 a connector reaches the server's own network only at the hosts the administrator allows. Where a
        // centre's bridge already worked that way (a site that is not shared), its host is allowed, so nothing stops.
        if (!get_config('local_oksigeniaayvurenda', 'entitycategories')) {
            $hosts = array_filter(array_map('trim', explode(',', strtolower((string) get_config(
                'local_oksigeniaayvurenda',
                'internalhosts'
            )))));
            foreach ($DB->get_records('local_oksigeniaayvurenda_entity', null, 'id', 'id, settings') as $entity) {
                $cifra = (json_decode((string) $entity->settings, true) ?: [])['cifra'] ?? [];
                $host = strtolower((string) parse_url((string) ($cifra['url'] ?? ''), PHP_URL_HOST));
                if ($host !== '' && ($cifra['mode'] ?? 'key') === 'key' && !in_array($host, $hosts, true)) {
                    $hosts[] = $host;
                }
            }
            if ($hosts) {
                set_config('internalhosts', implode(', ', $hosts), 'local_oksigeniaayvurenda');
            }
        }
        upgrade_plugin_savepoint(true, 2026103136, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026103137) {
        // Indexes for what is asked every day: the pulse and the new books, the notices, the tutors and the challenges.
        $indexes = [
            ['local_oksigeniaayvurenda_loan', 'libraryloaned', ['libraryid', 'timeloaned']],
            ['local_oksigeniaayvurenda_loan', 'returneddue', ['timereturned', 'timedue']],
            ['local_oksigeniaayvurenda_item', 'librarycreated', ['libraryid', 'timecreated']],
            ['local_oksigeniaayvurenda_member', 'yeargroup', ['yearid', 'groupname']],
        ];
        foreach ($indexes as [$tablename, $name, $fields]) {
            $table = new xmldb_table($tablename);
            $index = new xmldb_index($name, XMLDB_INDEX_NOTUNIQUE, $fields);
            if (!$dbman->index_exists($table, $index)) {
                $dbman->add_index($table, $index);
            }
        }
        upgrade_plugin_savepoint(true, 2026103137, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110116) {
        // What a reader waits for rings on their phone too. Moodle does not change the defaults of a message that exists.
        foreach (['overdue', 'holdready', 'newbooks', 'overduetutor'] as $name) {
            $key = 'message_provider_local_oksigeniaayvurenda_' . $name . '_enabled';
            $outputs = array_filter(explode(',', (string) get_config('message', $key)));
            if (!in_array('airnotifier', $outputs, true)) {
                $outputs[] = 'airnotifier';
                set_config($key, implode(',', $outputs), 'message');
            }
        }
        upgrade_plugin_savepoint(true, 2026110116, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110204) {
        // The passwords and keys of the centres, encrypted from now on.
        foreach (get_config('local_oksigeniaayvurenda') as $name => $value) {
            $secret = preg_match('/^(offsite\d+_|cifrakey\d|cifrasecret\d)/', $name);
            if ($secret && !preg_match('/^(sodium|openssl):/', (string) $value)) {
                \local_oksigeniaayvurenda\local\secrets::put($name, (string) $value);
            }
        }
        upgrade_plugin_savepoint(true, 2026110204, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110211) {
        // The self-loan posts, and which of them a loan went through.
        $table = new xmldb_table('local_oksigeniaayvurenda_selfpost');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $table->add_field('libraryid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('name', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL);
            $table->add_field('keyhash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL);
            $table->add_field('lang', XMLDB_TYPE_CHAR, '30');
            $table->add_field('tries', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timetries', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('hourtries', XMLDB_TYPE_INTEGER, '6', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timehour', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timestopped', XMLDB_TYPE_INTEGER, '10');
            $table->add_field('timelast', XMLDB_TYPE_INTEGER, '10');
            $table->add_field('createdby', XMLDB_TYPE_INTEGER, '10');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('libraryid', XMLDB_KEY_FOREIGN, ['libraryid'], 'local_oksigeniaayvurenda_library', ['id']);
            $table->add_key('createdby', XMLDB_KEY_FOREIGN, ['createdby'], 'user', ['id']);
            $table->add_index('keyhash', XMLDB_INDEX_UNIQUE, ['keyhash']);
            $dbman->create_table($table);
        }
        foreach (
            [new xmldb_field('hourtries', XMLDB_TYPE_INTEGER, '6', null, XMLDB_NOTNULL, null, '0'),
                new xmldb_field('timehour', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'),
                new xmldb_field('timestopped', XMLDB_TYPE_INTEGER, '10')] as $field
        ) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        $table = new xmldb_table('local_oksigeniaayvurenda_loan');
        foreach (['postid', 'returnpostid'] as $name) {
            $field = new xmldb_field($name, XMLDB_TYPE_INTEGER, '10');
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
                $key = new xmldb_key($name, XMLDB_KEY_FOREIGN, [$name], 'local_oksigeniaayvurenda_selfpost', ['id']);
                $dbman->add_key($table, $key);
            }
        }
        upgrade_plugin_savepoint(true, 2026110211, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110212) {
        // What a library buys: all from the plugin's own description, which says the same as these tables.
        $xml = new xmldb_file(__DIR__ . '/install.xml');
        $xml->loadXMLStructure();
        foreach (['purchaseorder', 'purchase', 'purchasewho', 'budget'] as $name) {
            $table = $xml->getStructure()->getTable('local_oksigeniaayvurenda_' . $name);
            if (!$dbman->table_exists($table)) {
                $dbman->create_table($table);
            }
        }
        upgrade_plugin_savepoint(true, 2026110212, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110215) {
        // Lending between libraries.
        $xml = new xmldb_file(__DIR__ . '/install.xml');
        $xml->loadXMLStructure();
        $table = $xml->getStructure()->getTable('local_oksigeniaayvurenda_ill');
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026110215, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110217) {
        // What a late book leaves, for a centre that wants it to leave something.
        $xml = new xmldb_file(__DIR__ . '/install.xml');
        $xml->loadXMLStructure();
        $table = $xml->getStructure()->getTable('local_oksigeniaayvurenda_sanction');
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026110217, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110219) {
        // A post may be a machine that speaks SIP2.
        $table = new xmldb_table('local_oksigeniaayvurenda_selfpost');
        $field = new xmldb_field('machine', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'keyhash');
        if ($dbman->table_exists($table) && !$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026110219, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110224) {
        // A link may be to something the centre subscribes to.
        $table = new xmldb_table('local_oksigeniaayvurenda_digital');
        $field = new xmldb_field('subscribed', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'url');
        if ($dbman->table_exists($table) && !$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026110224, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110302) {
        global $CFG;
        // Accessible formats: who needs them, the items made for them, and asking for a book in another format.
        $fields = ['reader' => new xmldb_field('accessneeds', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'status'),
            'digital' => new xmldb_field('accessformat', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'subscribed')];
        foreach ($fields as $name => $field) {
            $table = new xmldb_table('local_oksigeniaayvurenda_' . $name);
            if ($dbman->table_exists($table) && !$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        if (!$dbman->table_exists('local_oksigeniaayvurenda_formatask')) {
            $dbman->install_one_table_from_xmldb_file(
                $CFG->dirroot . '/local/oksigeniaayvurenda/db/install.xml',
                'local_oksigeniaayvurenda_formatask'
            );
        }
        upgrade_plugin_savepoint(true, 2026110302, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110304) {
        // Whoever runs the library of a centre has a role of the plugin's, given in the centre's category.
        \local_oksigeniaayvurenda\local\roles::ensure_manager();
        upgrade_plugin_savepoint(true, 2026110304, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110316) {
        // In a site with one centre, its library manager is given on the site.
        \local_oksigeniaayvurenda\local\roles::ensure_manager();
        upgrade_plugin_savepoint(true, 2026110316, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110319) {
        // What came from Abies, as it is now, is where what the library changes here starts: a new import leaves it.
        $table = new xmldb_table('local_oksigeniaayvurenda_source');
        $field = new xmldb_field('localhash', XMLDB_TYPE_CHAR, '40', null, null, null, null, 'hash');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // The code of today reads the origin of a source by its new name: a site coming from before 2026110319 has the old
        // one still (app.ayvurenda.com, from 0.149.0, stopped here on 7 November 2026).
        local_oksigeniaayvurenda_upgrade_origin($dbman);
        \local_oksigeniaayvurenda\local\import\abies_import::settle();
        upgrade_plugin_savepoint(true, 2026110319, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110320) {
        // A loan written on paper whose copy nobody wrote down.
        $table = new xmldb_table('local_oksigeniaayvurenda_loan');
        $field = new xmldb_field('copyguessed', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'conditionin');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026110320, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110402) {
        // Two words MySQL 8 reserves, and Moodle does not quote its columns.
        local_oksigeniaayvurenda_upgrade_origin($dbman);
        $table = new xmldb_table('local_oksigeniaayvurenda_bankset');
        $field = new xmldb_field('groups', XMLDB_TYPE_TEXT, null, null, null, null, null, 'name');
        if ($dbman->field_exists($table, $field)) {
            $dbman->rename_field($table, $field, 'groupnames');
        }
        upgrade_plugin_savepoint(true, 2026110402, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110712) {
        // Readers who came through a platform (LTI) get their origin noted, so the night of the cohorts stops taking
        // them away: those whose account signs in by LTI and whose reader has no origin yet.
        $now = time();
        $rows = $DB->get_recordset_sql(
            "SELECT r.id, r.entityid, r.userid
               FROM {local_oksigeniaayvurenda_reader} r
               JOIN {user} u ON u.id = r.userid AND u.auth = 'lti'
              WHERE NOT EXISTS (SELECT 1 FROM {local_oksigeniaayvurenda_source} s
                                 WHERE s.tablename = 'reader' AND s.localid = r.id)"
        );
        foreach ($rows as $row) {
            $key = ['entityid' => $row->entityid, 'origin' => 'lti', 'tablename' => 'reader',
                'externalid' => 'user:' . $row->userid];
            if (!$DB->record_exists('local_oksigeniaayvurenda_source', $key)) {
                $DB->insert_record('local_oksigeniaayvurenda_source', $key + ['localid' => $row->id, 'timecreated' => $now]);
            }
        }
        $rows->close();
        upgrade_plugin_savepoint(true, 2026110712, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110716) {
        // The search text with ß, æ, œ, ø, ł and their company written as a reader writes them, as the search now asks.
        local_oksigeniaayvurenda_upgrade_letters();
        upgrade_plugin_savepoint(true, 2026110716, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110722) {
        // A reader's age band, when the centre says it: the group's name does not always tell it.
        $table = new xmldb_table('local_oksigeniaayvurenda_reader');
        $field = new xmldb_field('band', XMLDB_TYPE_CHAR, '10', null, null, null, null, 'accessneeds');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026110722, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110728) {
        // Another challenge in the same term once one is met: each one of the term has its number.
        $table = new xmldb_table('local_oksigeniaayvurenda_challenge');
        $field = new xmldb_field('seq', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '1', 'term');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $old = new xmldb_index('yeargroupterm', XMLDB_INDEX_UNIQUE, ['yearid', 'groupname', 'term']);
        if ($dbman->index_exists($table, $old)) {
            $dbman->drop_index($table, $old);
        }
        $index = new xmldb_index('yeargrouptermseq', XMLDB_INDEX_UNIQUE, ['yearid', 'groupname', 'term', 'seq']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_plugin_savepoint(true, 2026110728, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110732) {
        // Not yet: a reservation put off until a day keeps its place in the queue (MER-03).
        $table = new xmldb_table('local_oksigeniaayvurenda_hold');
        $field = new xmldb_field('timesuspended', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'timeclosed');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026110732, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110805) {
        // What a reader won in a year whose loans no longer say who took them (priv-menores 4).
        $table = new xmldb_table('local_oksigeniaayvurenda_keepsake');
        if (!$dbman->table_exists($table)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_oksigeniaayvurenda_keepsake');
        }
        upgrade_plugin_savepoint(true, 2026110805, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110812) {
        // The library's challenges with their own dates, and who joins them (decision of 8 November, point 6).
        foreach (['local_oksigeniaayvurenda_quest', 'local_oksigeniaayvurenda_questreader'] as $name) {
            if (!$dbman->table_exists(new xmldb_table($name))) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026110812, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110813) {
        // The library's agenda (decision of 8 November, point 6).
        if (!$dbman->table_exists(new xmldb_table('local_oksigeniaayvurenda_activity'))) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_oksigeniaayvurenda_activity');
        }
        upgrade_plugin_savepoint(true, 2026110813, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110816) {
        // Tales to read at home, by age: which ages a digital form suits (the families' library, part 1).
        $table = new xmldb_table('local_oksigeniaayvurenda_digital');
        $field = new xmldb_field('homeages', XMLDB_TYPE_CHAR, '20', null, null, null, null, 'accessformat');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026110816, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026110819) {
        // Tales to read at home, as they were drawn: minutes, pages, a line for each age, for bedtime and the order.
        $table = new xmldb_table('local_oksigeniaayvurenda_digital');
        $fields = [
            new xmldb_field('homeminutes', XMLDB_TYPE_INTEGER, '4', null, null, null, null, 'homeages'),
            new xmldb_field('homeparts', XMLDB_TYPE_INTEGER, '4', null, null, null, null, 'homeminutes'),
            new xmldb_field('homelines', XMLDB_TYPE_TEXT, null, null, null, null, null, 'homeparts'),
            new xmldb_field('homenight', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'homelines'),
            new xmldb_field('homeorder', XMLDB_TYPE_INTEGER, '4', null, null, null, null, 'homenight'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026110819, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026111200) {
        // OAI-PMH pages by the record's own date, through an index, and that date moves when a digital form changes: the
        // records whose digital form changed after them take that date now.
        $table = new xmldb_table('local_oksigeniaayvurenda_record');
        $index = new xmldb_index('entitymodified', XMLDB_INDEX_NOTUNIQUE, ['entityid', 'timemodified']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        $rows = $DB->get_recordset_sql(
            "SELECT d.recordid, MAX(d.timemodified) AS ts
               FROM {local_oksigeniaayvurenda_digital} d
               JOIN {local_oksigeniaayvurenda_record} r ON r.id = d.recordid
              WHERE d.status = 'published' AND d.kind <> 'voice'
           GROUP BY d.recordid, r.timemodified
             HAVING MAX(d.timemodified) > r.timemodified"
        );
        foreach ($rows as $row) {
            $DB->set_field('local_oksigeniaayvurenda_record', 'timemodified', (int) $row->ts, ['id' => $row->recordid]);
        }
        $rows->close();
        upgrade_plugin_savepoint(true, 2026111200, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026111312) {
        // The hidden books a reader found in the visit, and when they took them home (Llévatelo).
        $table = new xmldb_table('local_oksigeniaayvurenda_find');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('entityid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('readerid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('recordid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('lanterns', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timefound', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timetaken', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('readerid', XMLDB_KEY_FOREIGN, ['readerid'], 'local_oksigeniaayvurenda_reader', ['id']);
            $table->add_key('recordid', XMLDB_KEY_FOREIGN, ['recordid'], 'local_oksigeniaayvurenda_record', ['id']);
            $table->add_index('readerfound', XMLDB_INDEX_NOTUNIQUE, ['readerid', 'timefound']);
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026111312, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026111315) {
        // A library challenge may be a cartilla: nine squares the desk measures (P3).
        $table = new xmldb_table('local_oksigeniaayvurenda_quest');
        $field = new xmldb_field('squares', XMLDB_TYPE_TEXT, null, null, null, null, null, 'stages');
        if ($dbman->table_exists($table) && !$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026111315, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026111319) {
        // A blind date: a copy wrapped in paper with its clues, who took it home and what they said (P7).
        $table = new xmldb_table('local_oksigeniaayvurenda_blind');
        $paper = new xmldb_field('paper', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '1', 'tagno');
        if ($dbman->table_exists($table) && !$dbman->field_exists($table, $paper)) {
            $dbman->add_field($table, $paper);
        }
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('entityid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('libraryid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('itemid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tagno', XMLDB_TYPE_INTEGER, '6', null, XMLDB_NOTNULL, null, null);
            $table->add_field('paper', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '1');
            $table->add_field('clues', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $table->add_field('loanid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('readerid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('note', XMLDB_TYPE_CHAR, '10', null, null, null, null);
            $table->add_field('timenoted', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('createdby', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('timeclosed', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('entityid', XMLDB_KEY_FOREIGN, ['entityid'], 'local_oksigeniaayvurenda_entity', ['id']);
            $table->add_key('libraryid', XMLDB_KEY_FOREIGN, ['libraryid'], 'local_oksigeniaayvurenda_library', ['id']);
            $table->add_key('itemid', XMLDB_KEY_FOREIGN, ['itemid'], 'local_oksigeniaayvurenda_item', ['id']);
            $table->add_key('loanid', XMLDB_KEY_FOREIGN, ['loanid'], 'local_oksigeniaayvurenda_loan', ['id']);
            $table->add_key('readerid', XMLDB_KEY_FOREIGN, ['readerid'], 'local_oksigeniaayvurenda_reader', ['id']);
            $table->add_key('createdby', XMLDB_KEY_FOREIGN, ['createdby'], 'user', ['id']);
            $table->add_index('entitytag', XMLDB_INDEX_NOTUNIQUE, ['entityid', 'tagno']);
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026111319, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026111320) {
        // The room where each hidden book was found: three rooms make the orientation (P8).
        $table = new xmldb_table('local_oksigeniaayvurenda_find');
        $field = new xmldb_field('corner', XMLDB_TYPE_CHAR, '10', null, null, null, null, 'lanterns');
        if ($dbman->table_exists($table) && !$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026111320, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026111325) {
        // For «Leyó para los pequeños»: a voice read for the little ones, and the family who hears it if its reader wants.
        $table = new xmldb_table('local_oksigeniaayvurenda_digital');
        $fields = [
            new xmldb_field('forlittle', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'deletetoken'),
            new xmldb_field('tellfamily', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'forlittle'),
            new xmldb_field('timetold', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'tellfamily'),
        ];
        foreach ($fields as $field) {
            if ($dbman->table_exists($table) && !$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026111325, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026111331) {
        // The reader's booklet for the family: the school year's and the whole life's.
        $table = new xmldb_table('local_oksigeniaayvurenda_booklet');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('entityid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('readerid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('yearid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('kind', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timedue', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('tellfamily', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timesent', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('entityid', XMLDB_KEY_FOREIGN, ['entityid'], 'local_oksigeniaayvurenda_entity', ['id']);
            $table->add_key('readerid', XMLDB_KEY_FOREIGN, ['readerid'], 'local_oksigeniaayvurenda_reader', ['id']);
            $table->add_key('yearid', XMLDB_KEY_FOREIGN, ['yearid'], 'local_oksigeniaayvurenda_year', ['id']);
            $table->add_index('readeryearkind', XMLDB_INDEX_NOTUNIQUE, ['readerid', 'yearid', 'kind']);
            $table->add_index('duesent', XMLDB_INDEX_NOTUNIQUE, ['timesent', 'timedue']);
            $dbman->create_table($table);
        }
        // Whether a reader of twelve or over wants their family to get it.
        $field = new xmldb_field('tellfamily', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'timedue');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026111331, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026112100) {
        // A reading in parts: which part each voice is, and the soft sound under the whole reading.
        $table = new xmldb_table('local_oksigeniaayvurenda_digital');
        foreach (
            [new xmldb_field('part', XMLDB_TYPE_INTEGER, '4', null, null, null, null, 'timetold'),
                new xmldb_field('backdrop', XMLDB_TYPE_CHAR, '20', null, null, null, null, 'part')] as $field
        ) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        local_oksigeniaayvurenda_upgrade_parts();
        upgrade_plugin_savepoint(true, 2026112100, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026112101) {
        // How long a voice lasts, as the recorder measured it: a browser's WebM does not always say it.
        $table = new xmldb_table('local_oksigeniaayvurenda_digital');
        $field = new xmldb_field('seconds', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'backdrop');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026112101, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026112106) {
        // The questions the finder could not answer, apart from the centre's settings: a reader's search wrote over them.
        foreach ($DB->get_records('local_oksigeniaayvurenda_entity', null, 'id', 'id, settings') as $entity) {
            $settings = json_decode((string) $entity->settings, true) ?: [];
            if (array_key_exists('howtomisses', $settings)) {
                set_config('howtomisses_' . $entity->id, json_encode((array) $settings['howtomisses']), 'local_oksigeniaayvurenda');
                unset($settings['howtomisses']);
                $DB->set_field('local_oksigeniaayvurenda_entity', 'settings', json_encode($settings), ['id' => $entity->id]);
            }
        }
        // What a child has out, in their family's app, is now a setting of the centre, off for a new one; where families
        // already saw it, it stays on.
        foreach ($DB->get_records('local_oksigeniaayvurenda_entity', null, 'id', 'id, settings') as $entity) {
            $settings = json_decode((string) $entity->settings, true) ?: [];
            if (!array_key_exists('familyloans', $settings)) {
                $settings['familyloans'] = true;
                $DB->set_field('local_oksigeniaayvurenda_entity', 'settings', json_encode($settings), ['id' => $entity->id]);
            }
        }
        upgrade_plugin_savepoint(true, 2026112106, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026112202) {
        // A booklet that waits for its reader's yes says since when, and the morning task stops asking every day; and its
        // link's seal gets a part of its own, so that one link can be taken back (those already sent go on opening).
        $table = new xmldb_table('local_oksigeniaayvurenda_booklet');
        $fields = [
            new xmldb_field('timeasked', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'tellfamily'),
            new xmldb_field('token', XMLDB_TYPE_CHAR, '16', null, null, null, null, 'timeasked'),
        ];
        foreach ($fields as $field) {
            if ($dbman->table_exists($table) && !$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        // A book says since when it has had a voice someone could hear, so that the square it filled stays filled if the
        // voice goes: from the voices there are now.
        $table = new xmldb_table('local_oksigeniaayvurenda_record');
        $field = new xmldb_field('timevoiced', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'searchtext');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $voiced = $DB->get_recordset_sql(
            "SELECT recordid, MIN(timecreated) AS since
               FROM {local_oksigeniaayvurenda_digital}
              WHERE kind = 'voice' AND status = 'published' AND audience <> ''
           GROUP BY recordid"
        );
        foreach ($voiced as $row) {
            $DB->set_field_select(
                'local_oksigeniaayvurenda_record',
                'timevoiced',
                (int) $row->since,
                'id = :id AND (timevoiced IS NULL OR timevoiced > :since)',
                ['id' => $row->recordid, 'since' => $row->since]
            );
        }
        $voiced->close();
        upgrade_plugin_savepoint(true, 2026112202, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026112300) {
        // An adult without an account can say from any mail that they want no more: kept by a hash of their address.
        $table = new xmldb_table('local_oksigeniaayvurenda_mailstop');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('entityid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('emailhash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('entityid', XMLDB_KEY_FOREIGN, ['entityid'], 'local_oksigeniaayvurenda_entity', ['id']);
            $table->add_index('entityhash', XMLDB_INDEX_UNIQUE, ['entityid', 'emailhash']);
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026112300, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026112402) {
        // Loans by hours: a rule may lend for hours (or until the end of the day), and a loan keeps the hours it was lent
        // for, so that it is late as soon as its hour passes and is told so once.
        $table = new xmldb_table('local_oksigeniaayvurenda_rule');
        foreach (
            [
                new xmldb_field('loanhours', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0', 'renewdays'),
                new xmldb_field('renewhours', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0', 'loanhours'),
            ] as $field
        ) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        $table = new xmldb_table('local_oksigeniaayvurenda_loan');
        $field = new xmldb_field('loanhours', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0', 'renewals');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026112402, 'local', 'oksigeniaayvurenda');
    }

    // A setting a version brings gets its value now, so that Moodle does not stop on it on «New settings».
    \local_oksigeniaayvurenda\local\sitesettings::settle();
    if ($oldversion < 2026112601) {
        // Copies moved together, to undo a move from the places of the library.
        $table = new xmldb_table('local_oksigeniaayvurenda_move');
        if (!$dbman->table_exists($table)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_oksigeniaayvurenda_move');
        }
        upgrade_plugin_savepoint(true, 2026112601, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026112603) {
        // When each copy's spine label and code label were printed: what is still to print fills a sheet.
        $table = new xmldb_table('local_oksigeniaayvurenda_item');
        foreach (
            [new xmldb_field('timespine', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'timeacquired'),
                new xmldb_field('timelabel', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'timespine')] as $field
        ) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        // The copies there were before count as printed (their labels are on the books, or were asked for by day): only
        // what is added from now on waits to fill a sheet. A day of them still to print is asked for by its dates.
        $DB->execute('UPDATE {local_oksigeniaayvurenda_item} SET timespine = timecreated WHERE timespine IS NULL');
        $DB->execute('UPDATE {local_oksigeniaayvurenda_item} SET timelabel = timecreated WHERE timelabel IS NULL');
        upgrade_plugin_savepoint(true, 2026112603, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026112702) {
        // How many times each voice has been heard: a count, never who.
        $table = new xmldb_table('local_oksigeniaayvurenda_digital');
        $field = new xmldb_field('listens', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'seconds');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026112702, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026112900) {
        // The suggestions and «No entiendo algo», from the common kit: proposals, notes on the pieces and their help,
        // each in the scope of its centre.
        if (!$dbman->table_exists('local_oksigeniaayvurenda_proposal')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_oksigeniaayvurenda_proposal');
        }
        $table = new xmldb_table('local_oksigeniaayvurenda_proposal');
        // Since Marandu 0.76.0, what each mark rounds; since 0.77.0, the piece of a doubt and its answer.
        foreach (
            [new xmldb_field('anchors', XMLDB_TYPE_TEXT, null, null, null, null, null, 'marks'),
                new xmldb_field('piece', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'anchors'),
                new xmldb_field('noteid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'piece')] as $field
        ) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        foreach (['local_oksigeniaayvurenda_note', 'local_oksigeniaayvurenda_help'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $name);
            }
        }
        // Since Marandu 0.80.0, the scope of each: a centre of a site that several share (README, «Ámbitos»).
        foreach (
            ['local_oksigeniaayvurenda_proposal' => 'noteid', 'local_oksigeniaayvurenda_note' => 'timemissed',
                'local_oksigeniaayvurenda_help' => 'timemodified'] as $name => $after
        ) {
            $field = new xmldb_field('scope', XMLDB_TYPE_CHAR, '100', null, null, null, null, $after);
            if (!$dbman->field_exists(new xmldb_table($name), $field)) {
                $dbman->add_field(new xmldb_table($name), $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026112900, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026120401) {
        // The terms come out alone since 1.13.1: the ends a centre once set by hand are forgotten.
        $rows = $DB->get_recordset_select(
            'local_oksigeniaayvurenda_entity',
            $DB->sql_like('settings', ':ends'),
            ['ends' => '%termends%'],
            '',
            'id, settings'
        );
        foreach ($rows as $row) {
            $settings = json_decode((string) $row->settings, true);
            if (is_array($settings) && array_key_exists('termends', $settings)) {
                unset($settings['termends']);
                $DB->set_field('local_oksigeniaayvurenda_entity', 'settings', json_encode($settings), ['id' => $row->id]);
            }
        }
        $rows->close();
        upgrade_plugin_savepoint(true, 2026120401, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026120500) {
        // Whether a copy set aside for a reservation is really apart, or only on the screen and still to be fetched.
        $table = new xmldb_table('local_oksigeniaayvurenda_hold');
        $field = new xmldb_field('timesetaside', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'timesuspended');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // What was set aside before is taken as apart: nobody is asked to fetch it now.
        $DB->execute("UPDATE {local_oksigeniaayvurenda_hold} SET timesetaside = timeready
                       WHERE status = 'ready' AND timesetaside IS NULL");
        upgrade_plugin_savepoint(true, 2026120500, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026120502) {
        // The bichito of each reader without a photo, kept once given so that nobody in a class shares it.
        $table = new xmldb_table('local_oksigeniaayvurenda_reader');
        $field = new xmldb_field('creature', XMLDB_TYPE_INTEGER, '3', null, null, null, null, 'band');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026120502, 'local', 'oksigeniaayvurenda');
    }

    if ($oldversion < 2026121401) {
        // The signature is always there: the site's switch for it goes.
        unset_config('planmadewith', 'local_oksigeniaayvurenda');
        upgrade_plugin_savepoint(true, 2026121401, 'local', 'oksigeniaayvurenda');
    }

    return true;
}

/**
 * The origin of a source under its name of today, `origin`, with its unique index: `system` is a word MySQL 8 reserves.
 * Nothing happens where it is done already.
 *
 * @param database_manager $dbman
 */
function local_oksigeniaayvurenda_upgrade_origin(database_manager $dbman): void {
    $table = new xmldb_table('local_oksigeniaayvurenda_source');
    $old = new xmldb_field('system', XMLDB_TYPE_CHAR, '30', null, XMLDB_NOTNULL, null, null, 'entityid');
    if (!$dbman->field_exists($table, $old)) {
        return;
    }
    $index = new xmldb_index('external', XMLDB_INDEX_UNIQUE, ['entityid', 'system', 'tablename', 'externalid']);
    if ($dbman->index_exists($table, $index)) {
        $dbman->drop_index($table, $index);
    }
    $dbman->rename_field($table, $old, 'origin');
    $index = new xmldb_index('external', XMLDB_INDEX_UNIQUE, ['entityid', 'origin', 'tablename', 'externalid']);
    if (!$dbman->index_exists($table, $index)) {
        $dbman->add_index($table, $index);
    }
}

/**
 * The stored search text of the records, with the letters text::normalise() now writes another way. The text was already
 * normalised, so changing those letters gives what normalising it again would. Nothing happens where it is done already.
 */
function local_oksigeniaayvurenda_upgrade_letters(): void {
    global $DB;
    $letters = ['ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe', 'ø' => 'o', 'ł' => 'l', 'đ' => 'd', 'ð' => 'd', 'þ' => 'th', 'ı' => 'i'];
    $likes = [];
    $params = [];
    foreach (array_keys($letters) as $i => $letter) {
        $likes[] = $DB->sql_like('searchtext', ':l' . $i);
        $params['l' . $i] = '%' . $letter . '%';
    }
    $rows = $DB->get_recordset_select('local_oksigeniaayvurenda_record', implode(' OR ', $likes), $params, 'id', 'id, searchtext');
    foreach ($rows as $row) {
        $text = strtr((string) $row->searchtext, $letters);
        if ($text !== $row->searchtext) {
            $DB->set_field('local_oksigeniaayvurenda_record', 'searchtext', $text, ['id' => $row->id]);
        }
    }
    $rows->close();
}

/**
 * The voices recorded before a reading had parts, put in their place by the name their reader gave them: «Capítulo 3» is
 * the third part of that person's reading of the book, «Presentación» its opening. A family's voice through a link is
 * nobody's reading. Nothing changes where it is done already.
 */
function local_oksigeniaayvurenda_upgrade_parts(): void {
    global $DB;
    $rows = $DB->get_recordset_sql(
        "SELECT d.id, d.title
           FROM {local_oksigeniaayvurenda_digital} d
      LEFT JOIN {local_oksigeniaayvurenda_voiceinvite} i ON i.digitalid = d.id
          WHERE d.kind = 'voice' AND d.part IS NULL AND d.createdby IS NOT NULL AND i.id IS NULL"
    );
    foreach ($rows as $row) {
        $part = \local_oksigeniaayvurenda\local\voices::part_of((string) $row->title);
        if ($part !== null) {
            $DB->set_field('local_oksigeniaayvurenda_digital', 'part', $part, ['id' => $row->id]);
        }
    }
    $rows->close();
}
