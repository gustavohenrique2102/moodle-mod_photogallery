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

use mod_photogallery\local\submission_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/photogallery/lib.php');

/**
 * Tests that student photo files are only served to allowed users.
 *
 * @package   mod_photogallery
 * @category  test
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    ::photogallery_can_serve_submission_file
 * @covers    ::photogallery_pluginfile
 */
#[\PHPUnit\Framework\Attributes\Group('mod_photogallery')]
#[\PHPUnit\Framework\Attributes\CoversFunction('photogallery_can_serve_submission_file')]
#[\PHPUnit\Framework\Attributes\CoversFunction('photogallery_pluginfile')]
final class pluginfile_test extends \advanced_testcase {
    /**
     * Access to the photo and its previews for each kind of visitor.
     *
     * @param string $viewer Who asks for the file.
     * @param bool $published Whether the photo is published.
     * @param bool $allowed Expected answer.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('access_provider')]
    public function test_submission_file_access(string $viewer, bool $published, bool $allowed): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $instance = $generator->create_module(
            'photogallery',
            ['course' => $course->id, 'allowsubmissions' => 1, 'maxpersubmitter' => 1],
            ['groupmode' => SEPARATEGROUPS]
        );
        $groupa = $generator->create_group(['courseid' => $course->id]);
        $groupb = $generator->create_group(['courseid' => $course->id]);
        $users = [
            'owner' => $generator->create_and_enrol($course, 'student'),
            'peer' => $generator->create_and_enrol($course, 'student'),
            'othergroup' => $generator->create_and_enrol($course, 'student'),
            'moderator' => $generator->create_and_enrol($course, 'teacher'),
            'editor' => $generator->create_and_enrol($course, 'editingteacher'),
            'outsider' => $generator->create_user(),
        ];
        foreach (['owner' => $groupa, 'peer' => $groupa, 'othergroup' => $groupb, 'moderator' => $groupb] as $key => $group) {
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $users[$key]->id]);
        }

        $submission = $generator->get_plugin_generator('mod_photogallery')->create_submission([
            'photogalleryid' => $instance->id,
            'userid' => $users['owner']->id,
            'groupid' => $groupa->id,
            'status' => $published ? submission_manager::STATUS_PUBLISHED : submission_manager::STATUS_PENDING,
        ]);
        $cm = get_coursemodule_from_id('photogallery', $instance->cmid);

        $this->setUser($users[$viewer]);

        $this->assertSame($allowed, photogallery_can_serve_submission_file($course, $cm, (int) $submission->id));
        if (!$allowed && $viewer !== 'outsider') {
            $context = \core\context\module::instance($cm->id);
            foreach ([['submission', 'photo.png'], ['submissionthumbs', 'grid', 'preview']] as $path) {
                $area = array_shift($path);
                $this->assertFalse(
                    photogallery_pluginfile($course, $cm, $context, $area, array_merge([$submission->id], $path), false)
                );
            }
        }
    }

    /**
     * Visitors and expected answers.
     *
     * @return array
     */
    public static function access_provider(): array {
        return [
            'owner pending' => ['owner', false, true],
            'peer pending' => ['peer', false, false],
            // The moderator is in the other group and cannot access all groups.
            'moderator other group pending' => ['moderator', false, false],
            'editing teacher pending' => ['editor', false, true],
            'peer published' => ['peer', true, true],
            'other group published' => ['othergroup', true, false],
            'not enrolled published' => ['outsider', true, false],
        ];
    }

    /**
     * An ID from another gallery is never served through this gallery.
     */
    public function test_submission_of_other_gallery_is_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $first = $generator->create_module('photogallery', ['course' => $course->id, 'allowsubmissions' => 1]);
        $second = $generator->create_module('photogallery', ['course' => $course->id, 'allowsubmissions' => 1]);
        $student = $generator->create_and_enrol($course, 'student');
        $submission = $generator->get_plugin_generator('mod_photogallery')->create_submission([
            'photogalleryid' => $first->id,
            'userid' => $student->id,
        ]);

        $this->setUser($student);

        $this->assertTrue(photogallery_can_serve_submission_file(
            $course,
            get_coursemodule_from_id('photogallery', $first->cmid),
            (int) $submission->id
        ));
        $this->assertFalse(photogallery_can_serve_submission_file(
            $course,
            get_coursemodule_from_id('photogallery', $second->cmid),
            (int) $submission->id
        ));
    }
}
