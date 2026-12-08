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
 * Downloads the gallery as a ZIP file.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_photogallery\local\zip_exporter;

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

global $DB, $USER;

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'photogallery');
$gallery = $DB->get_record('photogallery', ['id' => $cm->instance], '*', MUST_EXIST);

require_course_login($course, true, $cm);

$context = \core\context\module::instance($cm->id);
require_capability('mod/photogallery:downloadall', $context);

// The same group the gallery page shows.
$groupfilter = (int) groups_get_activity_group($cm, true);
$entries = zip_exporter::get_entries($gallery, $cm, (int) $USER->id, $groupfilter);
$viewurl = new moodle_url('/mod/photogallery/view.php', ['id' => $cm->id]);
if (!$entries) {
    redirect($viewurl, get_string('zipnothing', 'mod_photogallery'), null, \core\output\notification::NOTIFY_INFO);
}

\core\session\manager::write_close();
core_php_time_limit::raise();
raise_memory_limit(MEMORY_EXTRA);

$zippath = make_request_directory() . '/gallery.zip';
$packer = get_file_packer('application/zip');
if (!$packer->archive_to_pathname($entries, $zippath)) {
    throw new moodle_exception('zipcreatefailed', 'mod_photogallery', $viewurl);
}

send_temp_file($zippath, zip_exporter::get_filename($gallery, $context));
