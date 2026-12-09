<?php
// This file is part of Moodle - http://moodle.org/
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
 * Notifications about student photos.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\local;

use core\message\message;
use moodle_url;
use stdClass;

/**
 * Sends the moderation notifications.
 *
 * Messages are written in the language of each recipient. A failed send is
 * reported with debugging and never stops the action that caused it.
 */
final class notifier {
    /**
     * Tells the moderators that a photo waits for them.
     *
     * In separate groups, moderators who cannot see every group are told only
     * about photos of their own groups. The author is never told.
     *
     * @param stdClass $submission Submission record.
     * @param \cm_info $cm Course module.
     * @return void
     */
    public static function submission_pending(stdClass $submission, \cm_info $cm): void {
        $author = \core_user::get_user((int) $submission->userid);
        if (!$author) {
            return;
        }

        $url = new moodle_url('/mod/photogallery/moderate.php', ['id' => $cm->id]);
        foreach (self::get_moderators($submission, $cm) as $moderator) {
            if ((int) $moderator->id === (int) $author->id) {
                continue;
            }
            self::send('submissionpending', $author, $moderator, $cm, $url, ['author' => fullname($author)]);
        }
    }

    /**
     * Tells the author that a photo was approved.
     *
     * @param stdClass $submission Submission record.
     * @param \cm_info $cm Course module.
     * @return void
     */
    public static function submission_approved(stdClass $submission, \cm_info $cm): void {
        $author = \core_user::get_user((int) $submission->userid);
        if (!$author) {
            return;
        }

        $url = new moodle_url('/mod/photogallery/view.php', ['id' => $cm->id, 'filter' => 'students']);
        self::send('submissionapproved', self::get_sender(), $author, $cm, $url, []);
    }

    /**
     * Tells the author that a photo was returned, with the comment.
     *
     * @param stdClass $submission Submission record.
     * @param \cm_info $cm Course module.
     * @return void
     */
    public static function submission_returned(stdClass $submission, \cm_info $cm): void {
        $author = \core_user::get_user((int) $submission->userid);
        if (!$author) {
            return;
        }

        $url = new moodle_url('/mod/photogallery/submit.php', [
            'id' => $cm->id,
            'submissionid' => $submission->id,
        ]);
        self::send('submissionreturned', self::get_sender(), $author, $cm, $url, [
            'feedback' => (string) $submission->feedback,
        ]);
    }

    /**
     * Tells a user that the gallery download they asked for is ready, or why it is not.
     *
     * @param stdClass $user Recipient.
     * @param \cm_info $cm Course module.
     * @param moodle_url $url Download page.
     * @param string|null $error Reason it could not be prepared, or null when ready.
     * @return void
     */
    public static function download_finished(stdClass $user, \cm_info $cm, moodle_url $url, ?string $error = null): void {
        self::send(
            'download',
            \core_user::get_noreply_user(),
            $user,
            $cm,
            $url,
            ['error' => (string) $error],
            $error === null ? 'downloadready' : 'downloadfailed'
        );
    }

    /**
     * Tells a teacher that the photos of a ZIP file were added, or why not.
     *
     * @param stdClass $user Recipient.
     * @param \cm_info $cm Course module.
     * @param int $count Photos added.
     * @param string|null $error Reason the import failed, or null.
     * @return void
     */
    public static function import_finished(stdClass $user, \cm_info $cm, int $count, ?string $error = null): void {
        $url = new moodle_url('/mod/photogallery/view.php', ['id' => $cm->id]);
        self::send(
            'import',
            \core_user::get_noreply_user(),
            $user,
            $cm,
            $url,
            ['count' => $count, 'error' => (string) $error],
            $error === null ? 'importdone' : 'importfailed'
        );
    }

    /**
     * Returns the enrolled, active moderators who can see the photo's group.
     *
     * @param stdClass $submission Submission record.
     * @param \cm_info $cm Course module.
     * @return stdClass[]
     */
    private static function get_moderators(stdClass $submission, \cm_info $cm): array {
        $context = $cm->context;
        $moderators = get_enrolled_users(
            $context,
            'mod/photogallery:moderate',
            0,
            'u.*',
            null,
            0,
            0,
            true
        );

        $groupid = (int) $submission->groupid;
        if (groups_get_activity_groupmode($cm) != SEPARATEGROUPS) {
            return $moderators;
        }

        // A photo without a group is only for moderators who can access all groups.
        return array_filter(
            $moderators,
            static fn(stdClass $user): bool => ($groupid > 0 && groups_is_member($groupid, $user->id))
                || has_capability('moodle/site:accessallgroups', $context, $user)
        );
    }

    /**
     * Returns the user the teacher notifications come from.
     *
     * @return stdClass
     */
    private static function get_sender(): stdClass {
        global $USER;

        return isloggedin() && !isguestuser() ? $USER : \core_user::get_noreply_user();
    }

    /**
     * Sends one notification.
     *
     * @param string $name Message provider name.
     * @param stdClass $from Sender.
     * @param stdClass $to Recipient.
     * @param \cm_info $cm Course module.
     * @param moodle_url $url Link in the message.
     * @param array $extra Extra placeholders for the strings.
     * @param string|null $stringname Name used in the subject and body strings, when not the provider name.
     * @return void
     */
    private static function send(
        string $name,
        stdClass $from,
        stdClass $to,
        \cm_info $cm,
        moodle_url $url,
        array $extra,
        ?string $stringname = null
    ): void {
        $stringname = $stringname ?? $name;
        $strings = get_string_manager();
        $lang = !empty($to->lang) ? $to->lang : null;
        $a = (object) array_merge([
            'gallery' => format_string($cm->name, true, ['context' => $cm->context]),
            'course' => format_string($cm->get_course()->shortname, true, ['context' => $cm->context]),
            'url' => $url->out(false),
        ], $extra);

        $message = new message();
        $message->component = 'mod_photogallery';
        $message->name = $name;
        $message->userfrom = $from;
        $message->userto = $to;
        $message->notification = 1;
        $message->courseid = (int) $cm->course;
        $message->subject = $strings->get_string('message' . $stringname . 'subject', 'mod_photogallery', $a, $lang);
        $message->fullmessage = $strings->get_string('message' . $stringname . 'body', 'mod_photogallery', $a, $lang);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = text_to_html(s($message->fullmessage), false, false, true);
        $message->smallmessage = $message->subject;
        $message->contexturl = $url->out(false);
        $message->contexturlname = $a->gallery;

        try {
            message_send($message);
        } catch (\Throwable $exception) {
            debugging('Photo gallery notification not sent: ' . $exception->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
