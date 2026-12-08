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
use moodle_exception;
use stdClass;
use stored_file;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/photogallery/lib.php');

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
        return !empty($gallery->allowsubmissions)
            && has_capability('mod/photogallery:submit', $context, $userid)
            && self::count_for_user((int) $gallery->id, $userid) < (int) $gallery->maxpersubmitter;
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
     * Moderators can always delete. Authors can delete while they can edit.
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

        return has_capability('mod/photogallery:moderate', $context, $userid)
            || self::can_edit($gallery, $submission, $context, $userid);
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

        $lock = media_lock::acquire((int) $cm->id);
        $snapshotid = 0;
        try {
            if (!self::can_submit($gallery, $context, $userid)) {
                throw new moodle_exception('submissionlimitreached', 'mod_photogallery');
            }

            $snapshotid = self::prepare_draft($draftitemid, $cm, true);

            $now = time();
            $submission = (object) [
                'photogalleryid' => (int) $gallery->id,
                'userid' => $userid,
                'groupid' => $groupid,
                'caption' => self::clean_caption($caption),
                'alttext' => self::clean_alttext($alttext),
                'status' => empty($gallery->requireapproval) ? self::STATUS_PUBLISHED : self::STATUS_PENDING,
                'approvedonce' => 0,
                'timecreated' => $now,
                'timemodified' => $now,
            ];
            $submission->id = $DB->insert_record('photogallery_submission', $submission);

            self::store_photo($snapshotid, $context, (int) $submission->id);
        } finally {
            photogallery_cleanup_draft_snapshots([$snapshotid]);
            $lock->release();
        }

        self::trigger('submission_created', $submission, $context);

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
        $lock = media_lock::acquire((int) $cm->id);
        $snapshotid = 0;
        try {
            $current = $DB->get_record(
                'photogallery_submission',
                ['id' => $submission->id, 'photogalleryid' => $gallery->id],
                '*',
                MUST_EXIST
            );

            $replacephoto = false;
            if ($draftitemid !== null && $draftitemid > 0) {
                $snapshotid = self::prepare_draft($draftitemid, $cm, false);
                $newfile = self::get_draft_file($snapshotid);
                $oldfile = self::get_file($current, $context);
                $replacephoto = $newfile instanceof stored_file
                    && (!$oldfile instanceof stored_file
                        || $oldfile->get_contenthash() !== $newfile->get_contenthash());
            }

            $caption = self::clean_caption($caption);
            $alttext = self::clean_alttext($alttext);
            $changed = $replacephoto
                || $caption !== (string) $current->caption
                || $alttext !== (string) $current->alttext;

            if (!$changed) {
                return $current;
            }

            $current->caption = $caption;
            $current->alttext = $alttext;
            $current->timemodified = time();
            if (!empty($gallery->requireapproval) && (int) $current->status === self::STATUS_PUBLISHED) {
                $current->status = self::STATUS_PENDING;
                $current->approvedonce = 1;
            }
            $DB->update_record('photogallery_submission', $current);

            if ($replacephoto) {
                self::store_photo($snapshotid, $context, (int) $current->id);
            }
        } finally {
            photogallery_cleanup_draft_snapshots([$snapshotid]);
            $lock->release();
        }

        self::trigger('submission_updated', $current, $context);

        return $current;
    }

    /**
     * Publishes a pending photo.
     *
     * @param stdClass $submission Submission record.
     * @param \cm_info $cm Course module.
     * @return void
     */
    public static function approve(stdClass $submission, \cm_info $cm): void {
        global $DB;

        if ((int) $submission->status === self::STATUS_PUBLISHED) {
            return;
        }

        $submission->status = self::STATUS_PUBLISHED;
        $DB->set_field('photogallery_submission', 'status', self::STATUS_PUBLISHED, ['id' => $submission->id]);

        self::trigger('submission_approved', $submission, context_module::instance($cm->id));
    }

    /**
     * Deletes a photo at once, with its files.
     *
     * @param stdClass $submission Submission record.
     * @param \cm_info $cm Course module.
     * @return void
     */
    public static function delete(stdClass $submission, \cm_info $cm): void {
        global $DB;

        $context = context_module::instance($cm->id);
        self::delete_files($context, (int) $submission->id);
        $DB->delete_records('photogallery_submission', ['id' => $submission->id]);

        self::trigger('submission_deleted', $submission, $context);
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
     * Moderators see every photo, pending ones included. Other users see
     * published photos of the groups they can access and all of their own.
     *
     * @param stdClass $gallery Gallery record.
     * @param \cm_info $cm Course module.
     * @param int $userid Viewer ID.
     * @param int $groupfilter Only this group when positive.
     * @return stdClass[] Submission records indexed by ID.
     */
    public static function get_visible(
        stdClass $gallery,
        \cm_info $cm,
        int $userid,
        int $groupfilter = 0
    ): array {
        global $DB;

        $context = context_module::instance($cm->id);
        $where = ['s.photogalleryid = :galleryid'];
        $params = ['galleryid' => $gallery->id];

        if (!has_capability('mod/photogallery:moderate', $context, $userid)) {
            $where[] = '(s.status = :published OR s.userid = :owner)';
            $params['published'] = self::STATUS_PUBLISHED;
            $params['owner'] = $userid;

            $allowedgroups = self::get_restricted_groups($cm, $userid);
            if ($allowedgroups !== null) {
                [$insql, $inparams] = $DB->get_in_or_equal(
                    array_merge([0], $allowedgroups),
                    SQL_PARAMS_NAMED,
                    'grp'
                );
                $where[] = "(s.groupid {$insql} OR s.userid = :owner2)";
                $params += $inparams;
                $params['owner2'] = $userid;
            }
        }

        if ($groupfilter > 0 && groups_get_activity_groupmode($cm) != NOGROUPS) {
            $where[] = 's.groupid = :groupfilter';
            $params['groupfilter'] = $groupfilter;
        }

        return $DB->get_records_sql(
            'SELECT s.*
               FROM {photogallery_submission} s
              WHERE ' . implode(' AND ', $where) . '
           ORDER BY s.timecreated DESC, s.id DESC',
            $params
        );
    }

    /**
     * Returns the photos waiting for approval.
     *
     * @param stdClass $gallery Gallery record.
     * @param \cm_info $cm Course module.
     * @param int $groupfilter Only this group when positive.
     * @return stdClass[] Oldest first, indexed by ID.
     */
    public static function get_pending(stdClass $gallery, \cm_info $cm, int $groupfilter = 0): array {
        global $DB;

        $params = ['galleryid' => $gallery->id, 'pending' => self::STATUS_PENDING];
        $groupsql = '';
        if ($groupfilter > 0 && groups_get_activity_groupmode($cm) != NOGROUPS) {
            $groupsql = ' AND groupid = :groupfilter';
            $params['groupfilter'] = $groupfilter;
        }

        return $DB->get_records_select(
            'photogallery_submission',
            'photogalleryid = :galleryid AND status = :pending' . $groupsql,
            $params,
            'timemodified ASC, id ASC'
        );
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
        if (has_capability('mod/photogallery:moderate', $context, $userid)) {
            return true;
        }
        if ((int) $submission->status !== self::STATUS_PUBLISHED) {
            return false;
        }

        $allowedgroups = self::get_restricted_groups($cm, $userid);

        return $allowedgroups === null
            || (int) $submission->groupid === 0
            || in_array((int) $submission->groupid, $allowedgroups, true);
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
     * A failure leaves no preview, and the original photo is shown instead.
     *
     * @param stored_file $file Stored student photo.
     * @return void
     */
    public static function generate_thumbnails(stored_file $file): void {
        $fs = get_file_storage();
        $fs->delete_area_files(
            $file->get_contextid(),
            'mod_photogallery',
            self::THUMBS_FILEAREA,
            $file->get_itemid()
        );

        foreach (self::SIZES as $mode => [$width, $height]) {
            $data = $file->resize_image($width, $height);
            $info = $data ? @getimagesizefromstring($data) : false;
            if ($info === false) {
                continue;
            }

            $fs->create_file_from_string([
                'contextid' => $file->get_contextid(),
                'component' => 'mod_photogallery',
                'filearea' => self::THUMBS_FILEAREA,
                'itemid' => $file->get_itemid(),
                'filepath' => '/' . $mode . '/',
                'filename' => 'preview',
                'mimetype' => $info['mime'],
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
        $valid = $groupid === 0 ? empty($groups) : isset($groups[$groupid]);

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
     * Saves the sanitised draft photo and its previews.
     *
     * @param int $snapshotid Snapshot draft item ID.
     * @param context_module $context Activity context.
     * @param int $submissionid Submission ID.
     * @return void
     */
    private static function store_photo(int $snapshotid, context_module $context, int $submissionid): void {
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

        self::generate_thumbnails($file);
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
