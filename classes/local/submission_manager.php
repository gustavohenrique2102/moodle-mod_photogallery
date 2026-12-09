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
 * Business rules for photos contributed by students.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\local;

use core\context\module as context_module;
use mod_photogallery\task\generate_submission_previews;
use moodle_exception;
use stdClass;
use stored_file;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/photogallery/lib.php');
require_once($CFG->libdir . '/completionlib.php');

/**
 * Creates, moderates, deletes and lists student photos.
 *
 * Every visibility decision for student photos goes through this class, so
 * pages, the course mosaic and file serving apply the same group rules.
 */
final class submission_manager {
    /** Waiting for a moderator. */
    public const STATUS_PENDING = 0;

    /** Visible to the class. */
    public const STATUS_PUBLISHED = 1;

    /** Sent back to the author with a comment from a teacher. */
    public const STATUS_RETURNED = 2;

    /** Maximum length of the comment sent with a returned photo. */
    public const FEEDBACK_MAX_LENGTH = 1000;

    /** Maximum alternative text length for student photos. */
    public const ALTTEXT_MAX_LENGTH = 255;

    /** File area holding the original photo, one item per submission. */
    public const FILEAREA = 'submission';

    /** File area holding generated previews, one item per submission. */
    public const THUMBS_FILEAREA = 'submissionthumbs';

    /** Generated preview sizes, the same as the teacher photos. */
    private const SIZES = [
        'grid' => [640, 480],
        'mosaic' => [960, 720],
    ];

    /**
     * Returns the file manager options for one student photo.
     *
     * @param stdClass $course Course record.
     * @return array
     */
    public static function get_file_options(stdClass $course): array {
        $options = photogallery_get_filemanager_options($course);
        $options['maxfiles'] = 1;
        $options['areamaxbytes'] = $options['maxbytes'];

        return $options;
    }

    /**
     * Counts the photos of one student, pending ones included.
     *
     * @param int $galleryid Gallery instance ID.
     * @param int $userid Student ID.
     * @return int
     */
    public static function count_for_user(int $galleryid, int $userid): int {
        global $DB;

        return $DB->count_records('photogallery_submission', [
            'photogalleryid' => $galleryid,
            'userid' => $userid,
        ]);
    }

    /**
     * Whether the user may add one more photo now.
     *
     * @param stdClass $gallery Gallery record.
     * @param context_module $context Activity context.
     * @param int $userid User ID.
     * @return bool
     */
    public static function can_submit(stdClass $gallery, context_module $context, int $userid): bool {
        if (
            empty($gallery->allowsubmissions)
            || !has_capability('mod/photogallery:submit', $context, $userid)
            || self::count_for_user((int) $gallery->id, $userid) >= (int) $gallery->maxpersubmitter
        ) {
            return false;
        }

        $cm = get_fast_modinfo((int) $context->get_course_context()->instanceid)->get_cm((int) $context->instanceid);
        return !self::needs_group_to_submit($cm, $userid);
    }

    /**
     * Whether a student cannot submit because separate groups need a group they lack.
     *
     * A photo without a group would otherwise be shown to every group.
     *
     * @param \cm_info $cm Course module.
     * @param int $userid User ID.
     * @return bool
     */
    public static function needs_group_to_submit(\cm_info $cm, int $userid): bool {
        return groups_get_activity_groupmode($cm) == SEPARATEGROUPS
            && empty(self::get_submitter_groups($cm, $userid));
    }

    /**
     * Whether the user may change one of their photos.
     *
     * @param stdClass $gallery Gallery record.
     * @param stdClass $submission Submission record.
     * @param context_module $context Activity context.
     * @param int $userid User ID.
     * @return bool
     */
    public static function can_edit(
        stdClass $gallery,
        stdClass $submission,
        context_module $context,
        int $userid
    ): bool {
        return (int) $submission->userid === $userid
            && (int) $submission->photogalleryid === (int) $gallery->id
            && !empty($gallery->allowsubmissions)
            && has_capability('mod/photogallery:submit', $context, $userid);
    }

    /**
     * Whether the user may delete a photo.
     *
     * Moderators can delete photos of the groups they see. Authors can
     * delete while they can edit.
     *
     * @param stdClass $gallery Gallery record.
     * @param stdClass $submission Submission record.
     * @param context_module $context Activity context.
     * @param int $userid User ID.
     * @return bool
     */
    public static function can_delete(
        stdClass $gallery,
        stdClass $submission,
        context_module $context,
        int $userid
    ): bool {
        if ((int) $submission->photogalleryid !== (int) $gallery->id) {
            return false;
        }

        return self::can_edit($gallery, $submission, $context, $userid)
            || self::can_moderate($submission, $context, $userid);
    }

    /**
     * Whether the user may approve, return or delete a photo of someone else.
     *
     * Moderators act only on photos of the groups they can see.
     *
     * @param stdClass $submission Submission record.
     * @param context_module $context Activity context.
     * @param int $userid User ID.
     * @return bool
     */
    public static function can_moderate(stdClass $submission, context_module $context, int $userid): bool {
        if (!has_capability('mod/photogallery:moderate', $context, $userid)) {
            return false;
        }

        $cm = get_fast_modinfo($context->get_course_context()->instanceid, $userid)->get_cm($context->instanceid);

        return self::can_view($submission, $cm, $userid);
    }

    /**
     * Returns the groups a student can post to, indexed by ID.
     *
     * @param \cm_info $cm Course module.
     * @param int $userid User ID.
     * @return stdClass[]
     */
    public static function get_submitter_groups(\cm_info $cm, int $userid): array {
        if (groups_get_activity_groupmode($cm) == NOGROUPS) {
            return [];
        }

        return groups_get_all_groups($cm->course, $userid, $cm->groupingid);
    }

    /**
     * Chooses the group for a new photo when the student does not need to.
     *
     * @param \cm_info $cm Course module.
     * @param int $userid User ID.
     * @return int|null Group ID, 0 for none, or null when the student must choose.
     */
    public static function get_default_group(\cm_info $cm, int $userid): ?int {
        $groups = self::get_submitter_groups($cm, $userid);
        if (empty($groups)) {
            return 0;
        }
        if (count($groups) === 1) {
            return (int) reset($groups)->id;
        }

        $active = (int) groups_get_activity_group($cm);
        return isset($groups[$active]) ? $active : null;
    }

    /**
     * Adds a new photo for a student.
     *
     * @param stdClass $gallery Gallery record.
     * @param \cm_info $cm Course module.
     * @param int $userid Author ID.
     * @param int $groupid Group ID, 0 for none.
     * @param int $draftitemid Draft area with exactly one image.
     * @param string $caption Text written by the student.
     * @param string $alttext Optional alternative text.
     * @return stdClass The new submission record.
     */
    public static function create(
        stdClass $gallery,
        \cm_info $cm,
        int $userid,
        int $groupid,
        int $draftitemid,
        string $caption,
        string $alttext
    ): stdClass {
        global $DB;

        $context = context_module::instance($cm->id);
        self::require_valid_group($cm, $userid, $groupid);
        if (!self::can_submit($gallery, $context, $userid)) {
            throw new moodle_exception('submissionlimitreached', 'mod_photogallery');
        }

        // The image work happens on the user's own copy, before the activity is locked.
        $snapshotid = self::prepare_draft($draftitemid, $cm, true);
        $lock = null;
        try {
            $lock = media_lock::acquire((int) $cm->id);
            // Checked again: another upload may have used the last place meanwhile.
            if (!self::can_submit($gallery, $context, $userid)) {
                throw new moodle_exception('submissionlimitreached', 'mod_photogallery');
            }

            $now = time();
            $submission = (object) [
                'photogalleryid' => (int) $gallery->id,
                'userid' => $userid,
                'groupid' => $groupid,
                'caption' => self::clean_caption($caption),
                'alttext' => self::clean_alttext($alttext),
                'status' => empty($gallery->requireapproval) ? self::STATUS_PUBLISHED : self::STATUS_PENDING,
                'approvedonce' => 0,
                'feedback' => null,
                'mediaready' => 1,
                'timecreated' => $now,
                'timemodified' => $now,
            ];
            // The record and its photo are saved together or not at all.
            $transaction = $DB->start_delegated_transaction();
            try {
                $submission->id = $DB->insert_record('photogallery_submission', $submission);
                $contenthash = self::store_photo($snapshotid, $context, (int) $submission->id);
                $transaction->allow_commit();
            } catch (\Throwable $exception) {
                $transaction->rollback($exception);
            }
        } finally {
            photogallery_cleanup_draft_snapshots([$snapshotid]);
            $lock?->release();
        }

        // Previews are made in the background, so sending a photo costs one image check.
        generate_submission_previews::queue($context, (int) $submission->id, $contenthash);
        self::trigger('submission_created', $submission, $context);
        if ((int) $submission->status === self::STATUS_PENDING) {
            notifier::submission_pending($submission, $cm);
        }
        self::update_completion($cm, $userid);

        return $submission;
    }

    /**
     * Changes the text or the photo of an existing submission.
     *
     * With approval required, a published photo that changes goes back to
     * the moderation queue and is hidden from the class.
     *
     * @param stdClass $gallery Gallery record.
     * @param \cm_info $cm Course module.
     * @param stdClass $submission Submission record.
     * @param int|null $draftitemid Draft area with the new image, or null to keep the photo.
     * @param string $caption New text.
     * @param string $alttext New alternative text.
     * @return stdClass The updated record.
     */
    public static function update(
        stdClass $gallery,
        \cm_info $cm,
        stdClass $submission,
        ?int $draftitemid,
        string $caption,
        string $alttext
    ): stdClass {
        global $DB;

        $context = context_module::instance($cm->id);
        $snapshotid = 0;
        $newfile = null;
        $contenthash = null;
        if ($draftitemid !== null && $draftitemid > 0) {
            // The image work happens on the user's own copy, before the activity is locked.
            $snapshotid = self::prepare_draft($draftitemid, $cm, false);
        }
        $lock = null;
        try {
            if ($snapshotid) {
                $newfile = self::get_draft_file($snapshotid);
            }
            $lock = media_lock::acquire((int) $cm->id);
            $current = $DB->get_record(
                'photogallery_submission',
                ['id' => $submission->id, 'photogalleryid' => $gallery->id],
                '*',
                MUST_EXIST
            );

            $replacephoto = false;
            if ($newfile instanceof stored_file) {
                $oldfile = self::get_file($current, $context);
                $replacephoto = $newfile instanceof stored_file
                    && (!$oldfile instanceof stored_file
                        || $oldfile->get_contenthash() !== $newfile->get_contenthash());
            }

            $caption = self::clean_caption($caption);
            $alttext = self::clean_alttext($alttext);
            $wasreturned = (int) $current->status === self::STATUS_RETURNED;
            $changed = $replacephoto
                || $wasreturned
                || $caption !== (string) $current->caption
                || $alttext !== (string) $current->alttext;

            if (!$changed) {
                return $current;
            }

            $previousstatus = (int) $current->status;
            $current->caption = $caption;
            $current->alttext = $alttext;
            $current->timemodified = time();
            if ($replacephoto) {
                // The new photo has just been checked, so it can be shown.
                $current->mediaready = 1;
            }
            if ($wasreturned) {
                // Sending a returned photo again answers the teacher's comment.
                $current->status = empty($gallery->requireapproval) ? self::STATUS_PUBLISHED : self::STATUS_PENDING;
                $current->feedback = null;
            } else if (!empty($gallery->requireapproval) && $previousstatus === self::STATUS_PUBLISHED) {
                $current->status = self::STATUS_PENDING;
                $current->approvedonce = 1;
            }
            // The text, the status and the photo change together or not at all.
            $transaction = $DB->start_delegated_transaction();
            try {
                $DB->update_record('photogallery_submission', $current);
                if ($replacephoto) {
                    $contenthash = self::store_photo($snapshotid, $context, (int) $current->id);
                }
                $transaction->allow_commit();
            } catch (\Throwable $exception) {
                $transaction->rollback($exception);
            }
        } finally {
            photogallery_cleanup_draft_snapshots([$snapshotid]);
            $lock?->release();
        }

        if ($contenthash !== null) {
            generate_submission_previews::queue($context, (int) $current->id, $contenthash);
        }
        // A prepared download may hold the earlier version.
        zip_exporter::delete_all($context);
        self::trigger('submission_updated', $current, $context);
        if ((int) $current->status === self::STATUS_PENDING && $previousstatus !== self::STATUS_PENDING) {
            notifier::submission_pending($current, $cm);
        }
        self::update_completion($cm, (int) $current->userid);

        return $current;
    }

    /**
     * Returns a value that changes whenever the photo, its text, group or status change.
     *
     * Moderation pages send it back with each decision, so a teacher only
     * approves, returns or deletes the version they actually saw.
     *
     * @param stdClass $submission Submission record.
     * @param \context $context Activity context.
     * @param stored_file|null $file The photo when already loaded, to save a query.
     * @return string
     */
    public static function get_revision(stdClass $submission, \context $context, ?stored_file $file = null): string {
        $file ??= self::get_file($submission, $context);

        return sha1(json_encode([
            (int) $submission->id,
            (int) $submission->status,
            (string) $submission->caption,
            (string) $submission->alttext,
            (int) $submission->groupid,
            (int) $submission->timemodified,
            $file instanceof stored_file ? $file->get_contenthash() : '',
        ]));
    }

    /**
     * Locks the activity media and reloads a submission for a decision.
     *
     * Uses the same lock as {@see self::update()}, so a student edit cannot
     * slip in between the check and the change.
     *
     * @param stdClass $submission Submission as the caller saw it.
     * @param \cm_info $cm Course module.
     * @param string|null $expectedrevision Revision shown to the moderator, or null to skip the check.
     * @return array [lock, current record]
     * @throws moodle_exception submissionchanged when the photo changed or no longer exists.
     */
    private static function lock_for_decision(stdClass $submission, \cm_info $cm, ?string $expectedrevision): array {
        global $DB;

        if ((int) $submission->photogalleryid !== (int) $cm->instance) {
            throw new moodle_exception('invalidsubmission', 'mod_photogallery');
        }

        $lock = media_lock::acquire((int) $cm->id);
        try {
            $current = $DB->get_record('photogallery_submission', [
                'id' => $submission->id,
                'photogalleryid' => $cm->instance,
            ]);
            if (
                !$current
                || (
                    $expectedrevision !== null
                    && !hash_equals(self::get_revision($current, context_module::instance($cm->id)), $expectedrevision)
                )
            ) {
                throw new moodle_exception('submissionchanged', 'mod_photogallery');
            }
        } catch (\Throwable $exception) {
            $lock->release();
            throw $exception;
        }

        return [$lock, $current];
    }

    /**
     * Publishes a pending or returned photo.
     *
     * @param stdClass $submission Submission record.
     * @param \cm_info $cm Course module.
     * @param string|null $expectedrevision Revision the moderator saw; null skips the check.
     * @return bool Whether the photo was published by this call.
     */
    public static function approve(stdClass $submission, \cm_info $cm, ?string $expectedrevision = null): bool {
        global $DB;

        [$lock, $submission] = self::lock_for_decision($submission, $cm, $expectedrevision);
        try {
            if ((int) $submission->status === self::STATUS_PUBLISHED) {
                return false;
            }

            $submission->status = self::STATUS_PUBLISHED;
            $submission->feedback = null;
            $DB->update_record('photogallery_submission', (object) [
                'id' => $submission->id,
                'status' => self::STATUS_PUBLISHED,
                'feedback' => null,
            ]);
        } finally {
            $lock->release();
        }

        self::trigger('submission_approved', $submission, context_module::instance($cm->id));
        notifier::submission_approved($submission, $cm);
        self::update_completion($cm, (int) $submission->userid);

        return true;
    }

    /**
     * Sends a photo back to its author with a comment.
     *
     * The photo leaves the class view until the author sends it again.
     *
     * @param stdClass $submission Submission record.
     * @param \cm_info $cm Course module.
     * @param string $feedback Comment for the author.
     * @param string|null $expectedrevision Revision the moderator saw; null skips the check.
     * @return void
     */
    public static function return_to_author(
        stdClass $submission,
        \cm_info $cm,
        string $feedback,
        ?string $expectedrevision = null
    ): void {
        global $DB;

        $feedback = trim(clean_param($feedback, PARAM_TEXT));
        if ($feedback === '') {
            throw new moodle_exception('feedbackrequired', 'mod_photogallery');
        }
        if (\core_text::strlen($feedback) > self::FEEDBACK_MAX_LENGTH) {
            throw new moodle_exception('feedbacktoolong', 'mod_photogallery', '', self::FEEDBACK_MAX_LENGTH);
        }
        [$lock, $submission] = self::lock_for_decision($submission, $cm, $expectedrevision);
        try {
            $submission->status = self::STATUS_RETURNED;
            $submission->feedback = $feedback;
            $DB->update_record('photogallery_submission', (object) [
                'id' => $submission->id,
                'status' => self::STATUS_RETURNED,
                'feedback' => $feedback,
            ]);
        } finally {
            $lock->release();
        }

        // The photo left the class view, so no prepared download keeps it.
        zip_exporter::delete_all(context_module::instance($cm->id));
        self::trigger('submission_returned', $submission, context_module::instance($cm->id));
        notifier::submission_returned($submission, $cm);
        self::update_completion($cm, (int) $submission->userid);
    }

    /**
     * Deletes a photo at once, with its files.
     *
     * @param stdClass $submission Submission record.
     * @param \cm_info $cm Course module.
     * @param string|null $expectedrevision Revision shown on the confirmation; null skips the check.
     * @return void
     */
    public static function delete(stdClass $submission, \cm_info $cm, ?string $expectedrevision = null): void {
        global $DB;

        $context = context_module::instance($cm->id);
        [$lock, $submission] = self::lock_for_decision($submission, $cm, $expectedrevision);
        try {
            $transaction = $DB->start_delegated_transaction();
            $DB->delete_records('photogallery_submission', ['id' => $submission->id]);
            self::delete_files($context, (int) $submission->id);
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }

        zip_exporter::delete_all($context);
        self::trigger('submission_deleted', $submission, $context);
        self::update_completion($cm, (int) $submission->userid);
    }

    /**
     * Deletes every student photo of a gallery, without events.
     *
     * @param int $galleryid Gallery instance ID.
     * @param \context $context Activity context.
     * @return void
     */
    public static function delete_all_for_gallery(int $galleryid, \context $context): void {
        global $DB;

        $fs = get_file_storage();
        $fs->delete_area_files($context->id, 'mod_photogallery', self::FILEAREA);
        $fs->delete_area_files($context->id, 'mod_photogallery', self::THUMBS_FILEAREA);
        $DB->delete_records('photogallery_submission', ['photogalleryid' => $galleryid]);
        zip_exporter::delete_all($context);
    }

    /**
     * Deletes the files of one submission.
     *
     * @param \context $context Activity context.
     * @param int $submissionid Submission ID.
     * @return void
     */
    public static function delete_files(\context $context, int $submissionid): void {
        $fs = get_file_storage();
        $fs->delete_area_files($context->id, 'mod_photogallery', self::FILEAREA, $submissionid);
        $fs->delete_area_files($context->id, 'mod_photogallery', self::THUMBS_FILEAREA, $submissionid);
    }

    /**
     * Returns the student photos a user may see, newest first.
     *
     * Students see published photos and their own; moderators see every
     * status. In separate groups mode only the user's groups are included.
     *
     * @param stdClass $gallery Gallery record.
     * @param \cm_info $cm Course module.
     * @param int $userid Viewer ID.
     * @param int $groupfilter Only this group when positive.
     * @param int|null $status Only this status when given.
     * @param int $limitfrom First record to return, for paging.
     * @param int $limitnum Most records to return, 0 for all.
     * @param bool $oldestfirst Oldest first instead of newest first.
     * @param int[]|null $onlyids Only these submissions when given.
     * @return stdClass[] Submission records indexed by ID.
     */
    public static function get_visible(
        stdClass $gallery,
        \cm_info $cm,
        int $userid,
        int $groupfilter = 0,
        ?int $status = null,
        int $limitfrom = 0,
        int $limitnum = 0,
        bool $oldestfirst = false,
        ?array $onlyids = null
    ): array {
        global $DB;

        [$where, $params] = self::visible_sql($gallery, $cm, $userid, $groupfilter, $status);
        if ($onlyids !== null) {
            if (!$onlyids) {
                return [];
            }
            [$insql, $inparams] = $DB->get_in_or_equal(array_map('intval', $onlyids), SQL_PARAMS_NAMED, 'only');
            $where .= " AND s.id {$insql}";
            $params += $inparams;
        }
        $order = $oldestfirst ? 's.timecreated ASC, s.id ASC' : 's.timecreated DESC, s.id DESC';

        return $DB->get_records_sql(
            "SELECT s.*
               FROM {photogallery_submission} s
              WHERE {$where}
           ORDER BY {$order}",
            $params,
            $limitfrom,
            $limitnum
        );
    }

    /**
     * Counts the student photos {@see self::get_visible()} would return.
     *
     * @param stdClass $gallery Gallery record.
     * @param \cm_info $cm Course module.
     * @param int $userid Viewer ID.
     * @param int $groupfilter Only this group when positive.
     * @param int|null $status Only this status when given.
     * @return int
     */
    public static function count_visible(
        stdClass $gallery,
        \cm_info $cm,
        int $userid,
        int $groupfilter = 0,
        ?int $status = null
    ): int {
        global $DB;

        [$where, $params] = self::visible_sql($gallery, $cm, $userid, $groupfilter, $status);

        return (int) $DB->count_records_sql("SELECT COUNT(1) FROM {photogallery_submission} s WHERE {$where}", $params);
    }

    /**
     * Counts the stored photos of the visible submissions and adds up their size.
     *
     * One query, for checking a download against its limits before building it.
     *
     * @param stdClass $gallery Gallery record.
     * @param \cm_info $cm Course module.
     * @param int $userid Viewer ID.
     * @param int $groupfilter Only this group when positive.
     * @param int|null $status Only this status when given.
     * @return int[] [files, bytes]
     */
    public static function measure_visible(
        stdClass $gallery,
        \cm_info $cm,
        int $userid,
        int $groupfilter = 0,
        ?int $status = null
    ): array {
        global $DB;

        [$where, $params] = self::visible_sql($gallery, $cm, $userid, $groupfilter, $status);
        $params += [
            'fcontextid' => context_module::instance($cm->id)->id,
            'fcomponent' => 'mod_photogallery',
            'ffilearea' => self::FILEAREA,
            'fdot' => '.',
        ];
        $record = $DB->get_record_sql(
            "SELECT COUNT(f.id) AS files, COALESCE(SUM(f.filesize), 0) AS bytes
               FROM {photogallery_submission} s
               JOIN {files} f ON f.itemid = s.id AND f.contextid = :fcontextid AND f.component = :fcomponent
                             AND f.filearea = :ffilearea AND f.filename <> :fdot
              WHERE {$where}",
            $params
        );

        return [(int) $record->files, (int) $record->bytes];
    }

    /**
     * Builds the conditions of {@see self::get_visible()}.
     *
     * @param stdClass $gallery Gallery record.
     * @param \cm_info $cm Course module.
     * @param int $userid Viewer ID.
     * @param int $groupfilter Only this group when positive.
     * @param int|null $status Only this status when given.
     * @return array [SQL condition on alias s, parameters]
     */
    private static function visible_sql(
        stdClass $gallery,
        \cm_info $cm,
        int $userid,
        int $groupfilter,
        ?int $status
    ): array {
        global $DB;

        $context = context_module::instance($cm->id);
        // A restored photo is left out until it has been checked.
        $where = ['s.photogalleryid = :galleryid', 's.mediaready = 1'];
        $params = ['galleryid' => $gallery->id];

        if (!has_capability('mod/photogallery:moderate', $context, $userid)) {
            $where[] = '(s.status = :published OR s.userid = :owner)';
            $params['published'] = self::STATUS_PUBLISHED;
            $params['owner'] = $userid;
        }

        $allowedgroups = self::get_restricted_groups($cm, $userid);
        if ($allowedgroups !== null) {
            [$insql, $inparams] = $DB->get_in_or_equal(
                $allowedgroups ?: [-1],
                SQL_PARAMS_NAMED,
                'grp'
            );
            $where[] = "(s.groupid {$insql} OR s.userid = :owner2)";
            $params += $inparams;
            $params['owner2'] = $userid;
        }

        if ($groupfilter > 0 && groups_get_activity_groupmode($cm) != NOGROUPS) {
            $where[] = 's.groupid = :groupfilter';
            $params['groupfilter'] = $groupfilter;
        }

        if ($status !== null) {
            $where[] = 's.status = :onlystatus';
            $params['onlystatus'] = $status;
        }

        return [implode(' AND ', $where), $params];
    }

    /**
     * Counts the photos waiting for approval that a moderator can see.
     *
     * @param \cm_info $cm Course module.
     * @param int $userid Moderator ID.
     * @return int
     */
    public static function count_pending_for_moderator(\cm_info $cm, int $userid): int {
        global $DB;

        [$where, $params] = self::visible_sql(
            (object) ['id' => (int) $cm->instance],
            $cm,
            $userid,
            0,
            self::STATUS_PENDING
        );

        return (int) $DB->count_records_sql("SELECT COUNT(1) FROM {photogallery_submission} s WHERE {$where}", $params);
    }

    /**
     * Loads the stored photos of several submissions with one query.
     *
     * @param \context $context Activity context.
     * @param int[] $submissionids Submission IDs.
     * @return stored_file[] Indexed by submission ID.
     */
    public static function get_files(\context $context, array $submissionids): array {
        return self::load_area_files($context, self::FILEAREA, $submissionids, null);
    }

    /**
     * Loads one kind of preview of several submissions with one query.
     *
     * @param \context $context Activity context.
     * @param int[] $submissionids Submission IDs.
     * @param string $mode grid or mosaic.
     * @return stored_file[] Indexed by submission ID.
     */
    public static function get_thumbnails(\context $context, array $submissionids, string $mode): array {
        return self::load_area_files($context, self::THUMBS_FILEAREA, $submissionids, '/' . $mode . '/');
    }

    /**
     * Loads the first file of each item of a file area.
     *
     * @param \context $context Activity context.
     * @param string $filearea File area.
     * @param int[] $itemids Item IDs wanted.
     * @param string|null $filepath Only files in this folder.
     * @return stored_file[] Indexed by item ID.
     */
    private static function load_area_files(\context $context, string $filearea, array $itemids, ?string $filepath): array {
        global $DB;

        $itemids = array_values(array_unique(array_map('intval', $itemids)));
        if (!$itemids) {
            return [];
        }

        // Only the items asked for, so a page costs the same in a large gallery.
        [$insql, $params] = $DB->get_in_or_equal($itemids, SQL_PARAMS_NAMED, 'item');
        $params += [
            'contextid' => $context->id,
            'component' => 'mod_photogallery',
            'filearea' => $filearea,
            'dot' => '.',
        ];
        $pathsql = '';
        if ($filepath !== null) {
            $pathsql = 'AND f.filepath = :filepath';
            $params['filepath'] = $filepath;
        }
        $fields = 'f.id AS id, f.contenthash, f.pathnamehash, f.contextid, f.component, f.filearea, f.itemid, f.filepath,
                   f.filename, f.userid, f.filesize, f.mimetype, f.status, f.source, f.author, f.license, f.timecreated,
                   f.timemodified, f.sortorder, f.referencefileid, r.repositoryid AS repositoryid,
                   r.reference AS reference, r.lastsync AS referencelastsync';
        $records = $DB->get_records_sql(
            "SELECT {$fields}
               FROM {files} f
          LEFT JOIN {files_reference} r ON f.referencefileid = r.id
              WHERE f.contextid = :contextid AND f.component = :component AND f.filearea = :filearea
                    AND f.itemid {$insql} AND f.filename <> :dot {$pathsql}
           ORDER BY f.id ASC",
            $params
        );

        $fs = get_file_storage();
        $files = [];
        foreach ($records as $record) {
            $itemid = (int) $record->itemid;
            if (!isset($files[$itemid])) {
                $files[$itemid] = $fs->get_file_instance($record);
            }
        }

        return $files;
    }

    /**
     * Whether a user may see one student photo.
     *
     * @param stdClass $submission Submission record.
     * @param \cm_info $cm Course module.
     * @param int $userid Viewer ID.
     * @return bool
     */
    public static function can_view(stdClass $submission, \cm_info $cm, int $userid): bool {
        $context = context_module::instance($cm->id);

        if ((int) $submission->photogalleryid !== (int) $cm->instance) {
            return false;
        }
        if ((int) $submission->userid === $userid && $userid > 0) {
            return true;
        }
        if (
            (int) $submission->status !== self::STATUS_PUBLISHED
            && !has_capability('mod/photogallery:moderate', $context, $userid)
        ) {
            return false;
        }

        $allowedgroups = self::get_restricted_groups($cm, $userid);

        $groupid = (int) $submission->groupid;

        return $allowedgroups === null
            || ($groupid > 0 && in_array($groupid, $allowedgroups, true));
    }

    /**
     * Returns the stored photo of a submission.
     *
     * @param stdClass $submission Submission record.
     * @param \context $context Activity context.
     * @return stored_file|null
     */
    public static function get_file(stdClass $submission, \context $context): ?stored_file {
        $files = get_file_storage()->get_area_files(
            $context->id,
            'mod_photogallery',
            self::FILEAREA,
            (int) $submission->id,
            'id ASC',
            false
        );

        return $files ? reset($files) : null;
    }

    /**
     * Returns a generated preview of a submission.
     *
     * @param stdClass $submission Submission record.
     * @param \context $context Activity context.
     * @param string $mode grid or mosaic.
     * @return stored_file|null
     */
    public static function get_thumbnail(stdClass $submission, \context $context, string $mode): ?stored_file {
        $files = get_file_storage()->get_directory_files(
            $context->id,
            'mod_photogallery',
            self::THUMBS_FILEAREA,
            (int) $submission->id,
            '/' . $mode . '/',
            false,
            false
        );

        return $files ? reset($files) : null;
    }

    /**
     * Creates the grid and mosaic previews of a stored photo.
     *
     * The photo has been checked already, so a failure means it could not be
     * read now: it is reported as a storage failure, to be tried again.
     *
     * @param stored_file $file Stored student photo.
     * @return void
     * @throws \file_exception When no preview could be made.
     */
    public static function generate_thumbnails(stored_file $file): void {
        $previews = self::render_thumbnails($file);
        if (!$previews) {
            throw new \file_exception('storedfilecannotread', '', $file->get_filename());
        }
        self::save_thumbnails((int) $file->get_contextid(), (int) $file->get_itemid(), $previews);
    }

    /**
     * Makes the previews of a submission, unless its photo changed since they were asked for.
     *
     * The resizing happens outside the activity lock; the check and the saving inside it.
     *
     * @param context_module $context Activity context.
     * @param int $submissionid Submission ID.
     * @param string $contenthash Content of the photo the previews are for.
     * @return bool Whether previews were saved.
     */
    public static function generate_thumbnails_for(context_module $context, int $submissionid, string $contenthash): bool {
        $file = self::get_files($context, [$submissionid])[$submissionid] ?? null;
        if (!$file instanceof stored_file || $file->get_contenthash() !== $contenthash) {
            return false;
        }
        $previews = self::render_thumbnails($file);
        if (!$previews) {
            // The photo was checked when it was stored, so this is a reading or memory failure: try again later.
            throw new \file_exception('storedfilecannotread', '', $file->get_filename());
        }

        $lock = media_lock::acquire((int) $context->instanceid);
        try {
            $current = self::get_files($context, [$submissionid])[$submissionid] ?? null;
            if (!$current instanceof stored_file || $current->get_contenthash() !== $contenthash) {
                return false;
            }
            self::save_thumbnails((int) $context->id, $submissionid, $previews);
        } finally {
            $lock->release();
        }

        return true;
    }

    /**
     * Resizes a photo into its previews, without saving them.
     *
     * @param stored_file|null $file Photo.
     * @return array Mode => [image data, mimetype].
     */
    private static function render_thumbnails(?stored_file $file): array {
        $previews = [];
        if (!$file instanceof stored_file) {
            return $previews;
        }
        foreach (self::SIZES as $mode => [$width, $height]) {
            $data = $file->resize_image($width, $height);
            $info = $data ? @getimagesizefromstring($data) : false;
            if ($info !== false) {
                $previews[$mode] = [$data, $info['mime']];
            }
        }

        return $previews;
    }

    /**
     * Replaces the stored previews of a submission.
     *
     * @param int $contextid Activity context ID.
     * @param int $submissionid Submission ID.
     * @param array $previews From render_thumbnails().
     * @return void
     */
    private static function save_thumbnails(int $contextid, int $submissionid, array $previews): void {
        $fs = get_file_storage();
        $fs->delete_area_files($contextid, 'mod_photogallery', self::THUMBS_FILEAREA, $submissionid);
        foreach ($previews as $mode => [$data, $mimetype]) {
            $fs->create_file_from_string([
                'contextid' => $contextid,
                'component' => 'mod_photogallery',
                'filearea' => self::THUMBS_FILEAREA,
                'itemid' => $submissionid,
                'filepath' => '/' . $mode . '/',
                'filename' => 'preview',
                'mimetype' => $mimetype,
            ], $data);
        }
    }

    /**
     * Returns the groups a user is limited to, or null when not limited.
     *
     * @param \cm_info $cm Course module.
     * @param int $userid User ID.
     * @return int[]|null
     */
    private static function get_restricted_groups(\cm_info $cm, int $userid): ?array {
        if (groups_get_activity_groupmode($cm) != SEPARATEGROUPS) {
            return null;
        }
        if (has_capability('moodle/site:accessallgroups', context_module::instance($cm->id), $userid)) {
            return null;
        }

        return array_map('intval', array_keys(groups_get_all_groups($cm->course, $userid, $cm->groupingid)));
    }

    /**
     * Refuses a group the student does not belong to.
     *
     * @param \cm_info $cm Course module.
     * @param int $userid User ID.
     * @param int $groupid Chosen group.
     * @return void
     */
    private static function require_valid_group(\cm_info $cm, int $userid, int $groupid): void {
        $groups = self::get_submitter_groups($cm, $userid);
        $valid = $groupid === 0
            ? empty($groups) && groups_get_activity_groupmode($cm) != SEPARATEGROUPS
            : isset($groups[$groupid]);

        if (!$valid) {
            throw new moodle_exception('invalidsubmissiongroup', 'mod_photogallery');
        }
    }

    /**
     * Copies, validates and sanitises the uploaded draft.
     *
     * @param int $draftitemid User draft item ID.
     * @param \cm_info $cm Course module.
     * @param bool $required Whether a photo must be present.
     * @return int Snapshot draft item ID holding one sanitised image.
     */
    private static function prepare_draft(int $draftitemid, \cm_info $cm, bool $required): int {
        $options = self::get_file_options($cm->get_course());
        $snapshotid = photogallery_create_draft_snapshot($draftitemid);

        try {
            $files = image_validator::get_draft_stats($snapshotid, $options);
            if ($files['count'] > 1 || ($required && $files['count'] === 0)) {
                throw new moodle_exception('submissionphotorequired', 'mod_photogallery');
            }
            image_validator::sanitize_draft_area($snapshotid, $options);
        } catch (\Throwable $exception) {
            photogallery_cleanup_draft_snapshots([$snapshotid]);
            throw $exception;
        }

        return $snapshotid;
    }

    /**
     * Returns the single file of a draft area.
     *
     * @param int $draftitemid Draft item ID.
     * @return stored_file|null
     */
    private static function get_draft_file(int $draftitemid): ?stored_file {
        $files = photogallery_get_draft_files($draftitemid);

        return $files ? reset($files) : null;
    }

    /**
     * Saves the sanitised draft photo and removes the previews of the earlier one.
     *
     * @param int $snapshotid Snapshot draft item ID.
     * @param context_module $context Activity context.
     * @param int $submissionid Submission ID.
     * @return string Content hash of the stored photo.
     */
    private static function store_photo(int $snapshotid, context_module $context, int $submissionid): string {
        file_save_draft_area_files(
            $snapshotid,
            $context->id,
            'mod_photogallery',
            self::FILEAREA,
            $submissionid,
            ['subdirs' => 0, 'maxfiles' => 1]
        );

        $file = get_file_storage()->get_area_files(
            $context->id,
            'mod_photogallery',
            self::FILEAREA,
            $submissionid,
            'id ASC',
            false
        );
        $file = reset($file);
        if (!$file instanceof stored_file) {
            throw new moodle_exception('submissionphotorequired', 'mod_photogallery');
        }
        if (!image_validator::is_sanitised($file)) {
            image_validator::mark_sanitised($file);
        }

        // The previews of an earlier photo go; new ones are made in the background.
        self::save_thumbnails((int) $context->id, $submissionid, []);

        return $file->get_contenthash();
    }

    /**
     * Normalises the student text.
     *
     * @param string $caption Raw text.
     * @return string
     */
    private static function clean_caption(string $caption): string {
        $caption = trim(clean_param($caption, PARAM_TEXT));
        if (\core_text::strlen($caption) > metadata_manager::CAPTION_MAX_LENGTH) {
            throw new moodle_exception('captiontoolong', 'mod_photogallery', '', metadata_manager::CAPTION_MAX_LENGTH);
        }

        return $caption;
    }

    /**
     * Normalises the alternative text.
     *
     * @param string $alttext Raw text.
     * @return string
     */
    private static function clean_alttext(string $alttext): string {
        $alttext = trim(clean_param($alttext, PARAM_TEXT));
        if (\core_text::strlen($alttext) > self::ALTTEXT_MAX_LENGTH) {
            throw new moodle_exception('alttexttoolong', 'mod_photogallery', '', self::ALTTEXT_MAX_LENGTH);
        }

        return $alttext;
    }

    /**
     * Counts the published photos of one student, for activity completion.
     *
     * @param int $galleryid Gallery instance ID.
     * @param int $userid Student ID.
     * @return int
     */
    public static function count_published_for_user(int $galleryid, int $userid): int {
        global $DB;

        return $DB->count_records('photogallery_submission', [
            'photogalleryid' => $galleryid,
            'userid' => $userid,
            'status' => self::STATUS_PUBLISHED,
            // A restored photo counts once it has been checked and can be shown.
            'mediaready' => 1,
        ]);
    }

    /**
     * Recalculates the completion state of a student after a change.
     *
     * @param \cm_info $cm Course module.
     * @param int $userid Student ID.
     * @return void
     */
    public static function update_completion(\cm_info $cm, int $userid): void {
        if (empty($cm->customdata['customcompletionrules']['completionsubmissions'])) {
            return;
        }

        $completion = new \completion_info($cm->get_course());
        if ($completion->is_enabled($cm) == COMPLETION_TRACKING_AUTOMATIC) {
            $completion->update_state($cm, COMPLETION_UNKNOWN, $userid);
        }
    }

    /**
     * Triggers a submission event.
     *
     * @param string $name Event class name.
     * @param stdClass $submission Submission record.
     * @param context_module $context Activity context.
     * @return void
     */
    private static function trigger(string $name, stdClass $submission, context_module $context): void {
        $class = '\\mod_photogallery\\event\\' . $name;
        $event = $class::create([
            'objectid' => (int) $submission->id,
            'context' => $context,
            'relateduserid' => (int) $submission->userid,
        ]);
        $event->add_record_snapshot('photogallery_submission', $submission);
        $event->trigger();
    }
}
