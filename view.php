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
 * Displays the complete photo gallery.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

// Moodle global objects.
global $DB, $OUTPUT, $PAGE, $USER;

// Course module ID received through view.php?id=123.
$id = required_param('id', PARAM_INT);

$cm = get_coursemodule_from_id(
    'photogallery',
    $id,
    0,
    false,
    MUST_EXIST
);

$course = get_course($cm->course);

$photogallery = $DB->get_record(
    'photogallery',
    ['id' => $cm->instance],
    '*',
    MUST_EXIST
);

// Verifies login, course access and activity visibility.
require_course_login($course, true, $cm);

// Obtém o contexto da atividade.
$context = \core\context\module::instance(
    $cm->id,
    MUST_EXIST
);

// Verifica a permissão de visualização.
require_capability(
    'mod/photogallery:view',
    $context,
);

/*
 * Register a valid view and update activity completion.
 *
 * This must run before the page header is printed.
 */
photogallery_view(
    $photogallery,
    $course,
    $cm,
    $context
);

// Page configuration.
$PAGE->set_url(
    new moodle_url(
        '/mod/photogallery/view.php',
        ['id' => $cm->id]
    )
);

$PAGE->set_context($context);

$PAGE->set_title(
    format_string(
        $photogallery->name,
        true,
        ['context' => $context]
    )
);

$PAGE->set_heading(
    format_string(
        $course->fullname,
        true,
        ['context' => \core\context\course::instance($course->id)]
    )
);

$PAGE->requires->js_call_amd(
    'mod_photogallery/lightbox',
    'init',
);

$filter = optional_param('filter', 'all', PARAM_ALPHA);
$cminfo = get_fast_modinfo($course)->get_cm($cm->id);
$renderer = $PAGE->get_renderer('core');

// Teacher photos come first, in the teacher's order, then student photos.
// Only the current page is built; the photo viewer loads the rest when needed.
$groupmenu = groups_print_activity_menu($cminfo, $PAGE->url, true);
$groupfilter = (int) groups_get_activity_group($cminfo, true);
$everything = new \mod_photogallery\local\collection(
    $photogallery,
    $cminfo,
    (int) $USER->id,
    \mod_photogallery\local\collection::SCOPE_GALLERY,
    'all',
    $groupfilter
);
$counts = [
    'all' => $everything->count(),
    'teacher' => $everything->count_teacher(),
    'students' => $everything->count_students(),
];
if ($counts['students'] === 0 || !in_array($filter, \mod_photogallery\output\gallery::FILTERS, true)) {
    $filter = 'all';
}
$photos = $filter === 'all' ? $everything : new \mod_photogallery\local\collection(
    $photogallery,
    $cminfo,
    (int) $USER->id,
    \mod_photogallery\local\collection::SCOPE_GALLERY,
    $filter,
    $groupfilter
);
$perpage = \mod_photogallery\output\gallery::PER_PAGE;
$total = $photos->count();
$page = min(optional_param('page', 0, PARAM_INT), max(0, (int) ceil($total / $perpage) - 1));
$page = max(0, $page);
$pageitems = $photos->get_items($page * $perpage, $perpage, $renderer, 'grid');

$actions = [];
if (has_capability('mod/photogallery:manage', $context)) {
    $actions[] = html_writer::link(
        new moodle_url('/mod/photogallery/editmetadata.php', ['id' => $cm->id]),
        get_string('editmetadata', 'mod_photogallery'),
        ['class' => 'btn btn-outline-secondary']
    );
}
if (
    has_capability('mod/photogallery:moderate', $context)
    && (!empty($photogallery->allowsubmissions) || $counts['students'] > 0)
) {
    $pendingcount = \mod_photogallery\local\submission_manager::count_pending_for_moderator($cminfo, (int) $USER->id);
    $actions[] = html_writer::link(
        new moodle_url('/mod/photogallery/moderate.php', ['id' => $cm->id]),
        get_string('classphotos', 'mod_photogallery')
            . ($pendingcount > 0 ? ' ' . html_writer::span(
                get_string('pendingcount', 'mod_photogallery', $pendingcount),
                'badge rounded-pill bg-primary ms-1'
            ) : ''),
        ['class' => 'btn btn-outline-secondary']
    );
}
if (has_capability('mod/photogallery:downloadall', $context) && $counts['all'] > 0) {
    $actions[] = html_writer::link(
        new moodle_url('/mod/photogallery/download.php', ['id' => $cm->id]),
        get_string('downloadzip', 'mod_photogallery'),
        ['class' => 'btn btn-outline-secondary']
    );
}
if (\mod_photogallery\local\submission_manager::can_submit($photogallery, $context, (int) $USER->id)) {
    $actions[] = html_writer::link(
        new moodle_url('/mod/photogallery/submit.php', ['id' => $cm->id]),
        get_string('submitphoto', 'mod_photogallery'),
        ['class' => 'btn btn-primary']
    );
}

echo $OUTPUT->header();
echo photogallery_unpublished_media_notice($context);
if (has_capability('mod/photogallery:manage', $context) && ($queuedimports = photogallery_count_queued_imports($context))) {
    echo $OUTPUT->notification(
        get_string('importpending', 'mod_photogallery', $queuedimports),
        \core\output\notification::NOTIFY_INFO,
        false
    );
}

if ($actions) {
    echo html_writer::div(implode('', $actions), 'mod-photogallery-actions mod-photogallery-page-actions');
}

if (
    !empty($photogallery->allowsubmissions)
    && has_capability('mod/photogallery:submit', $context)
) {
    echo html_writer::tag(
        'p',
        get_string('submissionlimitinfo', 'mod_photogallery', (object) [
            'count' => \mod_photogallery\local\submission_manager::count_for_user((int) $photogallery->id, (int) $USER->id),
            'max' => (int) $photogallery->maxpersubmitter,
        ]),
        ['class' => 'mod-photogallery-meta']
    );
    if (\mod_photogallery\local\submission_manager::needs_group_to_submit($cminfo, (int) $USER->id)) {
        echo $OUTPUT->notification(
            get_string('nogroupforsubmission', 'mod_photogallery'),
            \core\output\notification::NOTIFY_INFO,
            false
        );
    }
}

echo $groupmenu;

$baseurl = new moodle_url('/mod/photogallery/view.php', ['id' => $cm->id]);
echo $renderer->render(new \mod_photogallery\output\gallery(
    $pageitems,
    $counts,
    $filter,
    $baseurl,
    [
        'cmid' => (int) $cm->id,
        'scope' => \mod_photogallery\local\collection::SCOPE_GALLERY,
        'filter' => $filter,
        'groupid' => $groupfilter,
        'total' => $total,
        'offset' => $page * $perpage,
    ]
));
echo $OUTPUT->paging_bar($total, $page, $perpage, new moodle_url($baseurl, ['filter' => $filter]));

echo $OUTPUT->footer();
