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

namespace mod_photogallery\backup;

use mod_photogallery\local\image_validator;
use mod_photogallery\local\submission_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Backup and restore of student photos.
 *
 * @package   mod_photogallery
 * @category  test
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \backup_photogallery_activity_structure_step
 * @covers \restore_photogallery_activity_structure_step
 */
#[\PHPUnit\Framework\Attributes\Group('mod_photogallery')]
#[\PHPUnit\Framework\Attributes\Group('backup')]
#[\PHPUnit\Framework\Attributes\CoversClass(\backup_photogallery_activity_structure_step::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_photogallery_activity_structure_step::class)]
final class submission_backup_test extends \advanced_testcase {
    /**
     * With user data, photos, groups and files come back, cleaned and with previews.
     */
    public function test_backup_restore_with_userinfo(): void {
        global $DB;

        [$course, $student, $group] = $this->create_course_with_photo();

        $newcourseid = $this->backup_and_restore($course, true);

        $gallery = $DB->get_record('photogallery', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertSame(1, (int) $gallery->allowsubmissions);
        $this->assertSame(2, (int) $gallery->maxpersubmitter);
        $this->assertSame(1, (int) $gallery->requireapproval);
        $this->assertSame(1, (int) $gallery->completionsubmissions);

        $submission = $DB->get_record('photogallery_submission', ['photogalleryid' => $gallery->id], '*', MUST_EXIST);
        $this->assertSame((int) $student->id, (int) $submission->userid);
        $this->assertSame('Hello class', $submission->caption);
        $this->assertSame(submission_manager::STATUS_RETURNED, (int) $submission->status);
        $this->assertSame('Smile, please.', $submission->feedback);
        $newgroupid = $DB->get_field('groups', 'id', ['courseid' => $newcourseid, 'name' => $group->name]);
        $this->assertSame((int) $newgroupid, (int) $submission->groupid);

        $cm = get_coursemodule_from_instance('photogallery', $gallery->id, $newcourseid);
        $context = \core\context\module::instance($cm->id);
        // The restore only copies the photo; the check and previews come from a background task.
        $this->assertNotNull(submission_manager::get_file($submission, $context));
        $this->assertNull(submission_manager::get_thumbnail($submission, $context, 'grid'));
        // Until then it is left out of lists and counts.
        $cminfo = get_fast_modinfo($newcourseid)->get_cm($cm->id);
        $this->assertSame(0, (int) $submission->mediaready);
        $this->assertSame(0, submission_manager::count_visible($gallery, $cminfo, (int) get_admin()->id));
        ob_start();
        $this->runAdhocTasks(\mod_photogallery\task\process_restored_submissions::class);
        ob_end_clean();

        $file = submission_manager::get_file($submission, $context);
        $this->assertNotNull($file);
        $this->assertTrue(image_validator::is_sanitised($file));
        $this->assertNotNull(submission_manager::get_thumbnail($submission, $context, 'grid'));
        $this->assertSame(1, (int) $DB->get_field('photogallery_submission', 'mediaready', ['id' => $submission->id]));
        $this->assertSame(1, submission_manager::count_visible($gallery, $cminfo, (int) get_admin()->id));
    }

    /**
     * A restored photo that cannot be read is kept hidden and tried again later,
     * not removed, and managers are told it is waiting.
     */
    public function test_unreadable_restored_photo_is_kept_for_later(): void {
        global $DB;

        [$course] = $this->create_course_with_photo();
        $newcourseid = $this->backup_and_restore($course, true);
        $gallery = $DB->get_record('photogallery', ['course' => $newcourseid], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('photogallery', $gallery->id, $newcourseid);
        $context = \core\context\module::instance($cm->id);
        $submission = $DB->get_record('photogallery_submission', ['photogalleryid' => $gallery->id], '*', MUST_EXIST);

        // The stored content goes missing, as with a storage outage.
        $file = submission_manager::get_file($submission, $context);
        $path = get_file_storage()->get_file_system()->get_remote_path_from_storedfile($file);
        $this->assertTrue(unlink($path));

        ob_start();
        @$this->runAdhocTasks(\mod_photogallery\task\process_restored_submissions::class);
        ob_end_clean();

        $this->assertTrue($DB->record_exists('photogallery_submission', ['id' => $submission->id, 'mediaready' => 0]));
        $this->assertNotNull(submission_manager::get_file($submission, $context));
        $this->assertSame(1, photogallery_count_unready_submissions($context));
        $this->assertStringContainsString('1 student photo(s)', photogallery_unpublished_media_notice($context));
        $retry = $DB->get_record_select(
            'task_adhoc',
            'classname = ? AND ' . $DB->sql_like('customdata', '?'),
            ['\\' . \mod_photogallery\task\process_restored_submissions::class, '%"retry":1%']
        );
        $this->assertNotEmpty($retry);
        $this->assertGreaterThan(time(), (int) $retry->nextruntime);
    }

    /**
     * A restored photo that is not a valid image is removed by the background task.
     */
    public function test_invalid_restored_photo_is_removed(): void {
        global $DB;

        [$course] = $this->create_course_with_photo();
        $newcourseid = $this->backup_and_restore($course, true);
        $gallery = $DB->get_record('photogallery', ['course' => $newcourseid], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('photogallery', $gallery->id, $newcourseid);
        $context = \core\context\module::instance($cm->id);
        $submission = $DB->get_record('photogallery_submission', ['photogalleryid' => $gallery->id], '*', MUST_EXIST);

        // Replace the restored photo with something that is not an image.
        $file = submission_manager::get_file($submission, $context);
        $broken = get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_photogallery',
            'filearea' => 'sanitise_staging',
            'itemid' => 1,
            'filepath' => '/',
            'filename' => 'broken.png',
        ], 'not an image');
        $file->replace_file_with($broken);
        $file->set_source(null);

        ob_start();
        $this->runAdhocTasks(\mod_photogallery\task\process_restored_submissions::class);
        ob_end_clean();

        $this->assertFalse($DB->record_exists('photogallery_submission', ['id' => $submission->id]));
        $this->assertNull(submission_manager::get_file($submission, $context));
    }

    /**
     * Without user data no student photo is copied.
     */
    public function test_backup_without_userinfo_has_no_submissions(): void {
        global $DB;

        [$course] = $this->create_course_with_photo();

        $newcourseid = $this->backup_and_restore($course, false);

        $gallery = $DB->get_record('photogallery', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertFalse($DB->record_exists('photogallery_submission', ['photogalleryid' => $gallery->id]));
        $cm = get_coursemodule_from_instance('photogallery', $gallery->id, $newcourseid);
        $this->assertTrue(get_file_storage()->is_area_empty(
            \core\context\module::instance($cm->id)->id,
            'mod_photogallery',
            'submission',
            false
        ));
    }

    /**
     * Creates a course with one returned student photo in a group.
     *
     * @return array{0: \stdClass, 1: \stdClass, 2: \stdClass}
     */
    private function create_course_with_photo(): array {
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $instance = $generator->create_module(
            'photogallery',
            [
                'course' => $course->id,
                'allowsubmissions' => 1,
                'maxpersubmitter' => 2,
                'requireapproval' => 1,
                'completionsubmissions' => 1,
            ],
            ['groupmode' => SEPARATEGROUPS]
        );
        $student = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Class A']);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
        $submission = $generator->get_plugin_generator('mod_photogallery')->create_submission([
            'photogalleryid' => $instance->id,
            'userid' => $student->id,
            'groupid' => $group->id,
            'caption' => 'Hello class',
        ]);
        submission_manager::return_to_author(
            $submission,
            get_fast_modinfo($course)->get_cm($instance->cmid),
            'Smile, please.'
        );

        return [$course, $student, $group];
    }

    /**
     * Backs up a course and restores it into a new course.
     *
     * @param \stdClass $course Course.
     * @param bool $userinfo Whether to include user data.
     * @return int New course ID.
     */
    private function backup_and_restore(\stdClass $course, bool $userinfo): int {
        global $CFG, $USER;

        $CFG->backup_file_logger_level = \backup::LOG_NONE;

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $bc->get_plan()->get_setting('users')->set_value($userinfo);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $newcourseid = \restore_dbops::create_new_course($course->fullname, $course->shortname . '_2', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $rc->get_plan()->get_setting('users')->set_value($userinfo);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        return (int) $newcourseid;
    }
}
