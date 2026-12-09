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
 * Checks restored student photos in the background.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\task;

use core\task\adhoc_task;
use mod_photogallery\local\failure;
use mod_photogallery\local\image_validator;
use mod_photogallery\local\media_lock;
use mod_photogallery\local\submission_manager;
use stored_file;

/**
 * Re-encodes restored student photos and makes their previews, a batch at a time.
 *
 * Each run handles {@see self::BATCH} photos and queues the next batch. A photo
 * already checked and with its previews, for example one the student replaced
 * meanwhile, is skipped.
 * A photo that is not a valid image is deleted, as it could never be shown. Any
 * other failure, such as storage or database trouble, keeps the photo and fails
 * the run, so Moodle tries the same batch again later.
 */
class process_restored_submissions extends adhoc_task {
    /** @var int Photos handled by one run. */
    public const BATCH = 25;

    /**
     * Queues the next batch of a gallery.
     *
     * @param int $cmid Course module ID.
     * @param int $afterid Last submission handled.
     * @return void
     */
    public static function queue(int $cmid, int $afterid = 0): void {
        $task = new self();
        $task->set_custom_data((object) ['cmid' => $cmid, 'afterid' => $afterid]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Handles one batch.
     *
     * @return void
     */
    public function execute(): void {
        global $DB;

        $data = $this->get_custom_data();
        $cm = get_coursemodule_from_id('photogallery', (int) ($data->cmid ?? 0), 0, false, IGNORE_MISSING);
        if (!$cm) {
            return;
        }
        $context = \core\context\module::instance($cm->id);
        $afterid = (int) ($data->afterid ?? 0);

        $submissions = $DB->get_records_select(
            'photogallery_submission',
            'photogalleryid = :galleryid AND id > :afterid',
            ['galleryid' => $cm->instance, 'afterid' => $afterid],
            'id ASC',
            '*',
            0,
            self::BATCH
        );

        $lastid = $afterid;
        foreach ($submissions as $submission) {
            $lastid = (int) $submission->id;
            $lock = media_lock::acquire((int) $cm->id);
            try {
                $file = submission_manager::get_file($submission, $context);
                $checked = $file instanceof stored_file && image_validator::is_sanitised($file);
                if ($checked && submission_manager::get_thumbnail($submission, $context, 'grid')) {
                    self::mark_ready($submission);
                    continue;
                }
                try {
                    if (!$file instanceof stored_file) {
                        throw new \moodle_exception('submissionphotorequired', 'mod_photogallery');
                    }
                    if (!$checked) {
                        image_validator::validate_stored_file($file);
                        image_validator::sanitize_stored_file($file);
                    }
                    submission_manager::generate_thumbnails(get_file_storage()->get_file_by_id($file->get_id()));
                    self::mark_ready($submission);
                } catch (\Throwable $exception) {
                    if (!failure::is_permanent($exception)) {
                        // Kept as it is; this batch runs again later from the same place.
                        mtrace('Photo gallery restored photo ' . $submission->id . ' will be tried again: '
                            . $exception->getMessage());
                        throw $exception;
                    }
                    // Not a readable image: it could never be shown.
                    mtrace('Photo gallery restored photo ' . $submission->id . ' removed: ' . $exception->getMessage());
                    submission_manager::delete_files($context, (int) $submission->id);
                    $DB->delete_records('photogallery_submission', ['id' => $submission->id]);
                }
            } finally {
                $lock->release();
            }
        }

        if (count($submissions) === self::BATCH) {
            self::queue((int) $cm->id, $lastid);
        }
    }

    /**
     * Lets a checked photo appear in lists and counts.
     *
     * @param \stdClass $submission Submission record.
     * @return void
     */
    private static function mark_ready(\stdClass $submission): void {
        global $DB;

        if (empty($submission->mediaready)) {
            $DB->set_field('photogallery_submission', 'mediaready', 1, ['id' => $submission->id]);
        }
    }
}
