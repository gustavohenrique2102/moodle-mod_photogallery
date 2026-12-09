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

namespace mod_photogallery;

use core\context\module as context_module;
use core\context\user as context_user;
use mod_photogallery\local\image_validator;
use mod_photogallery\local\submission_manager;

/**
 * Tests for the student photo rules.
 *
 * @package   mod_photogallery
 * @category  test
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_photogallery\local\submission_manager
 */
#[\PHPUnit\Framework\Attributes\Group('mod_photogallery')]
#[\PHPUnit\Framework\Attributes\CoversClass(submission_manager::class)]
final class submission_manager_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \mod_photogallery_generator Plugin generator. */
    private \mod_photogallery_generator $generator;

    /**
     * Prepares a course for every test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_photogallery');
    }

    /**
     * Without approval, a new photo is published at once.
     */
    public function test_create_published_without_approval(): void {
        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 0]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $submission = $this->generator->create_submission([
            'photogalleryid' => $gallery->id,
            'userid' => $student->id,
            'caption' => 'Me at school',
        ]);

        $this->assertSame(submission_manager::STATUS_PUBLISHED, (int) $submission->status);
        $this->assertSame('Me at school', $submission->caption);
        $this->assertNotNull(submission_manager::get_file($submission, $cm->context));
        // The previews are made in the background.
        $this->assertNull(submission_manager::get_thumbnail($submission, $cm->context, 'grid'));
        ob_start();
        $this->runAdhocTasks(\mod_photogallery\task\generate_submission_previews::class);
        ob_end_clean();
        $this->assertNotNull(submission_manager::get_thumbnail($submission, $cm->context, 'grid'));
        $this->assertNotNull(submission_manager::get_thumbnail($submission, $cm->context, 'mosaic'));
    }

    /**
     * Previews asked for an earlier photo are not saved over a newer one.
     */
    public function test_previews_follow_the_current_photo(): void {
        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 0]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submission = $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $student->id]);
        $file = submission_manager::get_file($submission, $cm->context);

        $this->assertFalse(submission_manager::generate_thumbnails_for($cm->context, (int) $submission->id, sha1('old')));
        $this->assertNull(submission_manager::get_thumbnail($submission, $cm->context, 'grid'));
        $this->assertTrue(
            submission_manager::generate_thumbnails_for($cm->context, (int) $submission->id, $file->get_contenthash())
        );
        $this->assertNotNull(submission_manager::get_thumbnail($submission, $cm->context, 'grid'));
    }

    /**
     * A photo still being checked after a restore is left out of lists and counts.
     */
    public function test_unready_photo_is_left_out(): void {
        global $DB;
        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 0]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $ready = $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $student->id]);
        $waiting = $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $other->id]);
        $DB->set_field('photogallery_submission', 'mediaready', 0, ['id' => $waiting->id]);

        $teacherid = (int) get_admin()->id;
        $this->assertSame([(int) $ready->id], array_keys(submission_manager::get_visible($gallery, $cm, $teacherid)));
        $this->assertSame(1, submission_manager::count_visible($gallery, $cm, $teacherid));
        $this->assertSame(1, submission_manager::measure_visible($gallery, $cm, $teacherid)[0]);
        // Nor does it count towards completion yet.
        $this->assertSame(0, submission_manager::count_published_for_user((int) $gallery->id, (int) $other->id));
        $DB->set_field('photogallery_submission', 'mediaready', 1, ['id' => $waiting->id]);
        $this->assertSame(1, submission_manager::count_published_for_user((int) $gallery->id, (int) $other->id));
    }

    /**
     * A restored photo becoming ready asks for the author's completion in the same
     * transaction; if the update does not run at once, the queued task still does it.
     */
    public function test_completion_follows_restored_photo(): void {
        global $CFG, $DB;
        $CFG->enablecompletion = true;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $instance = $this->getDataGenerator()->create_module(
            'photogallery',
            ['course' => $course->id, 'allowsubmissions' => 1, 'requireapproval' => 0, 'completionsubmissions' => 1],
            ['completion' => COMPLETION_TRACKING_AUTOMATIC]
        );
        $cm = get_fast_modinfo($course)->get_cm($instance->cmid);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $submission = $this->generator->create_submission(['photogalleryid' => $instance->id, 'userid' => $student->id]);
        ob_start();
        $this->runAdhocTasks(\mod_photogallery\task\generate_submission_previews::class);
        ob_end_clean();
        $completion = new \completion_info($course);
        $this->assertSame(COMPLETION_COMPLETE, (int) $completion->get_data($cm, false, $student->id)->completionstate);

        // As after a restore: the photo is not checked yet, so it does not count.
        $DB->set_field('photogallery_submission', 'mediaready', 0, ['id' => $submission->id]);
        submission_manager::update_completion($cm, (int) $student->id);
        $this->assertSame(COMPLETION_INCOMPLETE, (int) $completion->get_data($cm, false, $student->id)->completionstate);

        ob_start();
        \mod_photogallery\task\process_restored_submissions::queue((int) $cm->id);
        $this->runAdhocTasks(\mod_photogallery\task\process_restored_submissions::class);
        ob_end_clean();
        // Ready, and the update waits in its own task: a run that stopped here loses nothing.
        $this->assertSame(1, (int) $DB->get_field('photogallery_submission', 'mediaready', ['id' => $submission->id]));
        $this->assertTrue($DB->record_exists('task_adhoc', [
            'classname' => '\\' . \mod_photogallery\task\recalculate_completion::class,
        ]));
        $this->assertSame(COMPLETION_INCOMPLETE, (int) $completion->get_data($cm, false, $student->id)->completionstate);

        ob_start();
        $this->runAdhocTasks(\mod_photogallery\task\recalculate_completion::class);
        ob_end_clean();
        $this->assertSame(COMPLETION_COMPLETE, (int) $completion->get_data($cm, false, $student->id)->completionstate);
    }

    /**
     * Moderation lists come a page at a time, oldest first when asked, and the
     * photos of a page are read with their own query.
     */
    public function test_paged_lists(): void {
        global $DB;
        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 1]);
        $ids = [];
        for ($i = 0; $i < 3; $i++) {
            $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
            $id = (int) $this->generator->create_submission([
                'photogalleryid' => $gallery->id,
                'userid' => $student->id,
            ])->id;
            $DB->set_field('photogallery_submission', 'timecreated', 1000 + $i, ['id' => $id]);
            $ids[] = $id;
        }
        $teacherid = (int) get_admin()->id;
        $pending = submission_manager::STATUS_PENDING;

        $first = submission_manager::get_visible($gallery, $cm, $teacherid, 0, $pending, 0, 2, true);
        $this->assertSame([$ids[0], $ids[1]], array_keys($first));
        $second = submission_manager::get_visible($gallery, $cm, $teacherid, 0, $pending, 2, 2, true);
        $this->assertSame([$ids[2]], array_keys($second));
        $this->assertSame([$ids[1]], array_keys(
            submission_manager::get_visible($gallery, $cm, $teacherid, 0, null, 0, 0, false, [$ids[1]])
        ));

        $files = submission_manager::get_files($cm->context, [$ids[2]]);
        $this->assertSame([$ids[2]], array_keys($files));
        $this->assertSame(
            submission_manager::get_file($second[$ids[2]], $cm->context)->get_id(),
            $files[$ids[2]]->get_id()
        );
    }

    /**
     * With approval, a new photo waits for a moderator.
     */
    public function test_create_pending_with_approval(): void {
        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $submission = $this->generator->create_submission([
            'photogalleryid' => $gallery->id,
            'userid' => $student->id,
        ]);

        $this->assertSame(submission_manager::STATUS_PENDING, (int) $submission->status);

        submission_manager::approve($submission, $cm);
        $this->assertSame(
            submission_manager::STATUS_PUBLISHED,
            (int) $this->reload($submission)->status
        );
    }

    /**
     * Pending and published photos both count towards the limit.
     */
    public function test_limit_is_enforced(): void {
        [$gallery] = $this->create_gallery(['maxpersubmitter' => 2, 'requireapproval' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $record = ['photogalleryid' => $gallery->id, 'userid' => $student->id];

        $this->generator->create_submission($record);
        $this->generator->create_submission($record + ['status' => submission_manager::STATUS_PUBLISHED]);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('submissionlimitreached', 'mod_photogallery'));
        $this->generator->create_submission($record);
    }

    /**
     * Location and camera data are removed before the photo is stored.
     */
    public function test_exif_gps_is_removed(): void {
        [$gallery, $cm] = $this->create_gallery();
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $submission = $this->generator->create_submission([
            'photogalleryid' => $gallery->id,
            'userid' => $student->id,
            'filename' => 'phone.jpg',
            'content' => $this->jpeg_with_gps(),
        ]);

        $file = submission_manager::get_file($submission, $cm->context);
        $this->assertStringNotContainsString('Exif', $file->get_content());
        $this->assertStringNotContainsString('GPSDATA', $file->get_content());
        $this->assertTrue(image_validator::is_sanitised($file));
    }

    /**
     * Changing an approved photo hides it again, both for text and file changes.
     */
    public function test_edit_after_approval_returns_to_pending(): void {
        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submission = $this->generator->create_submission([
            'photogalleryid' => $gallery->id,
            'userid' => $student->id,
            'status' => submission_manager::STATUS_PUBLISHED,
        ]);
        $this->setUser($student);

        $updated = submission_manager::update($gallery, $cm, $submission, null, 'New text', '');
        $this->assertSame(submission_manager::STATUS_PENDING, (int) $updated->status);
        $this->assertSame(1, (int) $updated->approvedonce);

        submission_manager::approve($updated, $cm);
        $oldhash = submission_manager::get_file($submission, $cm->context)->get_contenthash();
        $draft = $this->create_draft(\mod_photogallery_generator::sample_png(20, 20));
        $updated = submission_manager::update($gallery, $cm, $this->reload($submission), $draft, 'New text', '');

        $this->assertSame(submission_manager::STATUS_PENDING, (int) $updated->status);
        $this->assertNotSame($oldhash, submission_manager::get_file($submission, $cm->context)->get_contenthash());
    }

    /**
     * Saving without changes keeps an approved photo visible.
     */
    public function test_unchanged_save_keeps_photo_published(): void {
        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submission = $this->generator->create_submission([
            'photogalleryid' => $gallery->id,
            'userid' => $student->id,
            'caption' => 'Same',
            'status' => submission_manager::STATUS_PUBLISHED,
        ]);
        $this->setUser($student);

        $updated = submission_manager::update($gallery, $cm, $submission, null, 'Same', '');

        $this->assertSame(submission_manager::STATUS_PUBLISHED, (int) $updated->status);
    }

    /**
     * Without approval, edits are published at once.
     */
    public function test_edit_without_approval_stays_published(): void {
        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 0]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submission = $this->generator->create_submission([
            'photogalleryid' => $gallery->id,
            'userid' => $student->id,
        ]);
        $this->setUser($student);

        $updated = submission_manager::update($gallery, $cm, $submission, null, 'Changed', 'A dog');

        $this->assertSame(submission_manager::STATUS_PUBLISHED, (int) $updated->status);
        $this->assertSame('A dog', $updated->alttext);
    }

    /**
     * A student deletes a photo at once, with every file.
     */
    public function test_student_delete_is_immediate(): void {
        global $DB;

        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submission = $this->generator->create_submission([
            'photogalleryid' => $gallery->id,
            'userid' => $student->id,
        ]);
        $this->assertTrue(submission_manager::can_delete($gallery, $submission, $cm->context, (int) $student->id));

        submission_manager::delete($submission, $cm);

        $this->assertFalse($DB->record_exists('photogallery_submission', ['id' => $submission->id]));
        $fs = get_file_storage();
        $this->assertTrue($fs->is_area_empty($cm->context->id, 'mod_photogallery', 'submission', $submission->id));
        $this->assertTrue($fs->is_area_empty($cm->context->id, 'mod_photogallery', 'submissionthumbs', $submission->id));
    }

    /**
     * Turning contributions off blocks students but not moderators.
     */
    public function test_disabled_submissions_block_students_not_moderators(): void {
        global $DB;

        [$gallery, $cm] = $this->create_gallery();
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $submission = $this->generator->create_submission([
            'photogalleryid' => $gallery->id,
            'userid' => $student->id,
        ]);

        $DB->set_field('photogallery', 'allowsubmissions', 0, ['id' => $gallery->id]);
        $gallery->allowsubmissions = 0;

        $this->assertFalse(submission_manager::can_submit($gallery, $cm->context, (int) $student->id));
        $this->assertFalse(submission_manager::can_edit($gallery, $submission, $cm->context, (int) $student->id));
        $this->assertFalse(submission_manager::can_delete($gallery, $submission, $cm->context, (int) $student->id));
        $this->assertTrue(submission_manager::can_delete($gallery, $submission, $cm->context, (int) $teacher->id));
        $this->assertArrayHasKey(
            $submission->id,
            submission_manager::get_visible($gallery, $cm, (int) $student->id)
        );
    }

    /**
     * Students cannot post to a group they do not belong to.
     */
    public function test_group_must_belong_to_student(): void {
        [$gallery] = $this->create_gallery([], SEPARATEGROUPS);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $own = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $other = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $own->id, 'userid' => $student->id]);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('invalidsubmissiongroup', 'mod_photogallery'));
        $this->generator->create_submission([
            'photogalleryid' => $gallery->id,
            'userid' => $student->id,
            'groupid' => $other->id,
        ]);
    }

    /**
     * The active group is the default, and every group of the student is offered.
     */
    public function test_default_group(): void {
        [, $cm] = $this->create_gallery([], SEPARATEGROUPS);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $loner = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $first = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $second = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $first->id, 'userid' => $student->id]);

        $this->setUser($student);
        $this->assertSame((int) $first->id, submission_manager::get_default_group($cm, (int) $student->id));

        $this->getDataGenerator()->create_group_member(['groupid' => $second->id, 'userid' => $student->id]);
        $cm = get_fast_modinfo($this->course)->get_cm($cm->id);
        $this->assertCount(2, submission_manager::get_submitter_groups($cm, (int) $student->id));
        $this->assertContains(
            submission_manager::get_default_group($cm, (int) $student->id),
            [(int) $first->id, (int) $second->id]
        );
        $this->assertSame(0, submission_manager::get_default_group($cm, (int) $loner->id));
    }

    /**
     * Who sees which student photo, for every group mode.
     *
     * @param int $groupmode Activity group mode.
     * @param string $viewer owner, peer, othergroup, teacher (group B, no access to all groups) or editor.
     * @param bool $published Whether the photo is published.
     * @param bool $visible Expected visibility.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('visibility_provider')]
    public function test_visibility_matrix(int $groupmode, string $viewer, bool $published, bool $visible): void {
        [$gallery, $cm] = $this->create_gallery([], $groupmode);
        $users = [
            'owner' => $this->getDataGenerator()->create_and_enrol($this->course, 'student'),
            'peer' => $this->getDataGenerator()->create_and_enrol($this->course, 'student'),
            'othergroup' => $this->getDataGenerator()->create_and_enrol($this->course, 'student'),
            'teacher' => $this->getDataGenerator()->create_and_enrol($this->course, 'teacher'),
            'editor' => $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'),
        ];
        $groupa = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $groupb = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        foreach (['owner' => $groupa, 'peer' => $groupa, 'othergroup' => $groupb, 'teacher' => $groupb] as $key => $group) {
            $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $users[$key]->id]);
        }

        $submission = $this->generator->create_submission([
            'photogalleryid' => $gallery->id,
            'userid' => $users['owner']->id,
            'groupid' => $groupmode == NOGROUPS ? 0 : $groupa->id,
            'status' => $published ? submission_manager::STATUS_PUBLISHED : submission_manager::STATUS_PENDING,
        ]);
        $cm = get_fast_modinfo($this->course)->get_cm($cm->id);
        $viewerid = (int) $users[$viewer]->id;

        $this->assertSame($visible, submission_manager::can_view($submission, $cm, $viewerid));
        $this->assertSame(
            $visible,
            array_key_exists($submission->id, submission_manager::get_visible($gallery, $cm, $viewerid))
        );
    }

    /**
     * Cases for the visibility matrix.
     *
     * @return array
     */
    public static function visibility_provider(): array {
        $cases = [];
        foreach (['nogroups' => NOGROUPS, 'separate' => SEPARATEGROUPS, 'visible' => VISIBLEGROUPS] as $name => $mode) {
            $cases["{$name} owner pending"] = [$mode, 'owner', false, true];
            $cases["{$name} peer pending"] = [$mode, 'peer', false, false];
            // A teacher who cannot access all groups follows separate groups, like everyone.
            $cases["{$name} teacher pending"] = [$mode, 'teacher', false, $mode != SEPARATEGROUPS];
            $cases["{$name} editing teacher pending"] = [$mode, 'editor', false, true];
            $cases["{$name} peer published"] = [$mode, 'peer', true, true];
            $cases["{$name} other group published"] = [$mode, 'othergroup', true, $mode != SEPARATEGROUPS];
        }

        return $cases;
    }

    /**
     * The group filter narrows the list.
     */
    public function test_group_filter(): void {
        [$gallery, $cm] = $this->create_gallery([], VISIBLEGROUPS);
        $groupa = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $groupb = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $ids = [];
        foreach ([$groupa, $groupb] as $group) {
            $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
            $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
            $ids[] = $this->generator->create_submission([
                'photogalleryid' => $gallery->id,
                'userid' => $student->id,
                'groupid' => $group->id,
            ])->id;
        }
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $cm = get_fast_modinfo($this->course)->get_cm($cm->id);

        $this->assertCount(2, submission_manager::get_visible($gallery, $cm, (int) $teacher->id));
        $this->assertSame(
            [$ids[1]],
            array_keys(submission_manager::get_visible($gallery, $cm, (int) $teacher->id, (int) $groupb->id))
        );
    }

    /**
     * Every change is logged.
     */
    public function test_events_are_triggered(): void {
        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $sink = $this->redirectEvents();

        $submission = $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $student->id]);
        submission_manager::approve($submission, $cm);
        $this->setUser($student);
        $submission = submission_manager::update($gallery, $cm, $this->reload($submission), null, 'Other', '');
        submission_manager::delete($submission, $cm);

        $names = array_map(static fn($event) => $event::class, $sink->get_events());
        $sink->close();

        $this->assertContains(event\submission_created::class, $names);
        $this->assertContains(event\submission_approved::class, $names);
        $this->assertContains(event\submission_updated::class, $names);
        $this->assertContains(event\submission_deleted::class, $names);
    }

    /**
     * Creates a gallery accepting student photos.
     *
     * @param array $settings Gallery settings.
     * @param int $groupmode Group mode.
     * @return array{0: \stdClass, 1: \cm_info}
     */
    private function create_gallery(array $settings = [], int $groupmode = NOGROUPS): array {
        global $DB;

        $instance = $this->getDataGenerator()->create_module(
            'photogallery',
            $settings + ['course' => $this->course->id, 'allowsubmissions' => 1, 'maxpersubmitter' => 3],
            ['groupmode' => $groupmode]
        );
        $gallery = $DB->get_record('photogallery', ['id' => $instance->id], '*', MUST_EXIST);

        return [$gallery, get_fast_modinfo($this->course)->get_cm($instance->cmid)];
    }

    /**
     * Reloads a submission.
     *
     * @param \stdClass $submission Submission record.
     * @return \stdClass
     */
    private function reload(\stdClass $submission): \stdClass {
        global $DB;

        return $DB->get_record('photogallery_submission', ['id' => $submission->id], '*', MUST_EXIST);
    }

    /**
     * Creates a draft area with one image for the current user.
     *
     * @param string $content Image bytes.
     * @return int Draft item ID.
     */
    private function create_draft(string $content): int {
        global $USER;

        $draftitemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftitemid,
            'filepath' => '/',
            'filename' => 'new.png',
            'userid' => $USER->id,
        ], $content);

        return $draftitemid;
    }

    /**
     * Returns a JPEG with an EXIF segment carrying a fake GPS marker.
     *
     * @return string
     */
    private function jpeg_with_gps(): string {
        $image = imagecreatetruecolor(16, 12);
        ob_start();
        imagejpeg($image);
        $jpeg = ob_get_clean();

        $tiff = "MM\x00\x2A\x00\x00\x00\x08\x00\x00\x00\x00\x00\x00GPSDATA";
        $app1 = "Exif\x00\x00" . $tiff;

        return "\xFF\xD8\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2);
    }
}
