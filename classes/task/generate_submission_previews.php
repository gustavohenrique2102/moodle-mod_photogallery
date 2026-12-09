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
 * Makes the previews of a student photo in the background.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\task;

use core\task\adhoc_task;
use mod_photogallery\local\submission_manager;

/**
 * Resizes a student photo into its grid and mosaic previews.
 *
 * Until it runs the gallery shows a light placeholder. A task for a photo that
 * was replaced or deleted meanwhile does nothing.
 */
class generate_submission_previews extends adhoc_task {
    /**
     * Asks for the previews of a stored photo.
     *
     * @param \context $context Activity context.
     * @param int $submissionid Submission ID.
     * @param string $contenthash Content of the stored photo.
     * @return void
     */
    public static function queue(\context $context, int $submissionid, string $contenthash): void {
        $task = new self();
        $task->set_custom_data((object) [
            'contextid' => (int) $context->id,
            'submissionid' => $submissionid,
            'contenthash' => $contenthash,
        ]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Makes the previews.
     *
     * @return void
     */
    public function execute(): void {
        $data = $this->get_custom_data();
        $context = \core\context::instance_by_id((int) ($data->contextid ?? 0), IGNORE_MISSING);
        if (!$context instanceof \core\context\module) {
            return;
        }
        submission_manager::generate_thumbnails_for(
            $context,
            (int) ($data->submissionid ?? 0),
            (string) ($data->contenthash ?? '')
        );
    }
}
