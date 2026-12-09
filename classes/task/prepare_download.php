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
 * Prepares a gallery download in the background.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\task;

use core\task\adhoc_task;
use mod_photogallery\local\failure;
use mod_photogallery\local\notifier;
use mod_photogallery\local\zip_exporter;
use moodle_url;

/**
 * Builds the ZIP file a user asked for and tells them when it is ready.
 *
 * Runs as the user who asked, so the archive holds exactly what they may see
 * at the time it is built.
 */
class prepare_download extends adhoc_task {
    /**
     * Builds the archive.
     *
     * @return void
     */
    public function execute(): void {
        global $DB;

        $data = $this->get_custom_data();
        $userid = (int) $this->get_userid();
        $cmid = (int) ($data->cmid ?? 0);
        $groupid = (int) ($data->groupid ?? 0);

        $cm = get_coursemodule_from_id('photogallery', $cmid, 0, false, IGNORE_MISSING);
        $user = \core_user::get_user($userid);
        if (!$cm || !$user || $user->deleted) {
            return;
        }
        $context = \core\context\module::instance($cm->id);
        if (!has_capability('mod/photogallery:downloadall', $context, $user)) {
            return;
        }
        $cminfo = get_fast_modinfo($cm->course, $userid)->get_cm($cm->id);
        $gallery = $DB->get_record('photogallery', ['id' => $cm->instance], '*', MUST_EXIST);
        $url = new moodle_url('/mod/photogallery/download.php', ['id' => $cm->id, 'group' => $groupid]);

        try {
            zip_exporter::prepare($gallery, $cminfo, $userid, $groupid);
        } catch (\Throwable $exception) {
            if (!failure::is_permanent($exception)) {
                // A storage or database failure: Moodle runs this task again later.
                throw $exception;
            }
            notifier::download_finished($user, $cminfo, $url, $exception->getMessage());
            return;
        }
        notifier::download_finished($user, $cminfo, $url);
    }
}
