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
 * Deletes old prepared gallery downloads.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\task;

use core\task\scheduled_task;
use mod_photogallery\local\zip_exporter;

/**
 * Prepared downloads hold photos and names of students, so they are kept for one day only.
 */
class cleanup_downloads extends scheduled_task {
    /**
     * Name shown to administrators.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('taskcleanupdownloads', 'mod_photogallery');
    }

    /**
     * Deletes the expired downloads and the ZIP imports no task will finish.
     *
     * @return void
     */
    public function execute(): void {
        mtrace('Photo gallery downloads deleted: ' . zip_exporter::delete_expired());
        mtrace('Photo gallery abandoned ZIP imports deleted: ' . zip_exporter::delete_abandoned_imports());
    }
}
