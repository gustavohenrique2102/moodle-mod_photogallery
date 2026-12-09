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
 * Moderation queue for student photos.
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
$status = optional_param('status', 'pending', PARAM_ALPHA);
$status = in_array($status, ['published', 'returned'], true) ? $status : 'pending';

$cm = get_coursemodule_from_id('photogallery', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
$gallery = $DB->get_record('photogallery', ['id' => $cm->instance], '*', MUST_EXIST);

require_course_login($course, true, $cm);

$context = \core\context\module::instance($cm->id);
require_capability('mod/photogallery:moderate', $context);

$cminfo = get_fast_modinfo($course)->get_cm($cm->id);
$pageurl = new moodle_url('/mod/photogallery/moderate.php', ['id' => $cm->id, 'status' => $status]);

$PAGE->set_url($pageurl);
$PAGE->set_cm($cminfo, $course, $gallery);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context->get_course_context()]));
$PAGE->set_title(
    get_string('classphotos', 'mod_photogallery')
    . moodle_page::TITLE_SEPARATOR
    . format_string($gallery->name, true, ['context' => $context])
);

// Approving only touches photos of this gallery that wait for a decision.
// A returned photo can also be approved as it is.
// Every decision is a POST with the session key and the version the moderator saw:
// a photo changed after the page was shown is left for another look.
$ispost = $_SERVER['REQUEST_METHOD'] === 'POST';
$revisions = $ispost ? optional_param_array('revision', [], PARAM_ALPHANUM) : [];

$approveid = optional_param('approve', 0, PARAM_INT);
$approveall = optional_param('approveall', 0, PARAM_BOOL);
if ($ispost && ($approveid > 0 || $approveall)) {
    require_sesskey();
    $ids = $approveid > 0 ? [$approveid] : optional_param_array('submissionids', [], PARAM_INT);
    $approved = 0;
    $changed = 0;
    foreach ($ids as $submissionid) {
        $submission = $DB->get_record('photogallery_submission', [
            'id' => $submissionid,
            'photogalleryid' => $gallery->id,
        ]);
        if (
            !$submission
            || (int) $submission->status === submission_manager::STATUS_PUBLISHED
            || !submission_manager::can_moderate($submission, $context, (int) $USER->id)
        ) {
            continue;
        }
        try {
            if (submission_manager::approve($submission, $cminfo, (string) ($revisions[$submissionid] ?? ''))) {
                $approved++;
            }
        } catch (moodle_exception $exception) {
            if ($exception->errorcode !== 'submissionchanged') {
                throw $exception;
            }
            $changed++;
        }
    }
    if ($changed > 0) {
        redirect(
            $pageurl,
            get_string('photosapproved', 'mod_photogallery', $approved) . ' '
                . get_string('submissionschangednotapproved', 'mod_photogallery', $changed),
            null,
            notification::NOTIFY_WARNING
        );
    }
    redirect(
        $pageurl,
        get_string('photosapproved', 'mod_photogallery', $approved),
        null,
        notification::NOTIFY_SUCCESS
    );
}

// Returning needs a comment and works on pending or published photos.
$returnid = optional_param('return', 0, PARAM_INT);
if ($ispost && $returnid > 0) {
    require_sesskey();
    $submission = $DB->get_record('photogallery_submission', [
        'id' => $returnid,
        'photogalleryid' => $gallery->id,
    ]);
    if (
        !$submission
        || (int) $submission->status === submission_manager::STATUS_RETURNED
        || !submission_manager::can_moderate($submission, $context, (int) $USER->id)
    ) {
        redirect($pageurl);
    }

    $feedback = (string) (optional_param_array('feedback', [], PARAM_TEXT)[$returnid] ?? '');
    try {
        submission_manager::return_to_author($submission, $cminfo, $feedback, (string) ($revisions[$returnid] ?? ''));
    } catch (moodle_exception $exception) {
        if (!in_array($exception->errorcode, ['feedbackrequired', 'feedbacktoolong', 'submissionchanged'], true)) {
            throw $exception;
        }
        redirect($pageurl, $exception->getMessage(), null, notification::NOTIFY_ERROR);
    }

    redirect(
        $pageurl,
        get_string('photoreturned', 'mod_photogallery'),
        null,
        notification::NOTIFY_SUCCESS
    );
}

$groupmenu = groups_print_activity_menu($cminfo, $pageurl, true);
$groupfilter = (int) groups_get_activity_group($cminfo, true);

$statuses = [
    'pending' => submission_manager::STATUS_PENDING,
    'published' => submission_manager::STATUS_PUBLISHED,
    'returned' => submission_manager::STATUS_RETURNED,
];
$counts = [];
foreach ($statuses as $name => $value) {
    $counts[$name] = submission_manager::count_visible($gallery, $cminfo, (int) $USER->id, $groupfilter, $value);
}

// One page of the chosen list; the queue shows the oldest request first.
$page = max(0, optional_param('page', 0, PARAM_INT));
$perpage = \mod_photogallery\output\moderation::PER_PAGE;
$submissions = submission_manager::get_visible(
    $gallery,
    $cminfo,
    (int) $USER->id,
    $groupfilter,
    $statuses[$status],
    $page * $perpage,
    $perpage,
    $status === 'pending'
);

$renderable = new \mod_photogallery\output\moderation(
    $gallery,
    $context,
    $submissions,
    $status,
    $counts
);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('editmetadata', 'mod_photogallery'));
echo \mod_photogallery\output\manage_nav::render($cminfo, 'moderate');
echo $groupmenu;
echo $OUTPUT->render($renderable);
echo $OUTPUT->paging_bar($counts[$status], $page, $perpage, $pageurl);
echo $OUTPUT->footer();
