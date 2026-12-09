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
 * A photo that is not a valid image is deleted, as it could never be shown. A
 * photo that fails for another reason, such as storage or database trouble, is
 * kept hidden and tried again by a separate task, a few times with a growing
 * delay, while the batches go on.
 */
class process_restored_submissions extends adhoc_task {
    /** @var int Photos handled by one run. */
    public const BATCH = 25;

    /** @var int Times a photo that fails for a temporary reason is tried again. */
    public const MAX_RETRIES = 5;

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
     * Queues another try for photos that failed for a temporary reason.
     *
     * @param int $cmid Course module ID.
     * @param int[] $ids Submission IDs.
     * @param int $retry Number of this try, from 1.
     * @return void
     */
    public static function queue_retry(int $cmid, array $ids, int $retry): void {
        $task = new self();
        $task->set_custom_data((object) ['cmid' => $cmid, 'ids' => array_values($ids), 'retry' => $retry]);
        // 10 minutes, then 20, 40...
        $task->set_next_run_time(time() + 10 * MINSECS * (2 ** ($retry - 1)));
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Handles one batch, or one retry.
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
        $cminfo = get_fast_modinfo($cm->course)->get_cm($cm->id);
        $retry = (int) ($data->retry ?? 0);
        $afterid = (int) ($data->afterid ?? 0);

        if ($retry > 0) {
            $ids = array_map('intval', (array) ($data->ids ?? []));
            if (!$ids) {
                return;
            }
            [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
            $params['galleryid'] = $cm->instance;
            $submissions = $DB->get_records_select(
                'photogallery_submission',
                "photogalleryid = :galleryid AND id {$insql}",
                $params,
                'id ASC'
            );
        } else {
            $submissions = $DB->get_records_select(
                'photogallery_submission',
                'photogalleryid = :galleryid AND id > :afterid',
                ['galleryid' => $cm->instance, 'afterid' => $afterid],
                'id ASC',
                '*',
                0,
                self::BATCH
            );
        }

        $lastid = $afterid;
        $failed = [];
        foreach ($submissions as $submission) {
            $lastid = (int) $submission->id;
            $lock = media_lock::acquire((int) $cm->id);
            try {
                $file = submission_manager::get_file($submission, $context);
                $checked = $file instanceof stored_file && image_validator::is_sanitised($file);
                if ($checked && submission_manager::get_thumbnail($submission, $context, 'grid')) {
                    self::mark_ready($submission, $cminfo);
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
                    self::mark_ready($submission, $cminfo);
                } catch (\Throwable $exception) {
                    if (!failure::is_permanent($exception)) {
                        // Kept hidden and tried again later; the other photos go on.
                        mtrace('Photo gallery restored photo ' . $submission->id . ' will be tried again: '
                            . $exception->getMessage());
                        $failed[] = (int) $submission->id;
                        continue;
                    }
                    // Not a readable image: it could never be shown.
                    mtrace('Photo gallery restored photo ' . $submission->id . ' removed: ' . $exception->getMessage());
                    // The removal and the completion update it calls for are saved together.
                    self::in_transaction(static function () use ($DB, $submission, $cm): void {
                        $DB->delete_records('photogallery_submission', ['id' => $submission->id]);
                        recalculate_completion::queue((int) $cm->id, (int) $submission->userid);
                    });
                    submission_manager::delete_files($context, (int) $submission->id);
                }
            } finally {
                $lock->release();
            }
        }

        if ($retry === 0 && count($submissions) === self::BATCH) {
            self::queue((int) $cm->id, $lastid);
        }
        if ($failed) {
            if ($retry < self::MAX_RETRIES) {
                self::queue_retry((int) $cm->id, $failed, $retry + 1);
            } else {
                // Managers see how many restored photos are still hidden.
                mtrace('Photo gallery restored photo(s) ' . implode(', ', $failed) . ' left hidden after '
                    . self::MAX_RETRIES . ' retries');
            }
        }
    }

    /**
     * Lets a checked photo appear in lists and counts, and asks for the author's completion to be updated.
     *
     * @param \stdClass $submission Submission record.
     * @param \cm_info $cm Course module.
     * @return void
     */
    private static function mark_ready(\stdClass $submission, \cm_info $cm): void {
        global $DB;

        if (empty($submission->mediaready)) {
            // The change and the completion update it calls for are saved together.
            self::in_transaction(static function () use ($DB, $submission, $cm): void {
                $DB->set_field('photogallery_submission', 'mediaready', 1, ['id' => $submission->id]);
                recalculate_completion::queue((int) $cm->id, (int) $submission->userid);
            });
        }
    }

    /**
     * Runs database changes in one transaction, rolled back on any error.
     *
     * @param callable $changes Changes to make.
     * @return void
     */
    private static function in_transaction(callable $changes): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        try {
            $changes();
            $transaction->allow_commit();
        } catch (\Throwable $exception) {
            $transaction->rollback($exception);
        }
    }
}
