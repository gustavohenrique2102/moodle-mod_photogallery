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
 * Recalculates the completion of a student after a background change.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\task;

use core\task\adhoc_task;
use mod_photogallery\local\submission_manager;

/**
 * Updates the "add photos" completion of one student.
 *
 * Queued in the same database transaction as the change it follows, so the
 * recalculation cannot be lost; it reads the current state, so running it
 * again is harmless, and a failure is tried again by Moodle.
 */
class recalculate_completion extends adhoc_task {
    /**
     * Queues a recalculation. Inside a transaction, it is kept only if the transaction commits.
     *
     * @param int $cmid Course module ID.
     * @param int $userid Student ID.
     * @return void
     */
    public static function queue(int $cmid, int $userid): void {
        $task = new self();
        $task->set_custom_data((object) ['cmid' => $cmid, 'userid' => $userid]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Recalculates.
     *
     * @return void
     */
    public function execute(): void {
        $data = $this->get_custom_data();
        $cm = get_coursemodule_from_id('photogallery', (int) ($data->cmid ?? 0), 0, false, IGNORE_MISSING);
        $userid = (int) ($data->userid ?? 0);
        if (!$cm || $userid <= 0) {
            return;
        }
        submission_manager::update_completion(get_fast_modinfo($cm->course)->get_cm($cm->id), $userid);
    }
}
