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
 * Page to reorder the gallery photographs by dragging.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

global $DB, $OUTPUT, $PAGE;

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'photogallery');
$photogallery = $DB->get_record('photogallery', ['id' => $cm->instance], '*', MUST_EXIST);

require_course_login($course, true, $cm);

$context = \core\context\module::instance($cm->id);
require_capability('mod/photogallery:manage', $context);

$PAGE->set_url(new moodle_url('/mod/photogallery/order.php', ['id' => $cm->id]));
$PAGE->set_cm($cm, $course, $photogallery);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');

$galleryname = format_string($photogallery->name, true, ['context' => $context]);
$PAGE->set_title(get_string('photoordertab', 'mod_photogallery') . moodle_page::TITLE_SEPARATOR . $galleryname);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context->get_course_context()]));

// Every photograph needs a metadata record to be moved.
\mod_photogallery\local\metadata_manager::reconcile_files((int) $photogallery->id, $context, true);
$metadata = \mod_photogallery\local\metadata_manager::get_by_pathnamehash((int) $photogallery->id);
$files = photogallery_get_display_images($context, (int) $photogallery->id, $metadata);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('editmetadata', 'mod_photogallery'));
echo \mod_photogallery\output\manage_nav::render($cm, 'order');

if (empty($files)) {
    echo $OUTPUT->notification(
        get_string('nophotosmetadata', 'mod_photogallery'),
        \core\output\notification::NOTIFY_INFO
    );
} else {
    echo $OUTPUT->render(new \mod_photogallery\output\order(
        $files,
        $context,
        (string) $photogallery->name,
        $metadata
    ));
}

echo $OUTPUT->footer();
