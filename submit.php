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
 * Lets a student add, change or delete their own photo.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use mod_photogallery\local\submission_manager;

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

global $DB, $OUTPUT, $PAGE, $USER;

$id = required_param('id', PARAM_INT);
$submissionid = optional_param('submissionid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$returnto = optional_param('returnto', 'view', PARAM_ALPHA);

$cm = get_coursemodule_from_id('photogallery', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
$gallery = $DB->get_record('photogallery', ['id' => $cm->instance], '*', MUST_EXIST);

require_course_login($course, true, $cm);

$context = \core\context\module::instance($cm->id);
require_capability('mod/photogallery:view', $context);

$cminfo = get_fast_modinfo($course)->get_cm($cm->id);
$viewurl = new moodle_url('/mod/photogallery/view.php', ['id' => $cm->id]);
$returnurl = $returnto === 'moderate'
    ? new moodle_url('/mod/photogallery/moderate.php', ['id' => $cm->id])
    : $viewurl;
$pageurl = new moodle_url('/mod/photogallery/submit.php', ['id' => $cm->id]);
if ($submissionid > 0) {
    $pageurl->param('submissionid', $submissionid);
}

$PAGE->set_url($pageurl);
$PAGE->set_cm($cminfo, $course, $gallery);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context->get_course_context()]));

$submission = null;
if ($submissionid > 0) {
    $submission = $DB->get_record(
        'photogallery_submission',
        ['id' => $submissionid, 'photogalleryid' => $gallery->id],
        '*',
        MUST_EXIST
    );
}

// Deleting is immediate once confirmed, also for students.
if ($action === 'delete') {
    if (!$submission || !submission_manager::can_delete($gallery, $submission, $context, (int) $USER->id)) {
        throw new \core\exception\required_capability_exception($context, 'mod/photogallery:submit', 'nopermissions', '');
    }

    // Changes only through a POST carrying the session key and the version that was shown.
    if (optional_param('confirm', 0, PARAM_BOOL) && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_sesskey();
        try {
            submission_manager::delete($submission, $cminfo, required_param('revision', PARAM_ALPHANUM));
        } catch (\moodle_exception $exception) {
            if ($exception->errorcode !== 'submissionchanged') {
                throw $exception;
            }
            redirect($returnurl, $exception->getMessage(), null, notification::NOTIFY_WARNING);
        }
        redirect($returnurl, get_string('submissiondeleted', 'mod_photogallery'), null, notification::NOTIFY_SUCCESS);
    }

    $PAGE->set_title(get_string('deletephoto', 'mod_photogallery'));
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('deletephoto', 'mod_photogallery'));

    // Only the preview is loaded here; without one a light placeholder is shown.
    $thumbnail = submission_manager::get_thumbnail($submission, $context, 'grid');
    if (!$thumbnail) {
        echo html_writer::span(
            get_string('thumbnailpending', 'mod_photogallery'),
            'mod-photogallery-placeholder mod-photogallery-confirm-thumbnail mb-3',
            ['aria-hidden' => 'true']
        );
    } else {
        echo html_writer::img(
            moodle_url::make_pluginfile_url(
                $thumbnail->get_contextid(),
                $thumbnail->get_component(),
                $thumbnail->get_filearea(),
                $thumbnail->get_itemid(),
                $thumbnail->get_filepath(),
                $thumbnail->get_filename()
            ),
            '',
            ['class' => 'mod-photogallery-confirm-thumbnail mb-3']
        );
    }

    $confirmurl = new moodle_url($PAGE->url, [
        'action' => 'delete',
        'confirm' => 1,
        'returnto' => $returnto,
        'revision' => submission_manager::get_revision($submission, $context),
        'sesskey' => sesskey(),
    ]);
    echo $OUTPUT->confirm(
        get_string('deletephotoconfirm', 'mod_photogallery'),
        new single_button($confirmurl, get_string('delete'), 'post', single_button::BUTTON_DANGER),
        $returnurl
    );
    echo $OUTPUT->footer();
    exit;
}

$isnew = $submission === null;
if ($isnew) {
    require_capability('mod/photogallery:submit', $context);
    if (empty($gallery->allowsubmissions)) {
        redirect($viewurl, get_string('submissionsdisabled', 'mod_photogallery'), null, notification::NOTIFY_ERROR);
    }
    if (submission_manager::needs_group_to_submit($cminfo, (int) $USER->id)) {
        redirect($viewurl, get_string('nogroupforsubmission', 'mod_photogallery'), null, notification::NOTIFY_ERROR);
    }
    if (!submission_manager::can_submit($gallery, $context, (int) $USER->id)) {
        redirect($viewurl, get_string('submissionlimitreached', 'mod_photogallery'), null, notification::NOTIFY_ERROR);
    }
} else if (!submission_manager::can_edit($gallery, $submission, $context, (int) $USER->id)) {
    throw new \core\exception\required_capability_exception($context, 'mod/photogallery:submit', 'nopermissions', '');
}

$fileoptions = submission_manager::get_file_options($course);
$groups = [];
if ($isnew) {
    foreach (submission_manager::get_submitter_groups($cminfo, (int) $USER->id) as $group) {
        $groups[(int) $group->id] = format_string($group->name, true, ['context' => $context]);
    }
}

$form = new \mod_photogallery\form\submission($pageurl, [
    'gallery' => $gallery,
    'fileoptions' => $fileoptions,
    'groups' => $groups,
    'isnew' => $isnew,
    'returned' => !$isnew && (int) $submission->status === submission_manager::STATUS_RETURNED,
    'count' => submission_manager::count_for_user((int) $gallery->id, (int) $USER->id),
]);

if ($form->is_cancelled()) {
    redirect($viewurl);
}

if ($data = $form->get_data()) {
    try {
        if ($isnew) {
            $groupid = count($groups) > 1
                ? (int) $data->groupid
                : (int) submission_manager::get_default_group($cminfo, (int) $USER->id);
            $saved = submission_manager::create(
                $gallery,
                $cminfo,
                (int) $USER->id,
                $groupid,
                (int) $data->photo,
                (string) $data->caption,
                (string) $data->alttext
            );
        } else {
            $saved = submission_manager::update(
                $gallery,
                $cminfo,
                $submission,
                (int) $data->photo,
                (string) $data->caption,
                (string) $data->alttext
            );
        }
    } catch (\moodle_exception $exception) {
        redirect($PAGE->url, $exception->getMessage(), null, notification::NOTIFY_ERROR);
    }

    $pending = (int) $saved->status === submission_manager::STATUS_PENDING;
    $message = match (true) {
        $isnew && $pending => 'submissionpending',
        $isnew => 'submissioncreated',
        $pending => 'submissionupdatedpending',
        default => 'submissionupdated',
    };
    redirect($viewurl, get_string($message, 'mod_photogallery'), null, notification::NOTIFY_SUCCESS);
}

$draftitemid = file_get_submitted_draft_itemid('photo');
file_prepare_draft_area(
    $draftitemid,
    $context->id,
    'mod_photogallery',
    submission_manager::FILEAREA,
    $isnew ? 0 : (int) $submission->id,
    $fileoptions
);

$defaults = [
    'id' => $cm->id,
    'submissionid' => $isnew ? 0 : (int) $submission->id,
    'photo' => $draftitemid,
    'caption' => $isnew ? '' : (string) $submission->caption,
    'alttext' => $isnew ? '' : (string) $submission->alttext,
];
if ($isnew && count($groups) > 1) {
    $defaults['groupid'] = (int) submission_manager::get_default_group($cminfo, (int) $USER->id);
}
$form->set_data($defaults);

$title = get_string($isnew ? 'submitphoto' : 'editphoto', 'mod_photogallery');
$PAGE->set_title($title . moodle_page::TITLE_SEPARATOR . format_string($gallery->name, true, ['context' => $context]));
$PAGE->navbar->add($title);

echo $OUTPUT->header();
echo html_writer::start_div('mod-photogallery-submit');
echo $OUTPUT->heading($title);
if (!$isnew && (int) $submission->status === submission_manager::STATUS_RETURNED) {
    // Show what the teacher asked for right above the form.
    $feedback = \mod_photogallery\output\text_formatter::plain((string) $submission->feedback, $context);
    echo $OUTPUT->notification(
        html_writer::tag('strong', get_string('feedbackfromteacher', 'mod_photogallery'))
        . html_writer::tag('p', nl2br(s($feedback)), ['class' => 'mb-0']),
        notification::NOTIFY_WARNING,
        false
    );
}
$form->display();
echo html_writer::end_div();
echo $OUTPUT->footer();
