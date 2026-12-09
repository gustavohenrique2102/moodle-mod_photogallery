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

use core\context\user as context_user;
use mod_photogallery\form\submission;
use mod_photogallery\local\submission_manager;

/**
 * Server-side validation of the student photo form.
 *
 * @package   mod_photogallery
 * @category  test
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_photogallery\form\submission
 */
#[\PHPUnit\Framework\Attributes\Group('mod_photogallery')]
#[\PHPUnit\Framework\Attributes\CoversClass(submission::class)]
final class submission_form_test extends \advanced_testcase {
    /**
     * A new submission needs exactly one photo.
     */
    public function test_form_requires_photo_on_create(): void {
        $form = $this->create_form();

        $errors = $form->validation(['caption' => 'Hello', 'photo' => 0], []);
        $this->assertArrayHasKey('photo', $errors);

        $errors = $form->validation(['caption' => 'Hello', 'photo' => $this->create_draft(1)], []);
        $this->assertArrayNotHasKey('photo', $errors);

        $errors = $form->validation(['caption' => 'Hello', 'photo' => $this->create_draft(2)], []);
        $this->assertArrayHasKey('photo', $errors);
    }

    /**
     * The text is required and limited to 500 characters.
     */
    public function test_caption_length_limit(): void {
        $form = $this->create_form();
        $photo = $this->create_draft(1);

        $this->assertArrayHasKey('caption', $form->validation(['caption' => '   ', 'photo' => $photo], []));
        $this->assertArrayHasKey('caption', $form->validation(['caption' => str_repeat('a', 501), 'photo' => $photo], []));
        $this->assertArrayNotHasKey('caption', $form->validation(['caption' => str_repeat('a', 500), 'photo' => $photo], []));
        $this->assertArrayHasKey(
            'alttext',
            $form->validation(['caption' => 'Hi', 'alttext' => str_repeat('a', 256), 'photo' => $photo], [])
        );
        $this->assertArrayHasKey(
            'alttext',
            $form->validation(['caption' => 'Hi', 'alttext' => '  ', 'photo' => $photo], [])
        );
        $this->assertArrayNotHasKey(
            'alttext',
            $form->validation(['caption' => 'Hi', 'alttext' => 'Two students at the lab', 'photo' => $photo], [])
        );
    }

    /**
     * A student in several groups picks one of their own groups.
     */
    public function test_group_choice_required_for_multi_group_user(): void {
        $form = $this->create_form([5 => 'A', 7 => 'B']);
        $photo = $this->create_draft(1);

        $this->assertArrayHasKey('groupid', $form->validation(['caption' => 'Hi', 'photo' => $photo, 'groupid' => 9], []));
        $this->assertArrayNotHasKey('groupid', $form->validation(['caption' => 'Hi', 'photo' => $photo, 'groupid' => 7], []));
    }

    /**
     * Builds the form for a new photo.
     *
     * @param array $groups Groups offered to the student.
     * @return submission
     */
    private function create_form(array $groups = []): submission {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->get_plugin_generator('mod_photogallery');

        return new submission(null, [
            'gallery' => (object) ['maxpersubmitter' => 2, 'requireapproval' => 1],
            'fileoptions' => submission_manager::get_file_options($course),
            'groups' => $groups,
            'isnew' => true,
            'count' => 0,
        ]);
    }

    /**
     * Creates a draft area with some images.
     *
     * @param int $count Number of images.
     * @return int Draft item ID.
     */
    private function create_draft(int $count): int {
        global $USER;

        $draftitemid = file_get_unused_draft_itemid();
        for ($index = 1; $index <= $count; $index++) {
            get_file_storage()->create_file_from_string([
                'contextid' => context_user::instance($USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftitemid,
                'filepath' => '/',
                'filename' => "photo{$index}.png",
                'userid' => $USER->id,
            ], \mod_photogallery_generator::sample_png());
        }

        return $draftitemid;
    }
}
