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

use core\output\notification;
use mod_photogallery\local\zip_exporter;

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

global $DB, $OUTPUT, $PAGE, $USER;

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'photogallery');
$gallery = $DB->get_record('photogallery', ['id' => $cm->instance], '*', MUST_EXIST);

require_course_login($course, true, $cm);

$context = \core\context\module::instance($cm->id);
require_capability('mod/photogallery:downloadall', $context);

$cminfo = get_fast_modinfo($course)->get_cm($cm->id);
// The same group the gallery page shows.
$groupfilter = (int) groups_get_activity_group($cminfo, true);
$pageurl = new moodle_url('/mod/photogallery/download.php', ['id' => $cm->id]);
$viewurl = new moodle_url('/mod/photogallery/view.php', ['id' => $cm->id]);

// The archive is built in the background; the user is told when it is ready.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && optional_param('prepare', 0, PARAM_BOOL)) {
    require_sesskey();
    $refusal = zip_exporter::precheck($gallery, $cminfo, (int) $USER->id, $groupfilter);
    if ($refusal === 'zipnothing') {
        redirect($viewurl, get_string('zipnothing', 'mod_photogallery'), null, notification::NOTIFY_INFO);
    }
    if ($refusal !== null) {
        redirect($pageurl, get_string($refusal, 'mod_photogallery', (object) [
            'files' => zip_exporter::MAX_FILES,
            'size' => display_size(zip_exporter::MAX_BYTES),
        ]), null, notification::NOTIFY_WARNING);
    }
    $busy = zip_exporter::queue_if_allowed($cminfo, (int) $USER->id, $groupfilter);
    if ($busy !== null) {
        redirect($pageurl, get_string($busy, 'mod_photogallery'), null, notification::NOTIFY_WARNING);
    }
    // The page itself says the download is being prepared.
    redirect($pageurl);
}

$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($gallery->name, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => \core\context\course::instance($course->id)]));
$PAGE->activityheader->disable();

$prepared = zip_exporter::get_prepared($context, (int) $USER->id, $groupfilter);
$outdated = false;
// An older build may still be valid while a newer one is being checked.
while ($prepared && !zip_exporter::is_current($prepared, $cminfo, (int) $USER->id)) {
    // A photo in it was withdrawn or changed, or the user lost access to part of it.
    zip_exporter::delete_prepared($prepared);
    $prepared = zip_exporter::get_prepared($context, (int) $USER->id, $groupfilter);
    $outdated = true;
}
// The notice is only for a user left with no valid download.
$outdated = $outdated && !$prepared;
$queued = zip_exporter::is_queued($cminfo, (int) $USER->id, $groupfilter);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('downloadzip', 'mod_photogallery'));
echo groups_print_activity_menu($cminfo, $pageurl, true);
echo html_writer::tag('p', get_string('downloadintro', 'mod_photogallery', (object) [
    'files' => zip_exporter::MAX_FILES,
    'size' => display_size(zip_exporter::MAX_BYTES),
]));

if ($outdated) {
    echo $OUTPUT->notification(get_string('downloadoutdated', 'mod_photogallery'), notification::NOTIFY_WARNING, false);
}
if ($queued) {
    echo $OUTPUT->notification(get_string('downloadpreparing', 'mod_photogallery'), notification::NOTIFY_INFO, false);
}
if ($prepared) {
    $fileurl = moodle_url::make_pluginfile_url(
        $prepared->get_contextid(),
        'mod_photogallery',
        zip_exporter::FILEAREA,
        $prepared->get_itemid(),
        $prepared->get_filepath(),
        $prepared->get_filename(),
        true
    );
    echo html_writer::tag('p', get_string('downloadreadyinfo', 'mod_photogallery', (object) [
        'time' => userdate($prepared->get_timecreated()),
        'size' => display_size($prepared->get_filesize()),
    ]));
    echo html_writer::link($fileurl, get_string('downloadfile', 'mod_photogallery'), ['class' => 'btn btn-primary me-2']);
}
if (!$queued) {
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false), 'class' => 'd-inline']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'prepare', 'value' => 1]);
    echo html_writer::tag(
        'button',
        get_string($prepared ? 'downloadprepareagain' : 'downloadprepare', 'mod_photogallery'),
        ['type' => 'submit', 'class' => $prepared ? 'btn btn-outline-secondary' : 'btn btn-primary']
    );
    echo html_writer::end_tag('form');
}
echo html_writer::div(html_writer::link($viewurl, get_string('backtogallery', 'mod_photogallery')), 'mt-3');

echo $OUTPUT->footer();
