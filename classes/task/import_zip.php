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
 * Adds the photos of an uploaded ZIP file in the background.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\task;

use core\task\adhoc_task;
use mod_photogallery\local\failure;
use mod_photogallery\local\media_lock;
use mod_photogallery\local\metadata_manager;
use mod_photogallery\local\notifier;
use mod_photogallery\local\zip_importer;

/**
 * Extracts, checks and re-encodes the photos of a ZIP file, then adds them to the gallery.
 *
 * The ZIP file is kept in the activity until it is imported or rejected for good;
 * after any other failure the task is tried again with it.
 */
class import_zip extends adhoc_task {
    /** @var string File area holding the ZIP files waiting to be imported. */
    public const FILEAREA = 'importqueue';

    /**
     * Imports the photos.
     *
     * @return void
     */
    public function execute(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/photogallery/lib.php');

        $data = $this->get_custom_data();
        $zip = get_file_storage()->get_file_by_id((int) ($data->fileid ?? 0));
        $cm = get_coursemodule_from_id('photogallery', (int) ($data->cmid ?? 0), 0, false, IGNORE_MISSING);
        if (!$zip || !$cm) {
            return;
        }
        $context = \core\context\module::instance($cm->id);
        if ((int) $zip->get_contextid() !== (int) $context->id || $zip->get_filearea() !== self::FILEAREA) {
            return;
        }

        // The teacher must still be allowed to change the activity when the photos go in.
        $user = \core_user::get_user((int) $this->get_userid());
        if (
            !$user
            || $user->deleted
            || $user->suspended
            || !has_capability('moodle/course:manageactivities', $context, $user)
        ) {
            mtrace('Photo gallery ' . $cm->instance . ': ZIP import dropped, its sender may no longer edit the activity');
            $zip->delete();
            return;
        }
        $course = get_course($cm->course);
        $cminfo = get_fast_modinfo($course)->get_cm($cm->id);
        $gallery = $DB->get_record('photogallery', ['id' => $cm->instance], '*', MUST_EXIST);

        $count = 0;
        $error = null;
        $lock = media_lock::acquire((int) $cm->id);
        try {
            try {
                $count = zip_importer::import($zip, $context, $course);
            } catch (\Throwable $exception) {
                if (!failure::is_permanent($exception)) {
                    // Nothing was added; the ZIP is kept for the next attempt of this task.
                    throw $exception;
                }
                // A ZIP that breaks the rules is not tried again; the teacher is told why.
                $error = $exception->getMessage();
            }
            // Imported or rejected: either way this ZIP is done.
            $zip->delete();
            if ($count > 0) {
                try {
                    metadata_manager::reconcile_files((int) $gallery->id, $context, true);
                    metadata_manager::sync_sortorder_from_files((int) $gallery->id, $context);
                } catch (\Throwable $exception) {
                    // The photos are in; their records are made by the media check instead.
                    mtrace('Photo gallery ' . $gallery->id . ': photo records left for later: ' . $exception->getMessage());
                    sanitize_existing_media::queue_gallery((int) $gallery->id);
                }
            }
        } finally {
            $lock->release();
        }

        if ($count > 0) {
            photogallery_queue_missing_previews((int) $gallery->id, $context, (int) $gallery->previewcount);
            rebuild_course_cache($course->id, true);
        }
        mtrace('Photo gallery ' . $gallery->id . ': ' . ($error ?? $count . ' photo(s) imported'));
        notifier::import_finished($user, $cminfo, $count, $error);
    }
}
