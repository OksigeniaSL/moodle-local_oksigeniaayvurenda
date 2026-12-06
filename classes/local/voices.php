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
 * «Do you want to give this book a voice?»: recordings of readers reading a book aloud.
 *
 * @package    local_oksigeniaayvurenda
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_oksigeniaayvurenda\local;

use local_oksigeniaayvurenda\core\digital_rules;

/**
 * A voice is personal data. Whoever records hears it, and so do their tutors this year and the library staff; nobody
 * else until a tutor or the library approves it, and then, for a minor, only with the family's permission noted by the
 * centre; an adult decides by themselves. Whoever recorded it removes it whenever they want, and the centre keeps voices
 * only for the days it sets. Voices never leave the site: they are not in the daily copy nor sent anywhere.
 */
final class voices {
    /** @var string Prefix of the plugin tables. */
    private const T = 'local_oksigeniaayvurenda_';

    /** @var int Days a voice is kept when the centre sets nothing: two school years. */
    public const KEEPDAYS = 730;

    /** @var int Days a family has to use the link they were sent. */
    public const INVITEDAYS = 14;

    /** @var int Days a family's link still opens after they recorded with it. */
    public const USEDDAYS = 2;

    /** @var string[] Whom a family may let hear their voice, beyond the teacher who invited them and the library. */
    public const FAMILYAUDIENCES = ['class', 'students', 'families', 'public'];

    /**
     * @var array Who hears a voice, step by step, each step reaching everyone the one before reaches: nobody beyond who
     * recorded it, their tutors and the library; their class; the whole centre, students and staff; its families too;
     * anyone, also without an account, when what is read is free.
     */
    public const REACH = [
        'none' => [],
        'class' => ['class'],
        'centre' => ['students', 'staff'],
        'families' => ['students', 'staff', 'families'],
        'public' => ['students', 'staff', 'families', 'public'],
    ];

    /**
     * @var string How the name of a soft sound comes in a request: with its digits, for «piano2» read as letters alone was
     * «piano», which is none, and every sound of music with a number was kept as no sound at all (1.9.0 to 1.20.0).
     */
    public const BACKDROPPARAM = PARAM_ALPHANUM;

    /** @var int Longest signature. */
    public const SIGNATURE = 60;

    /** @var string[] The soft sounds a reading may have under it, in the art package's «fondos», each an ogg and an m4a. */
    public const BACKDROPS = ['noche', 'amanecer', 'bosque', 'mar', 'lluvia', 'tormenta', 'verano', 'hogar', 'fuego',
        'musica', 'piano1', 'piano2', 'piano3', 'celta1', 'celta2', 'celta3', 'eterea1', 'eterea2', 'jazz1', 'jazz2'];

    /**
     * @var string[] The soft sounds that are music: a voice covers music more than rain or the sea, so they sound 18 dB
     * under it and not 30 (Enrique, 28 Nov 2026, by ear).
     */
    public const MUSIC = ['musica', 'piano1', 'piano2', 'piano3', 'celta1', 'celta2', 'celta3', 'eterea1', 'eterea2', 'jazz1',
        'jazz2'];

    /** @var int How much louder music plays than the other soft sounds, in dB. */
    public const MUSICLIFT = 12;

    /** @var int The last chapter a reading may have. */
    public const LASTPART = 300;

    /**
     * Keeps a recording of a reader, waiting for approval.
     *
     * @param \stdClass $library
     * @param int $recordid
     * @param int $readerid 0 for the staff who record without being readers.
     * @param int $userid
     * @param string $path
     * @param string $title What it is: a chapter, some pages.
     * @param string $extension Of the recording as the browser made it: webm, ogg or m4a.
     * @param int|null $now
     * @param string $signature How its author wants it signed, if at all.
     * @param int|null $part Which part of the book, for a reading in parts: 0 the opening, from 1 the chapters.
     * @param string|null $backdrop The soft sound under this part, '' none; null takes the one of the part before.
     * @param int $seconds How long it lasts, as the recorder measured it; 0 if it does not know.
     * @return int
     */
    public static function record(
        \stdClass $library,
        int $recordid,
        int $readerid,
        int $userid,
        string $path,
        string $title,
        string $extension = 'webm',
        ?int $now = null,
        string $signature = '',
        ?int $part = null,
        ?string $backdrop = null,
        int $seconds = 0
    ): int {
        global $DB;
        plans::require((int) $library->entityid, 'voices');
        $extension = in_array($extension, ['webm', 'ogg', 'm4a'], true) ? $extension : 'webm';
        $part = $part !== null && $part >= 0 && $part <= self::LASTPART && $userid ? $part : null;
        if ($part !== null && trim($title) === '') {
            $title = self::part_title($part);
        }
        $id = digital::add_file(
            $library,
            $recordid,
            $path,
            'voz-' . $recordid . '-' . ($now ?? time()) . '.' . $extension,
            ['title' => $title, 'licence' => 'rights', 'audience' => []],
            $userid,
            $now
        );
        // The signature waits for approval like the voice: nobody sees it before someone has read it.
        $DB->update_record(self::T . 'digital', (object) ['id' => $id, 'kind' => 'voice', 'format' => 'audio',
            'status' => 'pending', 'readerid' => $readerid ?: null, 'audience' => '',
            'signature' => self::signature($signature), 'deletetoken' => bin2hex(random_bytes(24)), 'part' => $part,
            // A recording lasts twenty minutes at most, and a little more with its pauses' rounding.
            'seconds' => $seconds > 0 ? min($seconds, 25 * 60) : null]);
        if ($part !== null) {
            // Each part has its sound (Enrique, 21 Nov 2026); unchosen, the one of the part before it.
            self::set_backdrop($id, $library, $userid, $backdrop ?? self::backdrop_before($recordid, $library, $userid, $part));
        }
        // A book read in parts says it arrived once a sitting, not once a chapter (twelve chapters were twelve messages),
        // also when whoever reads approves each part before recording the next.
        $sitting = $part !== null && $DB->record_exists_select(
            self::T . 'digital',
            "entityid = :entityid AND recordid = :recordid AND kind = 'voice' AND createdby = :userid AND part IS NOT NULL
                AND id <> :id AND timecreated >= :since",
            ['entityid' => $library->entityid, 'recordid' => $recordid, 'userid' => $userid, 'id' => $id,
                'since' => ($now ?? time()) - 12 * HOURSECS]
        );
        if ($userid && !$sitting) {
            self::tell_received(digital::get($id, $library), $userid);
        }
        return $id;
    }

    /**
     * The text to read from while recording: the record's first EPUB, or else its first PDF, that someone may open.
     *
     * @param int $recordid
     * @param \stdClass $library
     * @param array $viewer As digital::viewer() gives it.
     * @return \stdClass|null
     */
    public static function text_of(int $recordid, \stdClass $library, array $viewer): ?\stdClass {
        $found = null;
        foreach (digital::of_record($recordid, $library, $viewer) as $item) {
            if ($item->kind === 'file' && $item->status === 'published' && in_array($item->format, ['epub', 'pdf'], true)) {
                if ($item->format === 'epub') {
                    return $item;
                }
                $found = $found ?? $item;
            }
        }
        return $found;
    }

    /**
     * The link that deletes a voice without logging in or asking anyone.
     *
     * @param \stdClass $item
     * @return string
     */
    public static function forget_url(\stdClass $item): string {
        return (new \moodle_url('/local/oksigeniaayvurenda/forget.php', ['t' => $item->deletetoken]))->out(false);
    }

    /**
     * The voice of a delete link.
     *
     * @param string $token
     * @return \stdClass|null
     */
    public static function by_token(string $token): ?\stdClass {
        global $DB;
        if (!preg_match('/^[0-9a-f]{48}$/', $token)) {
            return null;
        }
        return $DB->get_record(self::T . 'digital', ['deletetoken' => $token, 'kind' => 'voice']) ?: null;
    }

    /**
     * Tells whoever recorded a voice that it was received, with the link that deletes it.
     *
     * @param \stdClass $item
     * @param int $userid
     * @return bool
     */
    public static function tell_received(\stdClass $item, int $userid): bool {
        global $DB;
        $user = \core_user::get_user($userid);
        if (!$user || $user->deleted) {
            return false;
        }
        $language = force_current_language((string) $user->lang);
        $title = (string) $DB->get_field(self::T . 'record', 'title', ['id' => $item->recordid]);
        // The book's page, in a library of its centre.
        $slug = (string) $DB->get_field_select(self::T . 'library', 'slug', 'entityid = ?', [$item->entityid], IGNORE_MULTIPLE);
        $subject = get_string('voicereceivedsubject', 'local_oksigeniaayvurenda', $title);
        $sent = notices::send(
            'voicereceived',
            $user,
            $subject,
            get_string('voicereceivedbody', 'local_oksigeniaayvurenda', ['title' => $title, 'link' => self::forget_url($item)]),
            $slug !== '' ? (new \moodle_url('/local/oksigeniaayvurenda/record.php', ['library' => $slug, 'id' => $item->recordid]))
                ->out(false) : '',
            $title,
            // Signed by the library, as every other notice: not by «Do not reply».
            (string) (mail::main_library((int) $item->entityid)->name ?? ''),
            self::received_mail($item, $title, $subject) + ['prefs' => true, 'entityid' => (int) $item->entityid]
        );
        force_current_language($language);
        return $sent;
    }

    /**
     * Tells whoever recorded a voice that it sounds in the library now, with the way to hear it.
     *
     * @param \stdClass $item
     * @param \stdClass $library
     * @return bool
     */
    private static function tell_published(\stdClass $item, \stdClass $library): bool {
        global $DB;
        $user = \core_user::get_user((int) $item->createdby);
        if (!$user || $user->deleted || $user->suspended) {
            return false;
        }
        $language = force_current_language((string) $user->lang);
        $title = (string) $DB->get_field(self::T . 'record', 'title', ['id' => $item->recordid]);
        $reading = $item->part !== null;
        $url = (new \moodle_url(
            '/local/oksigeniaayvurenda/' . ($reading ? 'read.php' : 'record.php'),
            ['library' => $library->slug, 'id' => $reading ? (int) $item->id : (int) $item->recordid]
        ))->out(false);
        $str = fn(string $key, $a = null) => get_string($key, 'local_oksigeniaayvurenda', $a);
        $subject = $str('voicepublishedsubject', $title);
        $main = mail::main_library((int) $item->entityid);
        $sent = notices::send(
            'voicepublished',
            $user,
            $subject,
            $str('voicepublishedbody', ['title' => $title, 'link' => $url]),
            $url,
            $title,
            (string) ($main->name ?? $library->name),
            // The book that sounds now, with its cover, and the button that plays it.
            [
                'library' => $main ?? $library,
                'entityid' => (int) $item->entityid,
                'preheader' => $str('voicepublishedlead'),
                'hello' => $str('mailhello', $user->firstname),
                'heading' => $subject,
                'lead' => [$str('voicepublishedlead')],
                'book' => mail::book((int) $item->recordid, $title, catalogue::authors_of((int) $item->recordid)),
                'button' => ['url' => $url, 'text' => $str('voicepublishedbutton')],
                'why' => $str('mailwhyvoice'),
                'prefs' => true,
            ]
        );
        force_current_language($language);
        return $sent;
    }

    /**
     * Sends a family, once, the link that deletes what they recorded; the address is not kept.
     *
     * @param \stdClass $item
     * @param string $email
     * @return bool
     */
    public static function email_family(\stdClass $item, string $email): bool {
        global $DB;
        // Nobody is written to from someone's practice library.
        if (!validate_email($email) || practice::is((int) $item->entityid)) {
            return false;
        }
        $title = (string) $DB->get_field(self::T . 'record', 'title', ['id' => $item->recordid]);
        $to = clone \core_user::get_noreply_user();
        $to->email = $email;
        $to->firstname = '';
        $to->lastname = '';
        $to->mailformat = 1;
        $subject = get_string('voicereceivedsubject', 'local_oksigeniaayvurenda', $title);
        return (bool) email_to_user(
            $to,
            mail::from((string) (mail::main_library((int) $item->entityid)->name ?? '')),
            $subject,
            get_string('voicereceivedbody', 'local_oksigeniaayvurenda', ['title' => $title, 'link' => self::forget_url($item)]),
            mail::html(self::received_mail($item, $title, $subject))
        );
    }

    /**
     * What the e-mail about a voice just received says.
     *
     * @param \stdClass $item
     * @param string $title
     * @param string $subject
     * @return array For mail::html().
     */
    private static function received_mail(\stdClass $item, string $title, string $subject): array {
        $str = fn(string $key) => get_string($key, 'local_oksigeniaayvurenda');
        return [
            'library' => mail::main_library((int) $item->entityid),
            'entityid' => (int) $item->entityid,
            'heading' => $subject,
            'lead' => [$str('voicereceivedlead')],
            'book' => mail::book((int) $item->recordid, $title),
            'quiet' => ['hint' => $str('voicereceivedforgethint'), 'url' => self::forget_url($item),
                'text' => $str('voicereceivedforget')],
            'why' => $str('mailwhyvoice'),
        ];
    }

    /**
     * How many days the centre keeps voices; 0 is until whoever recorded them deletes them.
     *
     * @param int $entityid
     * @return int
     */
    public static function keepdays(int $entityid): int {
        global $DB;
        $settings = json_decode((string) $DB->get_field(self::T . 'entity', 'settings', ['id' => $entityid]), true) ?: [];
        return max(0, (int) ($settings['voicekeepdays'] ?? self::KEEPDAYS));
    }

    /**
     * Whether someone hears a voice: its recorder, their tutors and the library staff always; others, once approved,
     * if it is for them, and for a minor only with the family's permission.
     *
     * @param \stdClass $item
     * @param array $viewer As digital::viewer() gives it.
     * @param \Closure|null $once Keeps what is asked of the same reader or class within one look (audible()).
     * @return bool
     */
    public static function can_hear(\stdClass $item, array $viewer, ?\Closure $once = null): bool {
        $once = $once ?? fn(string $key, callable $ask) => $ask();
        $userid = (int) ($viewer['userid'] ?? 0);
        if (
            $viewer['who'] === 'desk' || ($userid && (int) $item->createdby === $userid)
                || $once('t' . $item->entityid . '/' . (int) $item->readerid, fn() => self::tutors($item, $userid))
                || self::inviter($item, $userid)
        ) {
            return true;
        }
        if ($item->status !== 'published' || !$once('m' . (int) $item->readerid, fn() => self::may_share($item))) {
            return false;
        }
        // The class is an audience of voices only, which digital::audience() leaves out.
        if (
            in_array('class', explode(',', (string) $item->audience), true)
                && $once('c' . (int) $item->classyearid . '/' . $item->classgroup, fn() => self::in_class($item, $viewer))
        ) {
            return true;
        }
        return digital_rules::can_see(
            digital::audience($item),
            json_decode((string) $item->stages, true) ?: [],
            $viewer['who'],
            $viewer['stage']
        );
    }

    /**
     * One more listen of a voice heard for a while by someone other than who recorded it: once per visit and day, and
     * never who. A voice still waiting for its approval is not heard yet.
     *
     * @param \stdClass $item
     * @param int $userid Who heard it; 0 without an account (the family's link).
     * @param \stdClass|null $session Where the voices already counted in this visit are kept (Moodle's session); null
     *     where there is none.
     * @param int|null $now
     * @return bool Whether it was counted.
     */
    public static function heard(\stdClass $item, int $userid, ?\stdClass $session = null, ?int $now = null): bool {
        global $DB;
        if ($item->kind !== 'voice' || $item->status !== 'published' || ($userid && (int) $item->createdby === $userid)) {
            return false;
        }
        if ($session !== null) {
            $day = (int) floor(($now ?? time()) / DAYSECS);
            $counted = (array) ($session->ayvheard ?? []);
            if (($counted[(int) $item->id] ?? null) === $day) {
                return false;
            }
            $counted[(int) $item->id] = $day;
            $session->ayvheard = $counted;
        }
        $DB->execute('UPDATE {' . self::T . 'digital} SET listens = listens + 1 WHERE id = ?', [(int) $item->id]);
        return true;
    }

    /**
     * A voice and the rest of its reading, in the book's order: the newest take of each part that $keep lets through,
     * published, so that a reading in parts is heard whole wherever it sounds (the little ones' shelf, the moment, the
     * family's link), not its opening alone. A voice that is not a part, alone.
     *
     * @param \stdClass $voice
     * @param callable $keep Whether a part may be heard here.
     * @return \stdClass[]
     */
    public static function sequence(\stdClass $voice, callable $keep): array {
        global $DB;
        if ($voice->part === null || !$voice->createdby) {
            return $keep($voice) ? [$voice] : [];
        }
        $parts = $DB->get_records_select(
            self::T . 'digital',
            "entityid = :entityid AND recordid = :recordid AND kind = 'voice' AND status = 'published' AND createdby = :userid
                AND part IS NOT NULL",
            ['entityid' => $voice->entityid, 'recordid' => $voice->recordid, 'userid' => $voice->createdby],
            'part, timecreated DESC, id DESC'
        );
        $out = [];
        foreach ($parts as $part) {
            if (!isset($out[(int) $part->part]) && $keep($part)) {
                $out[(int) $part->part] = $part;
            }
        }
        return array_values($out);
    }

    /**
     * The voices someone hears out of many, asking once what is the same for all of them (whose they are, their class):
     * a reading in thirty parts is not thirty times the same questions.
     *
     * @param \stdClass[] $items
     * @param array $viewer As digital::viewer() gives it.
     * @return \stdClass[]
     */
    public static function audible(array $items, array $viewer): array {
        $memo = [];
        $once = function (string $key, callable $ask) use (&$memo) {
            if (!array_key_exists($key, $memo)) {
                $memo[$key] = $ask();
            }
            return $memo[$key];
        };
        return array_values(array_filter($items, fn($item) => self::can_hear($item, $viewer, $once)));
    }

    /**
     * Whether someone may approve a voice, or note a family's permission: the library staff, or a tutor of the reader.
     *
     * @param \stdClass $item
     * @param int $userid
     * @return bool
     */
    public static function can_approve(\stdClass $item, int $userid): bool {
        return access::can('local/oksigeniaayvurenda:desk', (int) $item->entityid, $userid)
            || self::tutors($item, $userid) || self::inviter($item, $userid);
    }

    /**
     * Approves a voice: who may hear it now, and the licence of what was read.
     *
     * @param int $id
     * @param \stdClass $library
     * @param array $data licence, audience.
     * @param int|null $now
     */
    public static function approve(int $id, \stdClass $library, array $data, ?int $now = null): void {
        global $DB, $USER;
        $item = digital::get($id, $library);
        $licence = in_array($data['licence'] ?? '', digital_rules::LICENCES, true) ? $data['licence'] : 'rights';
        // Nobody beyond the recorder and their teachers unless it may be shared, and then only whom was chosen.
        $wanted = (array) ($data['audience'] ?? []);
        $share = self::may_share($item);
        $audience = $share ? digital_rules::audience($wanted, $licence) : [];
        // One class: the group this school year of the student it is about.
        $class = $share && in_array('class', $wanted, true) ? self::class_of($item) : null;
        if ($class) {
            array_unshift($audience, 'class');
        }
        $invite = $DB->get_record(self::T . 'voiceinvite', ['digitalid' => $id]);
        if ($invite) {
            $audience = array_values(array_intersect($audience, self::invite_allows($invite)));
        }
        // Whoever recorded hears that it sounds now: once a reading (its first part approved in a while), never for their
        // own approval, and never again when an approved voice is approved anew.
        $tell = $item->status === 'pending' && $item->createdby && (int) $item->createdby !== (int) ($USER->id ?? 0)
            && !($item->part !== null && $DB->record_exists_select(
                self::T . 'digital',
                "entityid = :entityid AND recordid = :recordid AND kind = 'voice' AND createdby = :userid AND part IS NOT NULL
                    AND status = 'published' AND id <> :id AND timemodified >= :since",
                ['entityid' => $library->entityid, 'recordid' => $item->recordid, 'userid' => $item->createdby, 'id' => $id,
                    'since' => ($now ?? time()) - 12 * HOURSECS]
            ));
        $class = in_array('class', $audience, true) ? $class : null;
        digital::update($id, $library, ['title' => $item->title, 'licence' => $licence, 'download' => 0], $now);
        $DB->update_record(self::T . 'digital', (object) ['id' => $id, 'status' => 'published',
            'audience' => implode(',', $audience), 'classyearid' => $class ? $class['yearid'] : null,
            'classgroup' => $class ? $class['group'] : null,
            'signature' => array_key_exists('signature', $data) ? self::signature((string) $data['signature'])
                : $item->signature]);
        \local_oksigeniaayvurenda\event\voice_published::fire((int) $library->entityid, $id);
        if ($tell) {
            self::tell_published($item, $library);
        }
        // The book has had a voice since it was recorded, and keeps it in its challenges' squares if the voice goes.
        if ($audience) {
            $DB->set_field_select(
                self::T . 'record',
                'timevoiced',
                (int) $item->timecreated,
                'id = :id AND (timevoiced IS NULL OR timevoiced > :since)',
                ['id' => $item->recordid, 'since' => $item->timecreated]
            );
        }
        // A part read again replaces, once approved, what was recorded of that part before; a newer one still waits.
        if ($item->part !== null && $item->createdby) {
            $older = $DB->get_records_select(
                self::T . 'digital',
                "entityid = :entityid AND recordid = :recordid AND kind = 'voice' AND createdby = :userid AND part = :part
                    AND id <> :id AND (timecreated < :time OR (timecreated = :same AND id < :before))",
                ['entityid' => $library->entityid, 'recordid' => $item->recordid, 'userid' => $item->createdby,
                    'part' => $item->part, 'id' => $id, 'time' => $item->timecreated, 'same' => $item->timecreated,
                    'before' => $id]
            );
            foreach ($older as $old) {
                // Whoever was listening keeps their place: it moves to the part that replaces this one, and a place in it
                // («which part:second») points to the new one.
                foreach ($DB->get_records(self::T . 'digitalread', ['digitalid' => $old->id]) as $place) {
                    $DB->delete_records(self::T . 'digitalread', ['digitalid' => $id, 'userid' => $place->userid]);
                    $DB->update_record(self::T . 'digitalread', (object) ['id' => $place->id, 'digitalid' => $id,
                        'position' => preg_replace('/^' . (int) $old->id . ':/', $id . ':', (string) $place->position)]);
                }
                $reading = $DB->get_fieldset_select(
                    self::T . 'digital',
                    'id',
                    "entityid = :entityid AND recordid = :recordid AND kind = 'voice' AND createdby = :userid AND part IS NOT NULL",
                    ['entityid' => $library->entityid, 'recordid' => $item->recordid, 'userid' => $item->createdby]
                );
                [$in, $params] = $DB->get_in_or_equal($reading, SQL_PARAMS_NAMED, 'rp');
                $pointing = $DB->get_records_select(
                    self::T . 'digitalread',
                    "digitalid $in AND " . $DB->sql_like('position', ':was'),
                    $params + ['was' => (int) $old->id . ':%']
                );
                foreach ($pointing as $place) {
                    $second = substr((string) $place->position, strlen((string) (int) $old->id));
                    $DB->set_field(self::T . 'digitalread', 'position', $id . $second, ['id' => $place->id]);
                }
                self::remove($old);
            }
        }
        // The home's board tells of a new voice now, not within the hour its moments are kept.
        moments::changed((int) $library->entityid);
    }

    /**
     * A signature as it is kept: trimmed and short, or nothing.
     *
     * @param string $signature
     * @return string|null
     */
    public static function signature(string $signature): ?string {
        $signature = trim(preg_replace('/\s+/u', ' ', $signature));
        return $signature === '' ? null : \core_text::substr($signature, 0, self::SIGNATURE);
    }

    /**
     * The student a voice is about: whoever recorded it, if a student, or the one whose family was invited.
     *
     * @param \stdClass $item
     * @return int Reader id, or 0.
     */
    public static function child(\stdClass $item): int {
        global $DB;
        if ($item->readerid && $DB->get_field(self::T . 'reader', 'readertype', ['id' => $item->readerid]) === 'student') {
            return (int) $item->readerid;
        }
        $invite = self::invite_of((int) $item->id);
        return $invite && $invite->readerid ? (int) $invite->readerid : 0;
    }

    /**
     * The group this school year of a student.
     *
     * @param int $readerid
     * @param int $entityid
     * @return array|null yearid, group.
     */
    public static function group_of(int $readerid, int $entityid): ?array {
        global $DB;
        if (!$readerid) {
            return null;
        }
        $year = years::around($entityid, time());
        $group = $DB->get_field(
            self::T . 'member',
            'groupname',
            ['readerid' => $readerid, 'yearid' => $year->id],
            IGNORE_MULTIPLE
        );
        return $group ? ['yearid' => (int) $year->id, 'group' => (string) $group] : null;
    }

    /**
     * The class a voice could be kept to: the group of the student it is about.
     *
     * @param \stdClass $item
     * @return array|null yearid, group.
     */
    public static function class_of(\stdClass $item): ?array {
        return self::group_of(self::child($item), (int) $item->entityid);
    }

    /**
     * What a centre lets families choose with their link, and «their class» only when the link is for a student with
     * a group.
     *
     * @param \stdClass $invite
     * @return string[]
     */
    public static function family_options(\stdClass $invite): array {
        global $DB;
        $settings = json_decode((string) $DB->get_field(self::T . 'entity', 'settings', ['id' => $invite->entityid]), true) ?: [];
        $options = array_values(array_intersect(self::FAMILYAUDIENCES, (array) ($settings['voicefamilyoptions'] ??
            self::FAMILYAUDIENCES)));
        if (!self::group_of((int) $invite->readerid, (int) $invite->entityid)) {
            $options = array_values(array_diff($options, ['class']));
        }
        return $options;
    }

    /**
     * Whether a voice may be heard beyond its recorder and their teachers: an adult's always; a minor's, with the
     * family's permission noted and not taken back.
     *
     * @param \stdClass $item
     * @return bool
     */
    public static function may_share(\stdClass $item): bool {
        global $DB;
        if (!$item->readerid) {
            return true;
        }
        $reader = $DB->get_record(self::T . 'reader', ['id' => $item->readerid]);
        return !$reader || !self::minor($reader) || self::has_permission((int) $item->readerid);
    }

    /**
     * Whether a reader is young enough for their family to decide who hears their voice: up to fourteen, as their age
     * band says (the one the centre gave them, or what their stage and group tell), whatever kind of reader they are
     * (priv-menores 7). From fifteen on, and grown-ups, decide for themselves.
     *
     * @param \stdClass $reader
     * @param int|null $now
     * @return bool
     */
    public static function minor(\stdClass $reader, ?int $now = null): bool {
        global $DB;
        $band = (string) ($reader->band ?? '');
        if (in_array($band, cards::BANDS, true)) {
            return $band !== 'skysober';
        }
        $year = years::around((int) $reader->entityid, $now ?? time());
        $member = $DB->get_record(
            self::T . 'member',
            ['readerid' => $reader->id, 'yearid' => $year->id],
            'id, groupname, stage',
            IGNORE_MULTIPLE
        );
        $settings = json_decode((string) $DB->get_field(self::T . 'entity', 'settings', ['id' => $reader->entityid]), true) ?: [];
        // A child who comes to a public library as a reader of their own counts by their stage, not by their type.
        $student = $reader->readertype === 'student' || ($member && (string) $member->stage !== '');
        $as = $student ? (object) ['readertype' => 'student', 'entityid' => $reader->entityid, 'band' => null] : $reader;
        [$guess] = cards::base(
            $as,
            $member ? (string) $member->stage : '',
            $member ? (string) $member->groupname : '',
            $settings
        );
        return in_array($guess, ['flower', 'sky'], true);
    }

    /**
     * Whether a reader's family gave permission to share their voice.
     *
     * @param int $readerid
     * @return bool
     */
    public static function has_permission(int $readerid): bool {
        global $DB;
        return $DB->record_exists(self::T . 'voiceconsent', ['readerid' => $readerid, 'timerevoked' => null]);
    }

    /**
     * Notes a family's permission, or takes it back; taking it back makes the reader's voices private again.
     *
     * @param int $readerid
     * @param bool $given
     * @param int $userid Who notes it.
     * @param int|null $now
     */
    public static function permission(int $readerid, bool $given, int $userid, ?int $now = null): void {
        global $DB;
        $now = $now ?? time();
        if ($given && !self::has_permission($readerid)) {
            $DB->insert_record(self::T . 'voiceconsent', ['readerid' => $readerid, 'notedby' => $userid ?: null,
                'timecreated' => $now]);
        } else if (!$given) {
            $DB->set_field(self::T . 'voiceconsent', 'timerevoked', $now, ['readerid' => $readerid, 'timerevoked' => null]);
            $DB->set_field(self::T . 'digital', 'audience', '', ['readerid' => $readerid, 'kind' => 'voice']);
        }
        $entityid = (int) $DB->get_field(self::T . 'reader', 'entityid', ['id' => $readerid]);
        \local_oksigeniaayvurenda\event\voice_consent_changed::fire($entityid, $readerid, ['what' => $given ? 'given' : 'revoked']);
    }

    /**
     * Voices waiting for someone to approve them, or those of a record that someone hears.
     *
     * @param \stdClass $library
     * @param int $userid
     * @return \stdClass[] With the record's title.
     */
    public static function pending(\stdClass $library, int $userid): array {
        global $DB;
        $rows = $DB->get_records_sql(
            "SELECT d.*, r.title AS booktitle
               FROM {" . self::T . "digital} d
               JOIN {" . self::T . "record} r ON r.id = d.recordid
              WHERE d.entityid = :entityid AND d.kind = 'voice' AND d.status = 'pending'
           ORDER BY d.timecreated, d.id",
            ['entityid' => $library->entityid]
        );
        return array_values(array_filter($rows, fn($row) => self::can_approve($row, $userid)));
    }

    /**
     * Ayvu rande, the spring of words: the approved voices of a library that someone may hear, newest first, by record.
     *
     * @param \stdClass $library
     * @param array $viewer As digital::viewer() gives it.
     * @param int $page
     * @return array records (id, title, cover, voices), and more.
     */
    public static function spring(\stdClass $library, array $viewer, int $page = 0): array {
        global $DB;
        // By record, the one with the newest voice first, and only as far as this page needs: a book read in thirty parts
        // is thirty voices, and a cut at the newest thousand voices left the older readings out of every page.
        $per = 20;
        $wanted = ($page + 1) * $per + 1;
        $records = [];
        $books = $DB->get_recordset_sql(
            "SELECT d.recordid, MAX(d.timecreated) AS latest
               FROM {" . self::T . "digital} d
              WHERE d.entityid = :entityid AND d.kind = 'voice' AND d.status = 'published'
           GROUP BY d.recordid
           ORDER BY latest DESC, d.recordid DESC",
            ['entityid' => $library->entityid]
        );
        $batch = [];
        $look = function (array $ids) use (&$records, $DB, $library, $viewer) {
            [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'sr');
            $rows = $DB->get_records_sql(
                "SELECT d.*, r.title AS booktitle
                   FROM {" . self::T . "digital} d
                   JOIN {" . self::T . "record} r ON r.id = d.recordid
                  WHERE d.entityid = :entityid AND d.kind = 'voice' AND d.status = 'published' AND d.recordid $in
               ORDER BY d.timecreated DESC, d.id DESC",
                ['entityid' => $library->entityid] + $params
            );
            $found = [];
            foreach ($rows as $row) {
                if (self::can_hear($row, $viewer)) {
                    $id = (int) $row->recordid;
                    $found[$id] = $found[$id] ?? ['id' => $id, 'title' => $row->booktitle, 'voices' => []];
                    $found[$id]['voices'][] = $row;
                }
            }
            foreach ($ids as $id) {
                if (isset($found[$id])) {
                    $records[$id] = $found[$id];
                }
            }
        };
        foreach ($books as $book) {
            $batch[] = (int) $book->recordid;
            if (count($batch) === 50) {
                $look($batch);
                $batch = [];
                if (count($records) >= $wanted) {
                    break;
                }
            }
        }
        $books->close();
        if ($batch && count($records) < $wanted) {
            $look($batch);
        }
        $more = count($records) > ($page + 1) * $per;
        $records = array_slice($records, $page * $per, $per, true);
        $covers = covers::urls(array_keys($records));
        foreach ($records as $id => $record) {
            $records[$id]['cover'] = $covers[$id] ?? null;
        }
        return ['records' => array_values($records), 'more' => $more];
    }

    /**
     * The voices someone recorded of a record.
     *
     * @param int $recordid
     * @param \stdClass $library
     * @param int $userid
     * @return \stdClass[]
     */
    public static function mine(int $recordid, \stdClass $library, int $userid): array {
        global $DB;
        return array_values($DB->get_records(self::T . 'digital', ['recordid' => $recordid, 'entityid' => $library->entityid,
            'kind' => 'voice', 'createdby' => $userid], 'timecreated, id'));
    }

    /**
     * Which part of a book a recording is, from the name its reader gave it: the opening (a presentation, a prologue, a
     * foreword, a dedication) is 0, and a chapter its number, in figures or in Roman numerals; anything else is no part.
     *
     * @param string $title
     * @return int|null
     */
    public static function part_of(string $title): ?int {
        $title = \core_text::strtolower(trim($title));
        $opening = '(presentaci[oó]n|pr[oó]logo|dedicatoria|introducci[oó]n|prologue|foreword|introduction|dedication|preface'
            . '|apresenta[cç][aã]o|introdu[cç][aã]o|pref[aá]cio|pr[ée]face|d[ée]dicace|avant-propos)';
        if (preg_match('/^' . $opening . '(\b|$)/u', $title)) {
            return 0;
        }
        // Roman numerals only after the word for a chapter: «Vi un fantasma» is no sixth chapter. A number alone, or with
        // its mark before the chapter's name («3. El bosque»): «101 dálmatas» and «20.000 leguas» are titles, not parts.
        $chapter = '/^(?:cap[ií]tulo|chapter|chapitre|cap\.)\s*([0-9]{1,3}|[ivxlc]{1,8})(?:\b|[.:,]|$)/u';
        if (!preg_match($chapter, $title, $found) && !preg_match('/^([0-9]{1,3})(?:\s*$|[.:)\-–]\s*(?![0-9]))/u', $title, $found)) {
            return null;
        }
        $number = ctype_digit($found[1]) ? (int) $found[1] : self::roman($found[1]);
        return $number >= 1 && $number <= self::LASTPART ? $number : null;
    }

    /**
     * A Roman numeral as a number, or 0 if it is not one.
     *
     * @param string $roman
     * @return int
     */
    private static function roman(string $roman): int {
        $values = ['i' => 1, 'v' => 5, 'x' => 10, 'l' => 50, 'c' => 100];
        $total = 0;
        $letters = str_split($roman);
        foreach ($letters as $i => $letter) {
            $value = $values[$letter] ?? 0;
            $next = $values[$letters[$i + 1] ?? ''] ?? 0;
            $total += $value < $next ? -$value : $value;
        }
        return $total;
    }

    /**
     * How a part is called: the opening, or the chapter by its number.
     *
     * @param int $part
     * @return string
     */
    public static function part_title(int $part): string {
        return $part === 0 ? get_string('voicepartopening', 'local_oksigeniaayvurenda')
            : get_string('voicepartchapter', 'local_oksigeniaayvurenda', $part);
    }

    /**
     * The name a part has of its own, if its reader gave it one: «El faro que no se apaga» of the second chapter. A title
     * that only says which part it is (in any language) is no name.
     *
     * @param \stdClass $item
     * @return string
     */
    public static function part_name(\stdClass $item): string {
        $title = trim((string) $item->title);
        return $item->part === null || self::part_of($title) === (int) $item->part ? '' : $title;
    }

    /**
     * The words of the recorder that the page fills in as it goes («hoy a las {$a}»): the template's string helper would
     * leave their {$a} empty, so they come in the context, whole.
     *
     * @return array<string, string>
     */
    public static function calm_strings(): array {
        $out = [];
        foreach (
            ['voicedrafttoday', 'voicedraftyesterday', 'voicelength', 'voicelistenwithhint',
                'voicepieces', 'voicepiecesmax', 'voicetrimfrom', 'voicetrimseconds', 'voicetrimto',
                'voicetrimdonestart', 'voicetrimdoneend'] as $key
        ) {
            $out[substr($key, 5)] = get_string($key, 'local_oksigeniaayvurenda');
        }
        return $out;
    }

    /**
     * How a voice is called in a list: a part by which it is and its own name, «Capítulo 2 · El faro que no se apaga»; any
     * other voice, by what its reader called it.
     *
     * @param \stdClass $item
     * @return string
     */
    public static function part_label(\stdClass $item): string {
        if ($item->part === null) {
            return (string) $item->title;
        }
        $name = self::part_name($item);
        return self::part_title((int) $item->part) . ($name !== '' ? ', ' . $name : '');
    }

    /**
     * How a reading is called in a list: who reads it, how many parts and, if the recorder measured them, how long it lasts.
     *
     * @param \stdClass[] $parts
     * @return string
     */
    public static function reading_label(array $parts): string {
        $signed = array_values(array_filter($parts, fn($p) => $p->status === 'published' && (string) $p->signature !== ''));
        $who = $signed ? format_string((string) $signed[0]->signature, true, ['escape' => false])
            : get_string('digitalreadingname', 'local_oksigeniaayvurenda');
        if (count($parts) === 1) {
            return $who . ', ' . self::part_label($parts[0]);
        }
        $seconds = array_sum(array_map(fn($p) => (int) $p->seconds, $parts));
        return get_string($seconds ? 'digitalreadingpartsmin' : 'digitalreadingparts', 'local_oksigeniaayvurenda', (object) [
            'who' => $who, 'count' => count($parts), 'minutes' => max(1, (int) round($seconds / 60))]);
    }

    /**
     * The parts someone has recorded of a book, in the book's order; a part read again, after what it replaces.
     *
     * @param int $recordid
     * @param \stdClass $library
     * @param int $userid
     * @return \stdClass[]
     */
    public static function reading(int $recordid, \stdClass $library, int $userid): array {
        $parts = array_values(array_filter(self::mine($recordid, $library, $userid), fn($v) => $v->part !== null));
        usort($parts, fn($a, $b) => [(int) $a->part, (int) $a->timecreated, (int) $a->id]
            <=> [(int) $b->part, (int) $b->timecreated, (int) $b->id]);
        return $parts;
    }

    /**
     * The chapter that comes next: the first one not yet recorded.
     *
     * @param \stdClass[] $parts
     * @return int
     */
    public static function next_part(array $parts): int {
        $done = array_flip(array_map(fn($v) => (int) $v->part, $parts));
        $next = 1;
        while (isset($done[$next])) {
            $next++;
        }
        return $next;
    }

    /**
     * Chooses the soft sound under one part of someone's reading: one of BACKDROPS, or '' for none. It plays apart from the
     * voice, so it changes without recording again; only whoever recorded it changes it.
     *
     * @param int $id The voice.
     * @param \stdClass $library
     * @param int $userid
     * @param string $backdrop
     * @return bool Whether it was theirs to change.
     */
    public static function set_backdrop(int $id, \stdClass $library, int $userid, string $backdrop): bool {
        global $DB;
        $item = $DB->get_record(self::T . 'digital', ['id' => $id, 'entityid' => $library->entityid, 'kind' => 'voice']);
        if (!$item || (int) $item->createdby !== $userid || $item->part === null) {
            return false;
        }
        $backdrop = in_array($backdrop, self::BACKDROPS, true) ? $backdrop : null;
        $DB->set_field(self::T . 'digital', 'backdrop', $backdrop, ['id' => $id]);
        return true;
    }

    /**
     * The soft sound a part takes when its reader chooses none: the one of the nearest part before it.
     *
     * @param int $recordid
     * @param \stdClass $library
     * @param int $userid
     * @param int $part
     * @return string '' for none.
     */
    public static function backdrop_before(int $recordid, \stdClass $library, int $userid, int $part): string {
        $before = array_values(array_filter(self::reading($recordid, $library, $userid), fn($v) => (int) $v->part < $part));
        return $before ? (string) ($before[count($before) - 1]->backdrop ?? '') : '';
    }

    /**
     * The soft sounds there are to choose: those the art package brings, each with its two files.
     *
     * @return array key => ogg, m4a (addresses).
     */
    public static function backdrops(): array {
        $found = [];
        foreach (self::BACKDROPS as $key) {
            $ogg = screens::art('fondos/' . $key, 'ogg');
            $m4a = screens::art('fondos/' . $key, 'm4a');
            if ($ogg && $m4a) {
                $found[$key] = ['ogg' => $ogg, 'm4a' => $m4a, 'lift' => in_array($key, self::MUSIC, true) ? self::MUSICLIFT : 0];
            }
        }
        return $found;
    }

    /**
     * Voices as they are heard: the parts of one person's reading of a book together, in the book's order and at the
     * place of the first of them; any other voice, and anything that is not a voice, alone and where it was.
     *
     * @param \stdClass[] $items Of one record, in the order they are shown.
     * @return array Each: item (the first), parts (the items in order; one for what is alone).
     */
    public static function readings(array $items): array {
        $groups = [];
        $at = [];
        foreach ($items as $item) {
            $key = $item->kind === 'voice' && $item->part !== null && $item->createdby ? 'r' . $item->createdby : 'i' . $item->id;
            if (!isset($at[$key])) {
                $at[$key] = count($groups);
                $groups[] = [];
            }
            $groups[$at[$key]][] = $item;
        }
        return array_map(function (array $parts) {
            usort($parts, fn($a, $b) => [(int) $a->part, (int) $a->timecreated, (int) $a->id]
                <=> [(int) $b->part, (int) $b->timecreated, (int) $b->id]);
            // Of a part read twice, what is heard is the newest the listener may hear.
            $latest = [];
            foreach ($parts as $part) {
                $latest[$part->part === null ? 'i' . $part->id : 'p' . $part->part] = $part;
            }
            $parts = array_values($latest);
            return ['item' => $parts[0], 'parts' => $parts];
        }, $groups);
    }

    /**
     * Removes the voices older than the centre keeps them.
     *
     * @param int|null $now
     * @return int How many.
     */
    public static function expire(?int $now = null): int {
        global $DB;
        $now = $now ?? time();
        $count = 0;
        foreach ($DB->get_records(self::T . 'entity', null, 'id', 'id, settings') as $entity) {
            $settings = json_decode((string) $entity->settings, true) ?: [];
            $days = max(0, (int) ($settings['voicekeepdays'] ?? self::KEEPDAYS));
            // Without a term, voices stay until whoever recorded them deletes them; unused links still go.
            if (!$days) {
                $DB->delete_records_select(self::T . 'voiceinvite', 'entityid = :entityid AND digitalid IS NULL
                    AND timeused IS NULL AND timeexpires < :now', ['entityid' => $entity->id, 'now' => $now]);
                continue;
            }
            $old = $DB->get_records_select(
                self::T . 'digital',
                "entityid = :entityid AND kind = 'voice' AND timecreated < :limit",
                ['entityid' => $entity->id, 'limit' => $now - $days * DAYSECS],
                '',
                'id, entityid'
            );
            foreach ($old as $item) {
                self::remove($item);
                $count++;
            }
            // Links: unused ones once they expire; used ones when their voice is gone and their days are over.
            $DB->delete_records_select(
                self::T . 'voiceinvite',
                'entityid = :entityid AND digitalid IS NULL
                AND ((timeused IS NULL AND timeexpires < :now) OR timecreated < :limit)',
                ['entityid' => $entity->id, 'now' => $now, 'limit' => $now - $days * DAYSECS]
            );
        }
        return $count;
    }

    /**
     * Removes a voice and its file.
     *
     * @param \stdClass $item
     */
    public static function remove(\stdClass $item): void {
        global $DB;
        // A family's link stays used: it records once.
        $DB->set_field(self::T . 'voiceinvite', 'digitalid', null, ['digitalid' => $item->id]);
        get_file_storage()->delete_area_files(
            \context_system::instance()->id,
            'local_oksigeniaayvurenda',
            digital::AREA,
            $item->id
        );
        $DB->delete_records(self::T . 'digitalread', ['digitalid' => $item->id]);
        $DB->delete_records(self::T . 'digital', ['id' => $item->id]);
        \local_oksigeniaayvurenda\event\voice_removed::fire((int) $item->entityid, (int) $item->id);
    }

    /**
     * Makes a one-time link for a family to give a book a voice without an account.
     *
     * @param \stdClass $library
     * @param int $recordid
     * @param int $userid The teacher who sends it, who will approve the voice.
     * @param string $name Who is invited, as the teacher writes it.
     * @param int|null $now
     * @param int $readerid The student whose family it is, if the teacher says.
     * @return string The token of the link.
     */
    public static function invite(
        \stdClass $library,
        int $recordid,
        int $userid,
        string $name,
        ?int $now = null,
        int $readerid = 0
    ): string {
        global $DB;
        $now = $now ?? time();
        $token = bin2hex(random_bytes(24));
        $DB->insert_record(self::T . 'voiceinvite', ['entityid' => $library->entityid, 'recordid' => $recordid,
            'token' => $token, 'invitedby' => $userid ?: null, 'readerid' => $readerid ?: null,
            'name' => \core_text::substr(trim($name), 0, 255),
            'timecreated' => $now, 'timeexpires' => $now + self::INVITEDAYS * DAYSECS]);
        return $token;
    }

    /**
     * The link of a token, while it can be used to record or to see and delete what was recorded with it.
     *
     * @param string $token
     * @param int|null $now
     * @return \stdClass|null
     */
    public static function invitation(string $token, ?int $now = null): ?\stdClass {
        global $DB;
        if (!preg_match('/^[0-9a-f]{48}$/', $token)) {
            return null;
        }
        $now = $now ?? time();
        $invite = $DB->get_record(self::T . 'voiceinvite', ['token' => $token]);
        if (!$invite || (!$invite->timeused && $invite->timeexpires < $now)) {
            return null;
        }
        // Once used, the link lets the family hear what they recorded and take it back for a couple of days, while the
        // library has not published it; then it opens nothing, for it stays in a chat: removing the voice goes by its own
        // link, sent to them by mail (seg-anon 11).
        if ($invite->timeused) {
            $published = $invite->digitalid
                && $DB->get_field(self::T . 'digital', 'status', ['id' => $invite->digitalid]) === 'published';
            if ($published || (int) $invite->timeused < $now - self::USEDDAYS * DAYSECS) {
                return null;
            }
        }
        return $invite;
    }

    /**
     * Keeps what a family recorded with their link, with their permission and whom they let hear it; the link is used.
     *
     * @param \stdClass $invite
     * @param string $path
     * @param string $title
     * @param string $extension
     * @param array $audience Of what family_options() gives.
     * @param int|null $now
     * @param string $signature How the family wants it signed, if at all.
     * @param string $email Where to send, once, the link that deletes it; not kept.
     * @return int
     */
    public static function record_invited(
        \stdClass $invite,
        string $path,
        string $title,
        string $extension,
        array $audience,
        ?int $now = null,
        string $signature = '',
        string $email = ''
    ): int {
        global $DB;
        if ($invite->timeused) {
            throw new \moodle_exception('voiceinviteused', 'local_oksigeniaayvurenda');
        }
        $now = $now ?? time();
        $library = (object) ['entityid' => $invite->entityid];
        $id = self::record($library, (int) $invite->recordid, 0, 0, $path, $title, $extension, $now, $signature);
        $DB->set_field(self::T . 'digital', 'createdby', null, ['id' => $id]);
        $DB->update_record(self::T . 'voiceinvite', (object) ['id' => $invite->id, 'digitalid' => $id, 'timeused' => $now,
            'audience' => implode(',', array_values(array_intersect(self::family_options($invite), $audience)))]);
        if ($email !== '') {
            self::email_family(digital::get($id, $library), $email);
        }
        return $id;
    }

    /**
     * The links someone sent for a record, newest first.
     *
     * @param int $recordid
     * @param int $userid
     * @return \stdClass[]
     */
    public static function invites(int $recordid, int $userid): array {
        global $DB;
        return array_values($DB->get_records(
            self::T . 'voiceinvite',
            ['recordid' => $recordid, 'invitedby' => $userid],
            'timecreated DESC, id DESC'
        ));
    }

    /**
     * The link a voice was recorded with, if a family recorded it.
     *
     * @param int $digitalid
     * @return \stdClass|null
     */
    public static function invite_of(int $digitalid): ?\stdClass {
        global $DB;
        return $DB->get_record(self::T . 'voiceinvite', ['digitalid' => $digitalid]) ?: null;
    }

    /**
     * A recording's sound put in place of the one it had, by whoever recorded it: the same voice, set in their browser
     * at the level of the others. Nothing else of it changes: who hears it, its sound under it, its listens, its length.
     *
     * @param \stdClass $item
     * @param \stdClass $library
     * @param int $userid
     * @param string $path The new sound, a WebM with Opus.
     * @param int|null $now
     * @return bool Whether it was put in place.
     */
    public static function replace_sound(\stdClass $item, \stdClass $library, int $userid, string $path, ?int $now = null): bool {
        if (
            $item->kind !== 'voice' || !$userid || (int) $item->createdby !== $userid
                || (int) $item->entityid !== (int) $library->entityid || !is_readable($path)
                || !digital::acceptable($path, 'voz.webm')
        ) {
            return false;
        }
        $old = digital::file($item);
        $name = 'voz-' . $item->recordid . '-' . ($now ?? time()) . '.webm';
        if ($old && $old->get_filename() === $name) {
            $name = 'voz-' . $item->recordid . '-' . ($now ?? time()) . '-b.webm';
        }
        get_file_storage()->create_file_from_pathname(['contextid' => \context_system::instance()->id,
            'component' => 'local_oksigeniaayvurenda', 'filearea' => digital::AREA, 'itemid' => $item->id, 'filepath' => '/',
            'filename' => $name], $path);
        if ($old) {
            $old->delete();
        }
        return true;
    }

    /**
     * The step of REACH a voice's audience is on: the widest one it reaches.
     *
     * @param string[] $audience
     * @return string
     */
    public static function reach_of(array $audience): string {
        foreach (['public', 'families'] as $step) {
            if (in_array($step, $audience, true)) {
                return $step;
            }
        }
        if (array_intersect(['students', 'staff'], $audience)) {
            return 'centre';
        }
        return in_array('class', $audience, true) ? 'class' : 'none';
    }

    /**
     * The steps of REACH a voice may go up to: «nobody else» always; its class only for a student with a group this
     * year; the rest once it may be shared; and with a family's link, only the steps within what the family chose,
     * with «family» for exactly what they chose when no step is.
     *
     * @param \stdClass $item
     * @param \stdClass|null $invite The family's link it was recorded with.
     * @return string[]
     */
    public static function reach_steps(\stdClass $item, ?\stdClass $invite = null): array {
        $steps = array_keys(self::REACH);
        if (!self::class_of($item)) {
            $steps = array_diff($steps, ['class']);
        }
        if (!$invite) {
            return self::may_share($item) ? array_values($steps) : ['none'];
        }
        $allowed = self::invite_allows($invite);
        $steps = array_values(array_filter($steps, fn($step) => !array_diff(self::REACH[$step], $allowed)));
        // What the family chose, when its widest step is not one of them (the families without the students).
        $chosen = array_values(array_filter(explode(',', (string) $invite->audience)));
        if ($chosen && !in_array(self::reach_of($chosen), $steps, true)) {
            $steps[] = 'family';
        }
        return $steps;
    }

    /**
     * The audience a step of REACH gives a voice; «family», what the family chose with their link.
     *
     * @param string $step
     * @param \stdClass|null $invite
     * @return string[]
     */
    public static function reach_audience(string $step, ?\stdClass $invite = null): array {
        if ($step === 'family') {
            return $invite ? array_values(array_filter(explode(',', (string) $invite->audience))) : [];
        }
        return self::REACH[$step] ?? [];
    }

    /**
     * What a family's link lets a voice reach: what the family chose, and the staff wherever its students go, for the
     * students of a centre are heard by their teachers.
     *
     * @param \stdClass $invite
     * @return string[]
     */
    private static function invite_allows(\stdClass $invite): array {
        $allowed = array_values(array_filter(explode(',', (string) $invite->audience)));
        return in_array('students', $allowed, true) ? array_merge($allowed, ['staff']) : $allowed;
    }

    /**
     * How many people each step of REACH reaches in a centre: the students and the staff whose card is linked to their
     * account, and those of one class.
     *
     * @param int $entityid
     * @param array|null $class yearid, group; as class_of() gives it.
     * @return array students, staff, class (null without a class).
     */
    public static function reach_counts(int $entityid, ?array $class = null): array {
        global $DB;
        $types = $DB->get_records_sql_menu(
            "SELECT readertype, COUNT(1)
               FROM {" . self::T . "reader}
              WHERE entityid = :entityid AND status = 'active' AND userid > 0
           GROUP BY readertype",
            ['entityid' => $entityid]
        );
        $students = (int) ($types['student'] ?? 0);
        $staff = array_sum(array_map('intval', $types)) - $students - (int) ($types['family'] ?? 0);
        $inclass = $class ? (int) $DB->count_records_sql(
            "SELECT COUNT(DISTINCT r.id)
               FROM {" . self::T . "member} m
               JOIN {" . self::T . "reader} r ON r.id = m.readerid
              WHERE m.yearid = :yearid AND m.groupname = :groupname AND r.status = 'active' AND r.userid > 0
                AND r.readertype = 'student'",
            ['yearid' => $class['yearid'], 'groupname' => $class['group']]
        ) : null;
        return ['students' => $students, 'staff' => $staff, 'class' => $inclass];
    }

    /**
     * What a step of REACH says, with its people counted: the line under it on the card; «heard», the sentence of who
     * hears the voice now; «will», of who will hear it once approved.
     *
     * @param string $step
     * @param \stdClass $item
     * @param callable $str The centre's words (skins::speaker()).
     * @param array $counts As reach_counts() gives them.
     * @param int $userid Who reads it: «you» if they recorded it.
     * @param string $mode '', 'heard' or 'will'.
     * @param string $name Who recorded it, for whoever else reads it.
     * @return string
     */
    public static function reach_says(
        string $step,
        \stdClass $item,
        callable $str,
        array $counts,
        int $userid = 0,
        string $mode = '',
        string $name = ''
    ): string {
        $number = fn(int $n) => number_format($n, 0, '', get_string('thousandssep', 'langconfig'));
        $people = fn(string $kind, int $n) => $str('voicereachn' . $kind . ($n === 1 ? '' : 's'), $number($n));
        if ($step === 'none') {
            $me = $userid && (int) $item->createdby === $userid;
            $student = !$me && $item->readerid && self::class_of($item);
            $says = $str('voicereachnonesays' . ($me ? 'me' : ($name !== '' ? 'name' : '')) . ($student ? 'student' : ''), $name);
        } else if ($step === 'class') {
            $class = self::class_of($item);
            $says = $str('voicereachclasssays', (object) ['group' => $class['group'] ?? '',
                'students' => $people('student', (int) ($counts['class'] ?? 0))]);
        } else if ($step === 'centre') {
            $says = $str('voicereachcentresays', (object) ['students' => $people('student', (int) $counts['students']),
                'staff' => $people('staffer', (int) $counts['staff'])]);
        } else if ($step === 'family') {
            $invite = self::invite_of((int) $item->id);
            $class = self::class_of($item);
            $says = self::listed(array_map(
                fn($a) => \core_text::strtolower($str('voicefamilyaudience' . $a, $class['group'] ?? '')),
                self::reach_audience('family', $invite)
            ), $str);
        } else {
            $says = $str('voicereach' . $step . 'says');
        }
        if ($mode === '') {
            return $says;
        }
        $lower = \core_text::strtolower(\core_text::substr($says, 0, 1)) . \core_text::substr($says, 1);
        return $str(($mode === 'will' ? 'voicewill' : 'voiceheard') . $step, in_array($step, ['class', 'centre'], true)
            ? $says : $lower);
    }

    /**
     * A list said as people say it: «a, b and c».
     *
     * @param string[] $list
     * @param callable $str
     * @return string
     */
    private static function listed(array $list, callable $str): string {
        $list = array_values($list);
        if (count($list) < 2) {
            return $list[0] ?? '';
        }
        $last = array_pop($list);
        return implode(', ', $list) . ' ' . $str('hiwand') . ' ' . $last;
    }

    /**
     * The other parts of a reading already approved: those of the same record that the same person recorded.
     *
     * @param \stdClass $item A part of the reading.
     * @return \stdClass[]
     */
    public static function reading_published(\stdClass $item): array {
        global $DB;
        if ($item->part === null || !$item->createdby) {
            return [];
        }
        return array_values($DB->get_records_select(
            self::T . 'digital',
            "entityid = :entityid AND recordid = :recordid AND kind = 'voice' AND createdby = :userid AND part IS NOT NULL
                AND status = 'published' AND id <> :id",
            ['entityid' => $item->entityid, 'recordid' => $item->recordid, 'userid' => $item->createdby, 'id' => $item->id],
            'part, timecreated'
        ));
    }

    /**
     * Whether someone is in the class a voice is kept to, as a student of its group or as its tutor.
     *
     * @param \stdClass $item
     * @param array $viewer
     * @return bool
     */
    private static function in_class(\stdClass $item, array $viewer): bool {
        global $DB;
        if (!$item->classyearid || (string) $item->classgroup === '') {
            return false;
        }
        $where = ['yearid' => $item->classyearid, 'groupname' => $item->classgroup];
        return (!empty($viewer['readerid']) && $DB->record_exists(self::T . 'member', $where + ['readerid' => $viewer['readerid']]))
            || (!empty($viewer['userid']) && $DB->record_exists(self::T . 'tutor', $where + ['userid' => $viewer['userid']]));
    }

    /**
     * Whether someone sent the link a family recorded a voice with.
     *
     * @param \stdClass $item
     * @param int $userid
     * @return bool
     */
    private static function inviter(\stdClass $item, int $userid): bool {
        global $DB;
        return $userid && !$item->readerid && $DB->record_exists(self::T . 'voiceinvite', ['digitalid' => $item->id,
            'invitedby' => $userid]);
    }

    /**
     * Whether someone tutors this year the group of the reader who recorded a voice.
     *
     * @param \stdClass $item
     * @param int $userid
     * @return bool
     */
    public static function tutors(\stdClass $item, int $userid): bool {
        global $DB;
        if (!$userid || !$item->readerid) {
            return false;
        }
        $year = years::around((int) $item->entityid, time());
        return $DB->record_exists_sql(
            'SELECT 1
               FROM {' . self::T . 'member} m
               JOIN {' . self::T . 'tutor} t ON t.yearid = m.yearid AND t.groupname = m.groupname
              WHERE m.readerid = :readerid AND m.yearid = :yearid AND t.userid = :userid',
            ['readerid' => $item->readerid, 'yearid' => $year->id, 'userid' => $userid]
        );
    }
}
