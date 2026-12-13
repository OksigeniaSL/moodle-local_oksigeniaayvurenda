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
 * Privacy provider.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_oksigeniaayvurenda\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_oksigeniaayvurenda\local\notes;
use local_oksigeniaayvurenda\local\proposals;

/**
 * The library lives at site level: a reader with a Moodle account, their loans and their groups, and the staff who lent
 * and took back books. Deleting a reader's data anonymises the reader, so that the library keeps its counts (how many
 * loans a group had) without anyone in them; staff are taken off the loans they handled.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /** @var string Prefix of the plugin tables. */
    private const T = 'local_oksigeniaayvurenda_';

    /**
     * What the plugin stores about users.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(self::T . 'reader', [
            'userid' => 'privacy:metadata:reader:userid',
            'cardcode' => 'privacy:metadata:reader:cardcode',
            'readertype' => 'privacy:metadata:reader:readertype',
            'band' => 'privacy:metadata:reader:band',
            'creature' => 'privacy:metadata:reader:creature',
            'firstname' => 'privacy:metadata:reader:firstname',
            'lastname' => 'privacy:metadata:reader:lastname',
            'email' => 'privacy:metadata:reader:email',
            'status' => 'privacy:metadata:reader:status',
            'notes' => 'privacy:metadata:reader:notes',
            'accessneeds' => 'privacy:metadata:reader:accessneeds',
        ], 'privacy:metadata:reader');
        $collection->add_database_table(self::T . 'formatask', [
            'readerid' => 'privacy:metadata:formatask:readerid',
            'recordid' => 'privacy:metadata:formatask:recordid',
            'format' => 'privacy:metadata:formatask:format',
            'status' => 'privacy:metadata:formatask:status',
            'handledby' => 'privacy:metadata:formatask:handledby',
            'timecreated' => 'privacy:metadata:formatask:timecreated',
        ], 'privacy:metadata:formatask');
        $collection->add_database_table(self::T . 'member', [
            'readerid' => 'privacy:metadata:member:readerid',
            'groupname' => 'privacy:metadata:member:groupname',
            'stage' => 'privacy:metadata:member:stage',
        ], 'privacy:metadata:member');
        $collection->add_database_table(self::T . 'source', [
            'externalid' => 'privacy:metadata:source:externalid',
            'localid' => 'privacy:metadata:source:localid',
        ], 'privacy:metadata:source');
        $collection->add_database_table(self::T . 'loan', [
            'readerid' => 'privacy:metadata:loan:readerid',
            'itemid' => 'privacy:metadata:loan:itemid',
            'groupname' => 'privacy:metadata:loan:groupname',
            'timeloaned' => 'privacy:metadata:loan:timeloaned',
            'timedue' => 'privacy:metadata:loan:timedue',
            'timereturned' => 'privacy:metadata:loan:timereturned',
            'renewals' => 'privacy:metadata:loan:renewals',
            'loanhours' => 'privacy:metadata:loan:loanhours',
            'returnnote' => 'privacy:metadata:loan:returnnote',
            'staffid' => 'privacy:metadata:loan:staffid',
            'returnstaffid' => 'privacy:metadata:loan:returnstaffid',
            'postid' => 'privacy:metadata:loan:postid',
            'returnpostid' => 'privacy:metadata:loan:returnpostid',
            'timenotified' => 'privacy:metadata:loan:timenotified',
            'conditionout' => 'privacy:metadata:loan:conditionout',
            'conditionin' => 'privacy:metadata:loan:conditionin',
        ], 'privacy:metadata:loan');
        $collection->add_database_table(self::T . 'tutor', [
            'userid' => 'privacy:metadata:tutor:userid',
            'groupname' => 'privacy:metadata:tutor:groupname',
            'timenotified' => 'privacy:metadata:tutor:timenotified',
        ], 'privacy:metadata:tutor');
        $collection->add_database_table(self::T . 'ill', [
            'readerid' => 'privacy:metadata:ill:readerid',
            'title' => 'privacy:metadata:ill:title',
            'note' => 'privacy:metadata:ill:note',
            'createdby' => 'privacy:metadata:ill:createdby',
        ], 'privacy:metadata:ill');
        $collection->add_database_table(self::T . 'find', [
            'readerid' => 'privacy:metadata:find:readerid',
            'recordid' => 'privacy:metadata:find:recordid',
            'lanterns' => 'privacy:metadata:find:lanterns',
            'corner' => 'privacy:metadata:find:corner',
            'timefound' => 'privacy:metadata:find:timefound',
            'timetaken' => 'privacy:metadata:find:timetaken',
        ], 'privacy:metadata:find');
        $collection->add_database_table(self::T . 'booklet', [
            'readerid' => 'privacy:metadata:booklet:readerid',
            'yearid' => 'privacy:metadata:booklet:yearid',
            'kind' => 'privacy:metadata:booklet:kind',
            'tellfamily' => 'privacy:metadata:booklet:tellfamily',
            'timeasked' => 'privacy:metadata:booklet:timeasked',
            'timesent' => 'privacy:metadata:booklet:timesent',
        ], 'privacy:metadata:booklet');
        $collection->add_database_table(self::T . 'blind', [
            'readerid' => 'privacy:metadata:blind:readerid',
            'note' => 'privacy:metadata:blind:note',
            'timenoted' => 'privacy:metadata:blind:timenoted',
            'createdby' => 'privacy:metadata:blind:createdby',
        ], 'privacy:metadata:blind');
        $collection->add_database_table(self::T . 'keepsake', [
            'readerid' => 'privacy:metadata:keepsake:readerid',
            'flower' => 'privacy:metadata:keepsake:flower',
            'corners' => 'privacy:metadata:keepsake:corners',
            'timecreated' => 'privacy:metadata:keepsake:timecreated',
        ], 'privacy:metadata:keepsake');
        $collection->add_database_table(self::T . 'questreader', [
            'questid' => 'privacy:metadata:questreader:questid',
            'readerid' => 'privacy:metadata:questreader:readerid',
            'timejoined' => 'privacy:metadata:questreader:timejoined',
            'timedone' => 'privacy:metadata:questreader:timedone',
        ], 'privacy:metadata:questreader');
        $collection->add_database_table(self::T . 'sanction', [
            'readerid' => 'privacy:metadata:sanction:readerid',
            'kind' => 'privacy:metadata:sanction:kind',
            'dayslate' => 'privacy:metadata:sanction:dayslate',
            'timeuntil' => 'privacy:metadata:sanction:timeuntil',
            'cents' => 'privacy:metadata:sanction:cents',
            'note' => 'privacy:metadata:sanction:note',
            'status' => 'privacy:metadata:sanction:status',
            'createdby' => 'privacy:metadata:sanction:createdby',
            'closedby' => 'privacy:metadata:sanction:closedby',
            'timecreated' => 'privacy:metadata:sanction:timecreated',
        ], 'privacy:metadata:sanction');
        $collection->add_database_table(self::T . 'purchasewho', [
            'purchaseid' => 'privacy:metadata:purchasewho:purchaseid',
            'readerid' => 'privacy:metadata:purchasewho:readerid',
            'timetold' => 'privacy:metadata:purchasewho:timetold',
            'timecreated' => 'privacy:metadata:purchasewho:timecreated',
        ], 'privacy:metadata:purchasewho');
        $collection->add_database_table(self::T . 'purchase', [
            'decidedby' => 'privacy:metadata:purchase:decidedby',
            'note' => 'privacy:metadata:purchase:note',
        ], 'privacy:metadata:purchase');
        $collection->add_database_table(self::T . 'purchaseorder', [
            'createdby' => 'privacy:metadata:purchaseorder:createdby',
        ], 'privacy:metadata:purchaseorder');
        $collection->add_database_table(self::T . 'selfpost', [
            'libraryid' => 'privacy:metadata:selfpost:libraryid',
            'name' => 'privacy:metadata:selfpost:name',
            'createdby' => 'privacy:metadata:selfpost:createdby',
            'timecreated' => 'privacy:metadata:selfpost:timecreated',
        ], 'privacy:metadata:selfpost');
        $collection->add_database_table(self::T . 'keeper', [
            'libraryid' => 'privacy:metadata:keeper:libraryid',
            'userid' => 'privacy:metadata:keeper:userid',
            'staffid' => 'privacy:metadata:keeper:staffid',
            'timecreated' => 'privacy:metadata:keeper:timecreated',
        ], 'privacy:metadata:keeper');
        $collection->add_database_table(self::T . 'hold', [
            'readerid' => 'privacy:metadata:hold:readerid',
            'recordid' => 'privacy:metadata:hold:recordid',
            'itemid' => 'privacy:metadata:hold:itemid',
            'status' => 'privacy:metadata:hold:status',
            'createdby' => 'privacy:metadata:hold:createdby',
            'timecreated' => 'privacy:metadata:hold:timecreated',
            'timeready' => 'privacy:metadata:hold:timeready',
            'timeexpires' => 'privacy:metadata:hold:timeexpires',
            'timenotified' => 'privacy:metadata:hold:timenotified',
            'timeclosed' => 'privacy:metadata:hold:timeclosed',
        ], 'privacy:metadata:hold');
        $collection->add_database_table(self::T . 'stocktake', [
            'createdby' => 'privacy:metadata:stocktake:createdby',
            'name' => 'privacy:metadata:stocktake:name',
            'timecreated' => 'privacy:metadata:stocktake:timecreated',
        ], 'privacy:metadata:stocktake');
        $collection->add_database_table(self::T . 'stockread', [
            'userid' => 'privacy:metadata:stockread:userid',
            'code' => 'privacy:metadata:stockread:code',
            'timeread' => 'privacy:metadata:stockread:timeread',
        ], 'privacy:metadata:stockread');
        $collection->add_database_table(self::T . 'withdrawal', [
            'createdby' => 'privacy:metadata:withdrawal:createdby',
            'reason' => 'privacy:metadata:withdrawal:reason',
            'timecreated' => 'privacy:metadata:withdrawal:timecreated',
        ], 'privacy:metadata:withdrawal');
        $collection->add_database_table(self::T . 'digital', [
            'createdby' => 'privacy:metadata:digital:createdby',
            'title' => 'privacy:metadata:digital:title',
            'signature' => 'privacy:metadata:digital:signature',
            'forlittle' => 'privacy:metadata:digital:forlittle',
            'tellfamily' => 'privacy:metadata:digital:tellfamily',
            'timetold' => 'privacy:metadata:digital:timetold',
            'timecreated' => 'privacy:metadata:digital:timecreated',
        ], 'privacy:metadata:digital');
        $collection->add_database_table(self::T . 'digitalread', [
            'userid' => 'privacy:metadata:digitalread:userid',
            'position' => 'privacy:metadata:digitalread:position',
            'bookmarks' => 'privacy:metadata:digitalread:bookmarks',
            'timemodified' => 'privacy:metadata:digitalread:timemodified',
        ], 'privacy:metadata:digitalread');
        $collection->add_database_table(self::T . 'voiceconsent', [
            'readerid' => 'privacy:metadata:voiceconsent:readerid',
            'notedby' => 'privacy:metadata:voiceconsent:notedby',
            'timecreated' => 'privacy:metadata:voiceconsent:timecreated',
            'timerevoked' => 'privacy:metadata:voiceconsent:timerevoked',
        ], 'privacy:metadata:voiceconsent');
        $collection->add_database_table(self::T . 'voiceinvite', [
            'invitedby' => 'privacy:metadata:voiceinvite:invitedby',
            'readerid' => 'privacy:metadata:voiceinvite:readerid',
            'name' => 'privacy:metadata:voiceinvite:name',
            'timecreated' => 'privacy:metadata:voiceinvite:timecreated',
            'timeused' => 'privacy:metadata:voiceinvite:timeused',
        ], 'privacy:metadata:voiceinvite');
        $collection->add_database_table(self::T . 'review', [
            'readerid' => 'privacy:metadata:review:readerid',
            'text' => 'privacy:metadata:review:text',
            'status' => 'privacy:metadata:review:status',
            'decidedby' => 'privacy:metadata:review:decidedby',
            'timecreated' => 'privacy:metadata:review:timecreated',
        ], 'privacy:metadata:review');
        $collection->add_database_table(self::T . 'roomread', [
            'staffid' => 'privacy:metadata:roomread:staffid',
            'timecreated' => 'privacy:metadata:roomread:timecreated',
        ], 'privacy:metadata:roomread');
        $collection->add_database_table(self::T . 'wish', [
            'userid' => 'privacy:metadata:wish:userid',
            'title' => 'privacy:metadata:wish:title',
            'note' => 'privacy:metadata:wish:note',
            'decidedby' => 'privacy:metadata:wish:decidedby',
            'timecreated' => 'privacy:metadata:wish:timecreated',
        ], 'privacy:metadata:wish');
        $collection->add_database_table(self::T . 'readinglist', [
            'createdby' => 'privacy:metadata:readinglist:createdby',
            'timecreated' => 'privacy:metadata:readinglist:timecreated',
        ], 'privacy:metadata:readinglist');
        $collection->add_database_table(self::T . 'lot', [
            'createdby' => 'privacy:metadata:lot:createdby',
            'name' => 'privacy:metadata:lot:name',
            'timecreated' => 'privacy:metadata:lot:timecreated',
        ], 'privacy:metadata:lot');
        $collection->add_database_table(self::T . 'relay', [
            'userid' => 'privacy:metadata:relay:userid',
            'code' => 'privacy:metadata:relay:code',
        ], 'privacy:metadata:relay');
        $collection->add_database_table(self::T . 'mailstop', [
            'entityid' => 'privacy:metadata:mailstop:entityid',
            'emailhash' => 'privacy:metadata:mailstop:emailhash',
            'timecreated' => 'privacy:metadata:mailstop:timecreated',
        ], 'privacy:metadata:mailstop');
        // The suggestions and «No entiendo algo», from the common kit.
        $collection->add_database_table(proposals::TABLE, [
            'userid' => 'privacy:metadata:proposal:userid',
            'body' => 'privacy:metadata:proposal:body',
            'pageurl' => 'privacy:metadata:proposal:pageurl',
            'doneby' => 'privacy:metadata:proposal:doneby',
            'browser' => 'privacy:metadata:proposal:browser',
            'anchors' => 'privacy:metadata:proposal:anchors',
            'note' => 'privacy:metadata:proposal:note',
            'remoteby' => 'privacy:metadata:proposal:remoteby',
            'timecreated' => 'privacy:metadata:proposal:timecreated',
        ], 'privacy:metadata:proposal');
        $collection->add_database_table(notes::TABLE, [
            'userid' => 'privacy:metadata:note:userid',
            'body' => 'privacy:metadata:note:body',
            'questions' => 'privacy:metadata:note:questions',
        ], 'privacy:metadata:note');
        $collection->add_database_table(notes::HELP, [
            'userid' => 'privacy:metadata:help:userid',
            'body' => 'privacy:metadata:help:body',
        ], 'privacy:metadata:help');
        $collection->add_external_location_link('proposalreceiver', [
            'body' => 'privacy:metadata:proposalreceiver:body',
            'pageurl' => 'privacy:metadata:proposalreceiver:pageurl',
            'browser' => 'privacy:metadata:proposalreceiver:browser',
            'image' => 'privacy:metadata:proposalreceiver:image',
        ], 'privacy:metadata:proposalreceiver');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:core_files');
        $collection->add_plugintype_link('logstore', [], 'privacy:metadata:logstore');
        $collection->add_external_location_link(
            'offsite',
            ['copy' => 'privacy:metadata:offsite:copy'],
            'privacy:metadata:offsite'
        );
        $collection->add_user_preference('local_oksigeniaayvurenda_cardlook', 'privacy:metadata:preference:cardlook');
        $collection->add_user_preference('local_oksigeniaayvurenda_stafftold', 'privacy:metadata:preference:stafftold');
        $collection->add_user_preference('local_oksigeniaayvurenda_newbooks', 'privacy:metadata:preference:newbooks');
        $collection->add_user_preference('local_oksigeniaayvurenda_newbookslast', 'privacy:metadata:preference:newbookslast');
        $collection->add_user_preference('local_oksigeniaayvurenda_goal', 'privacy:metadata:preference:goal');
        $collection->add_user_preference('local_oksigeniaayvurenda_lastsearch', 'privacy:metadata:preference:lastsearch');
        $collection->add_user_preference('local_oksigeniaayvurenda_openfolded', 'privacy:metadata:preference:openfolded');
        $collection->add_user_preference('local_oksigeniaayvurenda_firstdayfolded', 'privacy:metadata:preference:firstdayfolded');
        $collection->add_user_preference('local_oksigeniaayvurenda_firstentry', 'privacy:metadata:preference:firstentry');
        $collection->add_user_preference('local_oksigeniaayvurenda_weedbox', 'privacy:metadata:preference:weedbox');
        return $collection;
    }

    /**
     * Exports how the user chose to see their card, whether they get the library's news, and their reading goals.
     *
     * @param int $userid
     */
    public static function export_user_preferences(int $userid): void {
        $look = get_user_preferences('local_oksigeniaayvurenda_cardlook', null, $userid);
        if ($look !== null) {
            writer::export_user_preference(
                'local_oksigeniaayvurenda',
                'local_oksigeniaayvurenda_cardlook',
                $look,
                get_string('privacy:metadata:preference:cardlook', 'local_oksigeniaayvurenda')
            );
        }
        // When they were last told what waited, once and then for each centre (since 0.175: «…_stafftold_<centre>»).
        foreach ((array) get_user_preferences(null, null, $userid) as $name => $told) {
            // The news of each centre (since 0.195: «…_newbooks_<centre>»).
            // The weeding box of each library (since 1.2.15: «…_weedbox_<library>»).
            if (str_starts_with($name, 'local_oksigeniaayvurenda_weedbox_')) {
                writer::export_user_preference(
                    'local_oksigeniaayvurenda',
                    $name,
                    $told,
                    get_string('privacy:metadata:preference:weedbox', 'local_oksigeniaayvurenda')
                );
            }
            if (str_starts_with($name, 'local_oksigeniaayvurenda_newbooks_')) {
                writer::export_user_preference(
                    'local_oksigeniaayvurenda',
                    $name,
                    $told,
                    get_string('privacy:metadata:preference:newbooks', 'local_oksigeniaayvurenda')
                );
            }
            if ($name === 'local_oksigeniaayvurenda_stafftold' || str_starts_with($name, 'local_oksigeniaayvurenda_stafftold_')) {
                writer::export_user_preference(
                    'local_oksigeniaayvurenda',
                    $name,
                    transform::datetime((int) $told),
                    get_string('privacy:metadata:preference:stafftold', 'local_oksigeniaayvurenda')
                );
            }
        }
        $names = ['newbooks' => 'newbooks', 'newbookslast' => 'newbookslast', 'goal' => 'goal', 'lastsearch' => 'lastsearch',
            'openfolded' => 'openfolded', 'firstdayfolded' => 'firstdayfolded', 'firstentry' => 'firstentry'];
        foreach ($names as $name => $key) {
            $value = get_user_preferences('local_oksigeniaayvurenda_' . $name, null, $userid);
            if ($value !== null) {
                writer::export_user_preference(
                    'local_oksigeniaayvurenda',
                    'local_oksigeniaayvurenda_' . $name,
                    $name === 'newbookslast' ? transform::datetime((int) $value) : $value,
                    get_string('privacy:metadata:preference:' . $key, 'local_oksigeniaayvurenda')
                );
            }
        }
    }

    /**
     * The site context, when the user is a reader or handled loans.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        if (self::has_data($userid)) {
            $list->add_system_context();
        }
        return $list;
    }

    /**
     * Users with data in the site context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        if ($userlist->get_context()->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        $userlist->add_from_sql('userid', 'SELECT userid FROM {' . proposals::TABLE . '}', []);
        $userlist->add_from_sql('doneby', 'SELECT doneby FROM {' . proposals::TABLE . '} WHERE doneby > 0', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {' . notes::TABLE . '} WHERE userid > 0', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {' . notes::HELP . '} WHERE userid > 0', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {' . self::T . 'reader} WHERE userid IS NOT NULL', []);
        $userlist->add_from_sql('staffid', 'SELECT staffid FROM {' . self::T . 'loan} WHERE staffid IS NOT NULL', []);
        $userlist->add_from_sql(
            'returnstaffid',
            'SELECT returnstaffid FROM {' . self::T . 'loan} WHERE returnstaffid IS NOT NULL',
            []
        );
        $userlist->add_from_sql('userid', 'SELECT userid FROM {' . self::T . 'tutor}', []);
        $userlist->add_from_sql('createdby', 'SELECT createdby FROM {' . self::T . 'selfpost} WHERE createdby IS NOT NULL', []);
        $userlist->add_from_sql('createdby', 'SELECT createdby FROM {' . self::T . 'sanction} WHERE createdby IS NOT NULL', []);
        $userlist->add_from_sql('closedby', 'SELECT closedby FROM {' . self::T . 'sanction} WHERE closedby IS NOT NULL', []);
        $userlist->add_from_sql(
            'handledby',
            'SELECT handledby FROM {' . self::T . 'formatask} WHERE handledby IS NOT NULL',
            []
        );
        $userlist->add_from_sql('decidedby', 'SELECT decidedby FROM {' . self::T . 'purchase} WHERE decidedby IS NOT NULL', []);
        $userlist->add_from_sql('createdby', 'SELECT createdby FROM {' . self::T . 'ill} WHERE createdby IS NOT NULL', []);
        $userlist->add_from_sql(
            'createdby',
            'SELECT createdby FROM {' . self::T . 'purchaseorder} WHERE createdby IS NOT NULL',
            []
        );
        $userlist->add_from_sql('userid', 'SELECT userid FROM {' . self::T . 'keeper}', []);
        $userlist->add_from_sql('staffid', 'SELECT staffid FROM {' . self::T . 'keeper} WHERE staffid IS NOT NULL', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {' . self::T . 'relay}', []);
        $userlist->add_from_sql('createdby', 'SELECT createdby FROM {' . self::T . 'hold} WHERE createdby IS NOT NULL', []);
        $userlist->add_from_sql(
            'createdby',
            'SELECT createdby FROM {' . self::T . 'stocktake} WHERE createdby IS NOT NULL',
            []
        );
        $userlist->add_from_sql('userid', 'SELECT userid FROM {' . self::T . 'stockread} WHERE userid IS NOT NULL', []);
        $userlist->add_from_sql(
            'createdby',
            'SELECT createdby FROM {' . self::T . 'withdrawal} WHERE createdby IS NOT NULL',
            []
        );
        $userlist->add_from_sql('createdby', 'SELECT createdby FROM {' . self::T . 'lot} WHERE createdby IS NOT NULL', []);
        $userlist->add_from_sql('createdby', 'SELECT createdby FROM {' . self::T . 'blind} WHERE createdby IS NOT NULL', []);
        $userlist->add_from_sql('createdby', 'SELECT createdby FROM {' . self::T . 'digital} WHERE createdby IS NOT NULL', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {' . self::T . 'digitalread}', []);
        $userlist->add_from_sql('notedby', 'SELECT notedby FROM {' . self::T . 'voiceconsent} WHERE notedby IS NOT NULL', []);
        $userlist->add_from_sql('invitedby', 'SELECT invitedby FROM {' . self::T . 'voiceinvite} WHERE invitedby IS NOT NULL', []);
        $userlist->add_from_sql('decidedby', 'SELECT decidedby FROM {' . self::T . 'review} WHERE decidedby IS NOT NULL', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {' . self::T . 'wish} WHERE userid IS NOT NULL', []);
        $userlist->add_from_sql('staffid', 'SELECT staffid FROM {' . self::T . 'roomread} WHERE staffid IS NOT NULL', []);
        $userlist->add_from_sql('decidedby', 'SELECT decidedby FROM {' . self::T . 'wish} WHERE decidedby IS NOT NULL', []);
        $userlist->add_from_sql('createdby', 'SELECT createdby FROM {' . self::T . 'readinglist} WHERE createdby IS NOT NULL', []);
    }

    /**
     * Exports the user's reader cards with their groups and loans, and the loans they handled at the desk.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        if (!self::includes_system($contextlist)) {
            return;
        }
        $userid = $contextlist->get_user()->id;
        $context = \context_system::instance();
        $base = [get_string('pluginname', 'local_oksigeniaayvurenda')];
        foreach ($DB->get_records(self::T . 'reader', ['userid' => $userid], 'id') as $reader) {
            $groups = [];
            foreach ($DB->get_records(self::T . 'member', ['readerid' => $reader->id], 'id') as $member) {
                $year = $DB->get_field(self::T . 'year', 'name', ['id' => $member->yearid]);
                $groups[] = ['year' => $year, 'group' => $member->groupname, 'stage' => $member->stage];
            }
            $loans = [];
            foreach ($DB->get_records(self::T . 'loan', ['readerid' => $reader->id], 'timeloaned') as $loan) {
                $loans[] = self::loan_export($loan);
            }
            $borrowed = $DB->get_records(
                self::T . 'ill',
                ['readerid' => $reader->id, 'direction' => 'in'],
                'id',
                'id, title, partner, status'
            );
            if ($borrowed) {
                writer::with_context($context)->export_data(
                    array_merge($base, [get_string('privacy:path:ill', 'local_oksigeniaayvurenda')]),
                    (object) ['books' => array_values(array_map(fn($b) => ['title' => $b->title, 'from' => $b->partner,
                        'status' => $b->status], $borrowed))]
                );
            }
            $late = \local_oksigeniaayvurenda\local\sanctions::of_reader((int) $reader->entityid, (int) $reader->id, time(), 0);
            if ($late) {
                writer::with_context($context)->export_data(
                    array_merge($base, [get_string('privacy:path:sanctions', 'local_oksigeniaayvurenda')]),
                    (object) ['entries' => array_map(fn($row) => ['what' => $row['what'], 'why' => $row['why'],
                        'state' => $row['state'], 'when' => $row['when']], $late)]
                );
            }
            $formats = \local_oksigeniaayvurenda\local\formats::of_reader((int) $reader->id);
            if ($formats) {
                writer::with_context($context)->export_data(
                    array_merge($base, [get_string('privacy:path:formats', 'local_oksigeniaayvurenda')]),
                    (object) ['asked' => array_map(fn($a) => ['title' => $a['title'], 'format' => $a['format'],
                        'status' => $a['status'], 'when' => transform::datetime($a['when'])], $formats)]
                );
            }
            $asked = \local_oksigeniaayvurenda\local\purchases::of_reader((int) $reader->id, 1000);
            if ($asked) {
                writer::with_context($context)->export_data(
                    array_merge($base, [get_string('privacy:path:purchases', 'local_oksigeniaayvurenda')]),
                    (object) ['books' => $asked]
                );
            }
            // The hidden books found in the visit, and when they went home («Llévatelo»).
            $finds = [];
            foreach ($DB->get_records(self::T . 'find', ['readerid' => $reader->id], 'timefound') as $find) {
                $finds[] = [
                    'title' => $DB->get_field(self::T . 'record', 'title', ['id' => $find->recordid]),
                    'lanterns' => (int) $find->lanterns,
                    'found' => transform::datetime($find->timefound),
                    'taken' => $find->timetaken ? transform::datetime($find->timetaken) : null,
                ];
            }
            if ($finds) {
                writer::with_context($context)->export_data(
                    array_merge($base, [get_string('privacy:path:finds', 'local_oksigeniaayvurenda')]),
                    (object) ['finds' => $finds]
                );
            }
            // Their booklets for the family: which school year and edition, and when the family was told.
            $booklets = [];
            foreach ($DB->get_records(self::T . 'booklet', ['readerid' => $reader->id], 'timedue, id') as $booklet) {
                $booklets[] = [
                    'year' => $DB->get_field(self::T . 'year', 'name', ['id' => $booklet->yearid]),
                    'edition' => $booklet->kind,
                    'family' => transform::yesno($booklet->tellfamily),
                    'sent' => $booklet->timesent ? transform::datetime($booklet->timesent) : null,
                ];
            }
            if ($booklets) {
                writer::with_context($context)->export_data(
                    array_merge($base, [get_string('privacy:path:booklets', 'local_oksigeniaayvurenda')]),
                    (object) ['booklets' => $booklets]
                );
            }
            // Their blind dates: the book each was, and what they said of it.
            $dates = [];
            foreach ($DB->get_records(self::T . 'blind', ['readerid' => $reader->id], 'id') as $date) {
                $dates[] = [
                    'number' => (int) $date->tagno,
                    'title' => $DB->get_field_sql(
                        'SELECT r.title FROM {' . self::T . 'record} r JOIN {' . self::T . 'item} i ON i.recordid = r.id
                          WHERE i.id = ?',
                        [$date->itemid]
                    ),
                    'note' => $date->note,
                    'noted' => $date->timenoted ? transform::datetime($date->timenoted) : null,
                ];
            }
            if ($dates) {
                writer::with_context($context)->export_data(
                    array_merge($base, [get_string('privacy:path:blind', 'local_oksigeniaayvurenda')]),
                    (object) ['dates' => $dates]
                );
            }
            $holds = [];
            foreach ($DB->get_records(self::T . 'hold', ['readerid' => $reader->id], 'timecreated') as $hold) {
                $holds[] = [
                    'title' => $DB->get_field(self::T . 'record', 'title', ['id' => $hold->recordid]),
                    'status' => $hold->status,
                    'created' => transform::datetime($hold->timecreated),
                    'ready' => $hold->timeready ? transform::datetime($hold->timeready) : null,
                    'expires' => $hold->timeexpires ? transform::datetime($hold->timeexpires) : null,
                    'notified' => $hold->timenotified ? transform::datetime($hold->timenotified) : null,
                    'closed' => $hold->timeclosed ? transform::datetime($hold->timeclosed) : null,
                ];
            }
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('privacy:path:reader', 'local_oksigeniaayvurenda', $reader->cardcode)]),
                (object) [
                    'cardcode' => $reader->cardcode,
                    'readertype' => $reader->readertype,
                    'band' => $reader->band ?? null,
                    'creature' => $reader->creature ?? null,
                    'firstname' => $reader->firstname,
                    'lastname' => $reader->lastname,
                    'email' => $reader->email,
                    'status' => $reader->status,
                    'notes' => $reader->notes,
                    'accessneeds' => transform::yesno((bool) $reader->accessneeds),
                    'groups' => $groups,
                    'loans' => $loans,
                    'holds' => $holds,
                    'reviews' => array_values(array_map(
                        fn($v) => ['title' => $DB->get_field(self::T . 'record', 'title', ['id' => $v->recordid]),
                        'text' => $v->text, 'status' => $v->status, 'written' => transform::datetime($v->timecreated)],
                        $DB->get_records(self::T . 'review', ['readerid' => $reader->id], 'timecreated')
                    )),
                    'voicepermission' => array_values(array_map(
                        fn($c) => ['noted' => transform::datetime($c->timecreated),
                        'revoked' => $c->timerevoked ? transform::datetime($c->timerevoked) : null],
                        $DB->get_records(self::T . 'voiceconsent', ['readerid' => $reader->id], 'timecreated')
                    )),
                ]
            );
            // The drawings of their reviews.
            $drawn = $DB->get_fieldset_select(self::T . 'review', 'id', 'readerid = :readerid', ['readerid' => $reader->id]);
            foreach ($drawn as $id) {
                foreach (['reviewdrawing', 'reviewvoice'] as $area) {
                    writer::with_context($context)->export_area_files(
                        array_merge($base, [get_string('privacy:path:reader', 'local_oksigeniaayvurenda', $reader->cardcode)]),
                        'local_oksigeniaayvurenda',
                        $area,
                        (int) $id
                    );
                }
            }
        }
        $handled = $DB->get_records_select(
            self::T . 'loan',
            'staffid = :a OR returnstaffid = :b',
            ['a' => $userid, 'b' => $userid],
            'timeloaned'
        );
        // The books they asked for as the tutor of a class that met its challenge.
        $wishes = $DB->get_records(self::T . 'wish', ['userid' => $userid], 'timecreated');
        if ($wishes) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('privacy:path:wishes', 'local_oksigeniaayvurenda')]),
                (object) ['wishes' => array_values(array_map(fn($w) => ['title' => $w->title, 'note' => $w->note,
                    'status' => $w->status, 'asked' => transform::datetime($w->timecreated)], $wishes))]
            );
        }
        // The reading lists they started for their courses.
        $lists = $DB->get_records(self::T . 'readinglist', ['createdby' => $userid], 'timecreated');
        if ($lists) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('privacy:path:readings', 'local_oksigeniaayvurenda')]),
                (object) ['lists' => array_values(array_map(fn($l) => ['course' => (int) $l->courseid,
                    'started' => transform::datetime($l->timecreated)], $lists))]
            );
        }
        if ($handled) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('privacy:path:desk', 'local_oksigeniaayvurenda')]),
                (object) ['loans' => array_values(array_map(fn($loan) => self::loan_export($loan), $handled))]
            );
        }
        $stocktakes = $DB->get_records_sql(
            'SELECT s.id, s.name, s.timecreated, s.createdby,
                    (SELECT COUNT(1) FROM {' . self::T . 'stockread} r WHERE r.stocktakeid = s.id AND r.userid = :a) AS codes
               FROM {' . self::T . 'stocktake} s
              WHERE s.createdby = :b OR EXISTS (SELECT 1 FROM {' . self::T . 'stockread} r2
                                                 WHERE r2.stocktakeid = s.id AND r2.userid = :c)
           ORDER BY s.timecreated',
            ['a' => $userid, 'b' => $userid, 'c' => $userid]
        );
        if ($stocktakes) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('privacy:path:stocktake', 'local_oksigeniaayvurenda')]),
                (object) ['stocktakes' => array_values(array_map(fn($s) => ['name' => $s->name,
                    'created' => transform::datetime($s->timecreated), 'started' => (int) $s->createdby === (int) $userid,
                    'codesread' => (int) $s->codes], $stocktakes))]
            );
        }
        $withdrawals = $DB->get_records(self::T . 'withdrawal', ['createdby' => $userid], 'timecreated', 'id, reason, timecreated');
        if ($withdrawals) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('privacy:path:withdrawal', 'local_oksigeniaayvurenda')]),
                (object) ['withdrawals' => array_values(array_map(fn($w) => ['reason' => $w->reason,
                    'created' => transform::datetime($w->timecreated)], $withdrawals))]
            );
        }
        $wrapped = $DB->count_records(self::T . 'blind', ['createdby' => $userid]);
        if ($wrapped) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('privacy:path:blindwrapped', 'local_oksigeniaayvurenda')]),
                (object) ['wrapped' => $wrapped]
            );
        }
        $lots = $DB->get_records(self::T . 'lot', ['createdby' => $userid], 'timecreated', 'id, name, timecreated');
        if ($lots) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('privacy:path:lot', 'local_oksigeniaayvurenda')]),
                (object) ['lots' => array_values(array_map(fn($l) => ['name' => $l->name,
                    'created' => transform::datetime($l->timecreated)], $lots))]
            );
        }
        // The links they sent to families.
        $invites = $DB->get_records(
            self::T . 'voiceinvite',
            ['invitedby' => $userid],
            'timecreated',
            'id, name, timecreated, timeused'
        );
        if ($invites) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('privacy:path:voiceinvites', 'local_oksigeniaayvurenda')]),
                (object) ['invites' => array_values(array_map(fn($i) => ['name' => $i->name,
                    'created' => transform::datetime($i->timecreated),
                    'used' => $i->timeused ? transform::datetime($i->timeused) : null], $invites))]
            );
        }
        // The voices they recorded, with their files.
        foreach ($DB->get_records(self::T . 'digital', ['kind' => 'voice', 'createdby' => $userid], 'id') as $voice) {
            $path = array_merge($base, [get_string('privacy:path:voices', 'local_oksigeniaayvurenda'), (string) $voice->id]);
            writer::with_context($context)->export_data($path, (object) ['title' => $voice->title, 'status' => $voice->status,
                'audience' => $voice->audience, 'signature' => $voice->signature,
                'forlittle' => transform::yesno((bool) $voice->forlittle), 'family' => transform::yesno((bool) $voice->tellfamily),
                'told' => $voice->timetold ? transform::datetime($voice->timetold) : null,
                'created' => transform::datetime($voice->timecreated)]);
            writer::with_context($context)->export_area_files($path, 'local_oksigeniaayvurenda', 'digital', $voice->id);
        }
        $places = $DB->get_records_sql('SELECT d.id, r.title, d.position, d.bookmarks, d.timemodified
            FROM {' . self::T . 'digitalread} d
            JOIN {' . self::T . 'digital} g ON g.id = d.digitalid
            JOIN {' . self::T . 'record} r ON r.id = g.recordid
           WHERE d.userid = :userid', ['userid' => $userid]);
        if ($places) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('privacy:path:digitalread', 'local_oksigeniaayvurenda')]),
                (object) ['reading' => array_values(array_map(fn($p) => ['title' => $p->title, 'position' => $p->position,
                    'bookmarks' => json_decode((string) $p->bookmarks, true) ?: [],
                    'modified' => transform::datetime($p->timemodified)], $places))]
            );
        }
        $relayed = $DB->get_records(self::T . 'relay', ['userid' => $userid], 'id', 'id, code, timecreated');
        if ($relayed) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('privacy:path:relay', 'local_oksigeniaayvurenda')]),
                (object) ['codes' => array_values(array_map(fn($r) => ['code' => $r->code,
                    'timecreated' => transform::datetime($r->timecreated)], $relayed))]
            );
        }
        $tutored = $DB->get_records_sql(
            'SELECT t.id, y.name AS year, t.groupname, t.timenotified
               FROM {' . self::T . 'tutor} t
               JOIN {' . self::T . 'year} y ON y.id = t.yearid
              WHERE t.userid = :userid
           ORDER BY y.timestart, t.groupname',
            ['userid' => $userid]
        );
        if ($tutored) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('privacy:path:tutor', 'local_oksigeniaayvurenda')]),
                (object) ['groups' => array_values(array_map(fn($t) => [
                    'year' => $t->year,
                    'group' => $t->groupname,
                    'timenotified' => $t->timenotified ? transform::datetime($t->timenotified) : null,
                ], $tutored))]
            );
        }
        $posts = $DB->get_records(self::T . 'selfpost', ['createdby' => $userid], 'id', 'id, name, timecreated');
        if ($posts) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('privacy:path:selfpost', 'local_oksigeniaayvurenda')]),
                (object) ['posts' => array_values(array_map(fn($p) => [
                    'name' => $p->name,
                    'since' => transform::datetime($p->timecreated),
                ], $posts))]
            );
        }
        $kept = $DB->get_records_sql(
            'SELECT k.id, b.name, k.timecreated
               FROM {' . self::T . 'keeper} k
               JOIN {' . self::T . 'library} b ON b.id = k.libraryid
              WHERE k.userid = :userid
           ORDER BY b.name',
            ['userid' => $userid]
        );
        if ($kept) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('privacy:path:keeper', 'local_oksigeniaayvurenda')]),
                (object) ['libraries' => array_values(array_map(fn($k) => [
                    'library' => $k->name,
                    'since' => transform::datetime($k->timecreated),
                ], $kept))]
            );
        }
        // Their suggestions and the notes they pinned or answered.
        $proposals = $DB->get_records(proposals::TABLE, ['userid' => $userid], 'id');
        $notes = $DB->get_records(notes::TABLE, ['userid' => $userid], 'id');
        if ($proposals || $notes) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('privacy:path:proposals', 'local_oksigeniaayvurenda')]),
                (object) [
                    'proposals' => array_values(array_map(fn($one) => [
                        'screen' => (string) $one->screen,
                        'url' => (string) $one->pageurl,
                        'text' => $one->body,
                        'status' => $one->status,
                        'time' => transform::datetime($one->timecreated),
                    ], $proposals)),
                    'notes' => array_values(array_map(fn($one) => [
                        'piece' => (string) $one->label,
                        'text' => $one->body,
                        'time' => transform::datetime($one->timecreated),
                    ], $notes)),
                ]
            );
        }
    }

    /**
     * Anonymises every reader with an account and takes every staff member off the loans.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        foreach ($DB->get_fieldset_select(self::T . 'reader', 'DISTINCT userid', 'userid IS NOT NULL') as $userid) {
            self::delete_user((int) $userid);
        }
        $DB->set_field_select(self::T . 'loan', 'staffid', null, 'staffid IS NOT NULL');
        $DB->set_field_select(self::T . 'loan', 'returnstaffid', null, 'returnstaffid IS NOT NULL');
        $DB->delete_records(self::T . 'tutor');
        $DB->set_field_select(self::T . 'selfpost', 'createdby', null, 'createdby IS NOT NULL');
        $DB->delete_records(self::T . 'keeper');
        get_file_storage()->delete_area_files($context->id, 'local_oksigeniaayvurenda', proposals::AREA);
        $DB->delete_records(proposals::TABLE);
        $DB->delete_records(notes::TABLE);
        $DB->delete_records(notes::HELP);
        $DB->delete_records(self::T . 'relay');
        $DB->set_field_select(self::T . 'hold', 'createdby', null, 'createdby IS NOT NULL');
        $DB->delete_records(self::T . 'purchasewho');
        $DB->delete_records(self::T . 'sanction');
        $DB->delete_records(self::T . 'formatask');
        $DB->delete_records(self::T . 'keepsake');
        $DB->delete_records(self::T . 'find');
        \cache::make('local_oksigeniaayvurenda', 'bookletcover')->purge();
        $DB->delete_records(self::T . 'booklet');
        $DB->set_field_select(self::T . 'blind', 'readerid', null, 'readerid IS NOT NULL');
        $DB->set_field_select(self::T . 'blind', 'createdby', null, 'createdby IS NOT NULL');
        $DB->delete_records(self::T . 'questreader');
        $DB->execute('UPDATE {' . self::T . "ill} SET readerid = NULL, note = NULL WHERE direction = 'in'");
        $DB->set_field_select(self::T . 'ill', 'createdby', null, 'createdby IS NOT NULL');
        $DB->set_field_select(self::T . 'purchase', 'note', null, "source = 'reader'");
        $DB->set_field_select(self::T . 'purchase', 'decidedby', null, 'decidedby IS NOT NULL');
        $DB->set_field_select(self::T . 'purchaseorder', 'createdby', null, 'createdby IS NOT NULL');
        $DB->set_field_select(self::T . 'stocktake', 'createdby', null, 'createdby IS NOT NULL');
        $DB->set_field_select(self::T . 'stockread', 'userid', null, 'userid IS NOT NULL');
        $DB->set_field_select(self::T . 'withdrawal', 'createdby', null, 'createdby IS NOT NULL');
        $DB->set_field_select(self::T . 'lot', 'createdby', null, 'createdby IS NOT NULL');
        foreach ($DB->get_records(self::T . 'digital', ['kind' => 'voice']) as $voice) {
            \local_oksigeniaayvurenda\local\voices::remove($voice);
        }
        $DB->set_field_select(self::T . 'digital', 'createdby', null, 'createdby IS NOT NULL');
        $DB->delete_records(self::T . 'digitalread');
        $DB->delete_records(self::T . 'voiceconsent');
        $DB->delete_records(self::T . 'voiceinvite');
        get_file_storage()->delete_area_files($context->id, 'local_oksigeniaayvurenda', 'reviewdrawing');
        get_file_storage()->delete_area_files($context->id, 'local_oksigeniaayvurenda', 'reviewvoice');
        $DB->delete_records(self::T . 'review');
        $DB->set_field_select(self::T . 'wish', 'userid', null, 'userid IS NOT NULL');
        $DB->set_field_select(self::T . 'roomread', 'staffid', null, 'staffid IS NOT NULL');
        $DB->set_field_select(self::T . 'wish', 'decidedby', null, 'decidedby IS NOT NULL');
        $DB->set_field_select(self::T . 'readinglist', 'createdby', null, 'createdby IS NOT NULL');
    }

    /**
     * Deletes one user's data.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        if (self::includes_system($contextlist)) {
            self::delete_user((int) $contextlist->get_user()->id);
        }
    }

    /**
     * Deletes the data of several users.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        if ($userlist->get_context()->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        foreach ($userlist->get_userids() as $userid) {
            self::delete_user((int) $userid);
        }
    }

    /**
     * Anonymises the user's readers and takes the user off the loans they handled.
     *
     * @param int $userid
     */
    private static function delete_user(int $userid): void {
        global $DB;
        $now = time();
        foreach ($DB->get_records(self::T . 'reader', ['userid' => $userid], 'id', 'id') as $reader) {
            // The same as when their library erases them.
            \local_oksigeniaayvurenda\local\erasure::reader((int) $reader->id, $now);
        }
        $DB->set_field(self::T . 'loan', 'staffid', null, ['staffid' => $userid]);
        $DB->set_field(self::T . 'loan', 'returnstaffid', null, ['returnstaffid' => $userid]);
        $DB->delete_records(self::T . 'tutor', ['userid' => $userid]);
        // Their suggestions go, with their pictures; those they closed stay, without who closed them.
        foreach ($DB->get_fieldset_select(proposals::TABLE, 'id', 'userid = ?', [$userid]) as $proposalid) {
            get_file_storage()->delete_area_files(
                \context_system::instance()->id,
                'local_oksigeniaayvurenda',
                proposals::AREA,
                (int) $proposalid
            );
        }
        $DB->delete_records(proposals::TABLE, ['userid' => $userid]);
        $DB->set_field(proposals::TABLE, 'doneby', null, ['doneby' => $userid]);
        // The notes they pinned or answered stay for the centre, without who; their questions leave the notes.
        $DB->set_field(notes::TABLE, 'userid', null, ['userid' => $userid]);
        $DB->set_field(notes::HELP, 'userid', null, ['userid' => $userid]);
        foreach ($DB->get_records_select(notes::TABLE, 'questions IS NOT NULL') as $note) {
            $questions = (array) json_decode((string) $note->questions, true);
            $kept = array_values(array_filter($questions, fn($q) => (int) ($q['userid'] ?? 0) !== $userid));
            if (count($kept) !== count($questions)) {
                $DB->set_field(notes::TABLE, 'questions', json_encode($kept, JSON_UNESCAPED_UNICODE), ['id' => $note->id]);
            }
        }
        $DB->set_field(self::T . 'selfpost', 'createdby', null, ['createdby' => $userid]);
        $DB->delete_records(self::T . 'keeper', ['userid' => $userid]);
        $DB->set_field(self::T . 'keeper', 'staffid', null, ['staffid' => $userid]);
        $DB->set_field(self::T . 'hold', 'createdby', null, ['createdby' => $userid]);
        $DB->set_field(self::T . 'purchase', 'decidedby', null, ['decidedby' => $userid]);
        $DB->set_field(self::T . 'sanction', 'createdby', null, ['createdby' => $userid]);
        $DB->set_field(self::T . 'sanction', 'closedby', null, ['closedby' => $userid]);
        $DB->set_field(self::T . 'formatask', 'handledby', null, ['handledby' => $userid]);
        $DB->set_field(self::T . 'purchaseorder', 'createdby', null, ['createdby' => $userid]);
        $DB->set_field(self::T . 'ill', 'createdby', null, ['createdby' => $userid]);
        $DB->set_field(self::T . 'stocktake', 'createdby', null, ['createdby' => $userid]);
        $DB->set_field(self::T . 'stockread', 'userid', null, ['userid' => $userid]);
        $DB->set_field(self::T . 'withdrawal', 'createdby', null, ['createdby' => $userid]);
        $DB->set_field(self::T . 'lot', 'createdby', null, ['createdby' => $userid]);
        $DB->set_field(self::T . 'blind', 'createdby', null, ['createdby' => $userid]);
        // Their voices go, with their files; the permissions noted for their readers too.
        foreach ($DB->get_records(self::T . 'digital', ['kind' => 'voice', 'createdby' => $userid]) as $voice) {
            \local_oksigeniaayvurenda\local\voices::remove($voice);
        }
        $DB->set_field(self::T . 'digital', 'createdby', null, ['createdby' => $userid]);
        $DB->set_field(self::T . 'voiceconsent', 'notedby', null, ['notedby' => $userid]);
        $DB->set_field(self::T . 'voiceinvite', 'invitedby', null, ['invitedby' => $userid]);
        $DB->set_field(self::T . 'review', 'decidedby', null, ['decidedby' => $userid]);
        $DB->set_field(self::T . 'wish', 'userid', null, ['userid' => $userid]);
        $DB->set_field(self::T . 'roomread', 'staffid', null, ['staffid' => $userid]);
        $DB->set_field(self::T . 'wish', 'decidedby', null, ['decidedby' => $userid]);
        $DB->set_field(self::T . 'readinglist', 'createdby', null, ['createdby' => $userid]);
        // Their place in a book and their choices in the library go too, also when they keep their account.
        \local_oksigeniaayvurenda\local\erasure::account_traces($userid);
    }

    /**
     * Whether the user is a reader or handled any loan.
     *
     * @param int $userid
     * @return bool
     */
    private static function has_data(int $userid): bool {
        global $DB;
        if (
            $DB->record_exists_select(proposals::TABLE, 'userid = ? OR doneby = ?', [$userid, $userid])
            || $DB->record_exists(notes::TABLE, ['userid' => $userid])
            || $DB->record_exists(notes::HELP, ['userid' => $userid])
        ) {
            return true;
        }
        if ($DB->record_exists(self::T . 'reader', ['userid' => $userid])) {
            return true;
        }
        if ($DB->record_exists(self::T . 'tutor', ['userid' => $userid])) {
            return true;
        }
        if ($DB->record_exists(self::T . 'selfpost', ['createdby' => $userid])) {
            return true;
        }
        if ($DB->record_exists(self::T . 'keeper', ['userid' => $userid])) {
            return true;
        }
        if ($DB->record_exists(self::T . 'relay', ['userid' => $userid])) {
            return true;
        }
        if ($DB->record_exists(self::T . 'ill', ['createdby' => $userid])) {
            return true;
        }
        if (
            $DB->record_exists(self::T . 'sanction', ['createdby' => $userid]) ||
            $DB->record_exists(self::T . 'sanction', ['closedby' => $userid]) ||
            $DB->record_exists(self::T . 'formatask', ['handledby' => $userid])
        ) {
            return true;
        }
        if ($DB->record_exists(self::T . 'purchase', ['decidedby' => $userid])) {
            return true;
        }
        if ($DB->record_exists(self::T . 'purchaseorder', ['createdby' => $userid])) {
            return true;
        }
        if ($DB->record_exists(self::T . 'hold', ['createdby' => $userid])) {
            return true;
        }
        if (
            $DB->record_exists(self::T . 'stocktake', ['createdby' => $userid]) ||
            $DB->record_exists(self::T . 'stockread', ['userid' => $userid]) ||
            $DB->record_exists(self::T . 'withdrawal', ['createdby' => $userid]) ||
            $DB->record_exists(self::T . 'lot', ['createdby' => $userid]) ||
            $DB->record_exists(self::T . 'blind', ['createdby' => $userid]) ||
            $DB->record_exists(self::T . 'digital', ['createdby' => $userid]) ||
            $DB->record_exists(self::T . 'digitalread', ['userid' => $userid]) ||
            $DB->record_exists(self::T . 'voiceconsent', ['notedby' => $userid]) ||
            $DB->record_exists(self::T . 'voiceinvite', ['invitedby' => $userid]) ||
            $DB->record_exists(self::T . 'review', ['decidedby' => $userid]) ||
            $DB->record_exists(self::T . 'wish', ['userid' => $userid]) ||
            $DB->record_exists(self::T . 'wish', ['decidedby' => $userid]) ||
            $DB->record_exists(self::T . 'roomread', ['staffid' => $userid]) ||
            $DB->record_exists(self::T . 'readinglist', ['createdby' => $userid])
        ) {
            return true;
        }
        return $DB->record_exists_select(
            self::T . 'loan',
            'staffid = :a OR returnstaffid = :b',
            ['a' => $userid, 'b' => $userid]
        );
    }

    /**
     * Whether the approved contexts include the site.
     *
     * @param approved_contextlist $contextlist
     * @return bool
     */
    private static function includes_system(approved_contextlist $contextlist): bool {
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                return true;
            }
        }
        return false;
    }

    /**
     * A loan as exported: the title and code of the copy, and its dates.
     *
     * @param \stdClass $loan
     * @return array
     */
    private static function loan_export(\stdClass $loan): array {
        global $DB;
        $item = $DB->get_record(self::T . 'item', ['id' => $loan->itemid], 'barcode, recordid');
        $title = $item ? $DB->get_field(self::T . 'record', 'title', ['id' => $item->recordid]) : '';
        return [
            'title' => $title,
            'barcode' => $item ? $item->barcode : '',
            'group' => $loan->groupname,
            'loaned' => transform::datetime($loan->timeloaned),
            'due' => transform::datetime($loan->timedue),
            'returned' => $loan->timereturned ? transform::datetime($loan->timereturned) : null,
            'renewals' => $loan->renewals,
            'hours' => (int) ($loan->loanhours ?? 0) ?: null,
            'selfloan' => !empty($loan->postid),
            'selfreturn' => !empty($loan->returnpostid),
            'note' => $loan->returnnote,
            'conditionout' => $loan->conditionout ?? null,
            'conditionin' => $loan->conditionin ?? null,
        ];
    }
}
