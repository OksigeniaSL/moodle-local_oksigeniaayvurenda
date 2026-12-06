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

namespace local_oksigeniaayvurenda\local;

/**
 * The pieces of the screens that have a name of their own (data-oks-anchor="<screen>.<piece>"), and the help each one
 * already has: the task of «How do I…?» that explains it, in the words of its centre, and the guided help that shows
 * it. «I don't understand something» and «Suggestions» know a piece by that name, so a name once given never changes.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class anchors {
    /** @var array[] Each piece: its task in howto::TASKS, its guided help in howto::PIECES ('' for none) and the first step
     *  of the task that says something on that screen (the steps before it say how to get there). */
    public const PIECES = [
        'desk.code' => ['lend', 'desk', 1],
        'desk.reader' => ['profile', 'desk', 0],
        'desk.loan' => ['renew', 'desk', 1],
        'desk.lost' => ['lost', '', 1],
        'desk.notes' => ['giveback', 'desk', 0],
        'add.code' => ['add', 'add', 1],
        'add.callnumber' => ['classify', 'add', 0],
        'record.fix' => ['record', 'record', 1],
        'record.copy' => ['record', 'record', 1],
        'labels.kinds' => ['labels', 'labels', 1],
        'labels.days' => ['labels', 'labels', 1],
        'labels.sheet' => ['labels', 'labels', 1],
        'cards.designs' => ['cards', 'cardprint', 1],
        'cards.go' => ['cards', 'cardprint', 1],
        'late.spans' => ['late', 'late', 1],
        'late.class' => ['late', 'late', 1],
        'late.tell' => ['late', 'late', 1],
        'holds.ready' => ['holds', 'holds', 1],
        'readers.summary' => ['readers', 'readers', 1],
        'readers.person' => ['profile', 'readers', 2],
        'import.drop' => ['import', 'import', 1],
        'import.figures' => ['import', 'import', 1],
        'import.columns' => ['import', 'import', 1],
        'import.go' => ['import', 'import', 1],
        'reports.sheets' => ['reports', 'reports', 1],
        'reports.periods' => ['reports', 'reports', 1],
        'weed.reasons' => ['weed', 'weed', 1],
        'weed.refine' => ['weed', 'weed', 1],
        'weed.box' => ['weed', 'weed', 1],
        'rules.card' => ['rules', 'rules', 1],
        'voices.licence' => ['voices', 'voices', 1],
        'voices.reach' => ['voices', 'voices', 1],
        'voices.approve' => ['voices', 'voices', 1],
        'places.plate' => ['places', '', 0],
        'places.move' => ['places', '', 0],
        'voice.record' => ['staffvoice', '', 1],
        'voice.pause' => ['staffvoice', '', 1],
        'voice.trim' => ['staffvoice', '', 1],
        'voice.polish' => ['staffvoice', '', 1],
        'voice.upload' => ['staffvoice', '', 1],
        'menu.more' => ['helpme', '', 0],
        'myclass.challenge' => ['myclass', 'myclass', 1],
    ];

    /** The scope of a centre, as the shared pieces of the kit keep it. */
    private const SCOPE = 'entity:';

    /**
     * The help of every named piece, as «I don't understand something» shows it: a title, the steps that matter on that
     * screen and, where there is one, the address of its guided help. In the words of the centre, when the scope says
     * which one.
     *
     * @param string $scope The scope of the page (self::scope()); '' when it is not known.
     * @return array[] By the name of the piece: titulo, texto and, if it has one, pasos.
     */
    public static function helps(string $scope = ''): array {
        $entityid = self::entity($scope);
        $library = $entityid ? self::library_of($entityid) : null;
        $say = fn(string $key) => $entityid ? skins::say($entityid, $key) : get_string($key, 'local_oksigeniaayvurenda');
        $out = [];
        foreach (self::PIECES as $name => [$task, $piece, $from]) {
            $steps = array_slice(array_map('trim', explode('|', $say('howto' . $task . 'steps'))), $from);
            $help = ['titulo' => $say('howto' . $task), 'texto' => self::sentences($steps)];
            if ($piece !== '' && (!$library || howto::playable($piece, $library))) {
                $help['pasos'] = (new \moodle_url('/local/oksigeniaayvurenda/help.php', array_filter([
                    'library' => $library->slug ?? '',
                    'piece' => $piece,
                ])))->out(false);
            }
            $out[$name] = $help;
        }
        return $out;
    }

    /**
     * Steps as a paragraph: each one a sentence.
     *
     * @param string[] $steps
     * @return string
     */
    public static function sentences(array $steps): string {
        $out = [];
        foreach ($steps as $step) {
            if ($step === '') {
                continue;
            }
            $out[] = preg_match('/[.!?…]$/u', $step) ? $step : $step . '.';
        }
        return implode(' ', $out);
    }

    /**
     * The scope of a page for someone: the centre of the library the page is about, if they work there. A page of no
     * library of theirs has none of a centre, and a shared site never puts it with the whole site: it gets a scope of
     * its own that nobody reads but whoever looks after the site.
     *
     * @param int $userid
     * @param string $page The address of the page, with its query.
     * @return string
     */
    public static function scope(int $userid, string $page): string {
        $query = [];
        parse_str((string) parse_url($page, PHP_URL_QUERY), $query);
        $ref = isset($query['library']) && is_string($query['library']) ? clean_param($query['library'], PARAM_ALPHANUMEXT) : '';
        $library = catalogue::library($ref);
        if ($library && improve::works_here($library, $userid)) {
            return self::SCOPE . (int) $library->entityid;
        }
        foreach (keepers::libraries($userid) as $kept) {
            return self::SCOPE . (int) $kept->entityid;
        }
        $entities = access::entities('local/oksigeniaayvurenda:desk', $userid);
        if (count($entities) === 1) {
            return self::SCOPE . (int) reset($entities);
        }
        return self::SCOPE . '0';
    }

    /**
     * Who answers in a scope: whoever manages the library of that centre (the role «Responsable», or a manager there), not
     * the teachers who keep a classroom library, who ask. None means the tool's usual people.
     *
     * @param string $scope
     * @return int[]
     */
    public static function people(string $scope): array {
        $entityid = self::entity($scope);
        if (!$entityid) {
            return [];
        }
        $users = get_users_by_capability(
            access::context($entityid),
            'local/oksigeniaayvurenda:manage',
            'u.id, u.suspended',
            'u.id ASC'
        );
        $ids = [];
        foreach ($users as $user) {
            if (!$user->suspended && !isguestuser($user)) {
                $ids[] = (int) $user->id;
            }
        }
        return $ids;
    }

    /**
     * The scope of a centre.
     *
     * @param int $entityid
     * @return string
     */
    public static function of_entity(int $entityid): string {
        return self::SCOPE . $entityid;
    }

    /**
     * The centre of a scope.
     *
     * @param string $scope
     * @return int 0 for none.
     */
    public static function entity(string $scope): int {
        return strpos($scope, self::SCOPE) === 0 ? (int) substr($scope, strlen(self::SCOPE)) : 0;
    }

    /**
     * The first library of a centre, whose name and skin the help goes by.
     *
     * @param int $entityid
     * @return \stdClass|null
     */
    private static function library_of(int $entityid): ?\stdClass {
        global $DB;
        $libraries = $DB->get_records('local_oksigeniaayvurenda_library', ['entityid' => $entityid], 'id ASC', '*', 0, 1);
        return $libraries ? reset($libraries) : null;
    }
}
