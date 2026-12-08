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

namespace mod_photogallery\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_photogallery\local\submission_manager;

/**
 * Privacy API tests: export and deletion of student photos.
 *
 * @package   mod_photogallery
 * @category  test
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_photogallery\privacy\provider
 */
#[\PHPUnit\Framework\Attributes\Group('mod_photogallery')]
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass First gallery. */
    private \stdClass $gallery;

    /** @var \context Context of the first gallery. */
    private \context $context;

    /** @var \stdClass Student with photos in both galleries. */
    private \stdClass $ana;

    /** @var \stdClass Second student. */
    private \stdClass $bruno;

    /** @var \stdClass Ana's photo in the first gallery. */
    private \stdClass $anaphoto;

    /** @var \stdClass Bruno's photo in the first gallery. */
    private \stdClass $brunophoto;

    /** @var \context Context of the second gallery. */
    private \context $othercontext;

    /**
     * Two galleries; Ana has photos in both, Bruno only in the first.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $plugin = $generator->get_plugin_generator('mod_photogallery');
        $this->course = $generator->create_course();
        $this->gallery = $generator->create_module('photogallery', ['course' => $this->course->id, 'allowsubmissions' => 1]);
        $other = $generator->create_module('photogallery', ['course' => $this->course->id, 'allowsubmissions' => 1]);
        $this->context = \core\context\module::instance($this->gallery->cmid);
        $this->othercontext = \core\context\module::instance($other->cmid);
        $this->ana = $generator->create_and_enrol($this->course, 'student');
        $this->bruno = $generator->create_and_enrol($this->course, 'student');

        $this->anaphoto = $plugin->create_submission([
            'photogalleryid' => $this->gallery->id,
            'userid' => $this->ana->id,
            'caption' => 'Ana at the beach',
        ]);
        $this->brunophoto = $plugin->create_submission(['photogalleryid' => $this->gallery->id, 'userid' => $this->bruno->id]);
        $plugin->create_submission(['photogalleryid' => $other->id, 'userid' => $this->ana->id]);
    }

    /**
     * Only galleries with photos of the user are reported.
     */
    public function test_get_contexts_for_userid(): void {
        $ids = provider::get_contexts_for_userid((int) $this->ana->id)->get_contextids();
        sort($ids);
        $expected = [$this->context->id, $this->othercontext->id];
        sort($expected);
        $this->assertSame(array_map('intval', $expected), array_map('intval', $ids));

        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->assertEmpty(provider::get_contexts_for_userid((int) $teacher->id)->get_contextids());
    }

    /**
     * Both authors are found in the first gallery.
     */
    public function test_get_users_in_context(): void {
        $userlist = new userlist($this->context, 'mod_photogallery');
        provider::get_users_in_context($userlist);
        $ids = $userlist->get_userids();
        sort($ids);

        $this->assertSame([(int) $this->ana->id, (int) $this->bruno->id], array_map('intval', $ids));
    }

    /**
     * The text, status and the photo file are exported.
     */
    public function test_export_user_data(): void {
        $this->export_context_data_for_user((int) $this->ana->id, $this->context, 'mod_photogallery');

        $writer = writer::with_context($this->context);
        $subcontext = [get_string('privacy:submissionspath', 'mod_photogallery'), $this->anaphoto->id];
        $data = $writer->get_data($subcontext);

        $this->assertSame('Ana at the beach', $data->caption);
        $this->assertSame(get_string('privacy:statuspublished', 'mod_photogallery'), $data->status);
        $this->assertNotEmpty($writer->get_files($subcontext));
    }

    /**
     * The teacher comment on a returned photo is part of the author's data.
     */
    public function test_export_returned_photo(): void {
        $cm = get_fast_modinfo($this->context->get_course_context()->instanceid)->get_cm($this->context->instanceid);
        submission_manager::return_to_author($this->anaphoto, $cm, 'Please crop it.');

        $this->export_context_data_for_user((int) $this->ana->id, $this->context, 'mod_photogallery');
        $subcontext = [get_string('privacy:submissionspath', 'mod_photogallery'), $this->anaphoto->id];
        $data = writer::with_context($this->context)->get_data($subcontext);

        $this->assertSame('Please crop it.', $data->feedback);
        $this->assertSame(get_string('privacy:statusreturned', 'mod_photogallery'), $data->status);
    }

    /**
     * Deleting one user removes only their photos and files.
     */
    public function test_delete_data_for_user(): void {
        $contextlist = new approved_contextlist($this->ana, 'mod_photogallery', [$this->context->id]);

        provider::delete_data_for_user($contextlist);

        $this->assert_deleted($this->anaphoto);
        $this->assert_kept($this->brunophoto);
        $this->assertCount(1, provider::get_contexts_for_userid((int) $this->ana->id)->get_contextids());
    }

    /**
     * Deleting a list of users removes their photos and files.
     */
    public function test_delete_data_for_users(): void {
        $userlist = new approved_userlist($this->context, 'mod_photogallery', [$this->bruno->id]);

        provider::delete_data_for_users($userlist);

        $this->assert_deleted($this->brunophoto);
        $this->assert_kept($this->anaphoto);
    }

    /**
     * Deleting a whole gallery removes every student photo there only.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;

        provider::delete_data_for_all_users_in_context($this->context);

        $this->assert_deleted($this->anaphoto);
        $this->assert_deleted($this->brunophoto);
        $this->assertSame(1, $DB->count_records('photogallery_submission'));

        // The course mosaic still renders without the deleted photos.
        $cm = get_fast_modinfo($this->course)->get_cm($this->gallery->cmid);
        photogallery_cm_info_view($cm);
        $this->assertIsString($cm->content);
    }

    /**
     * Asserts a photo and its files are gone.
     *
     * @param \stdClass $submission Submission.
     */
    private function assert_deleted(\stdClass $submission): void {
        global $DB;

        $this->assertFalse($DB->record_exists('photogallery_submission', ['id' => $submission->id]));
        $fs = get_file_storage();
        foreach ([submission_manager::FILEAREA, submission_manager::THUMBS_FILEAREA] as $area) {
            $this->assertTrue($fs->is_area_empty($this->context->id, 'mod_photogallery', $area, $submission->id, false));
        }
    }

    /**
     * Asserts a photo and its file remain.
     *
     * @param \stdClass $submission Submission.
     */
    private function assert_kept(\stdClass $submission): void {
        global $DB;

        $this->assertTrue($DB->record_exists('photogallery_submission', ['id' => $submission->id]));
        $this->assertNotNull(submission_manager::get_file($submission, $this->context));
    }
}
