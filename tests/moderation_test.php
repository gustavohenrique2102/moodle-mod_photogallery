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
use mod_photogallery\output\manage_nav;
use mod_photogallery\output\moderation;

/**
 * Tests for the moderation queue output.
 *
 * @package   mod_photogallery
 * @category  test
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_photogallery\output\moderation
 * @covers    \mod_photogallery\output\manage_nav
 * @covers    \mod_photogallery\output\item_builder
 */
#[\PHPUnit\Framework\Attributes\Group('mod_photogallery')]
#[\PHPUnit\Framework\Attributes\CoversClass(moderation::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(manage_nav::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(output\item_builder::class)]
final class moderation_test extends \advanced_testcase {
    /**
     * Pending photos are listed with author, flag and actions.
     */
    public function test_moderation_lists_pending_items(): void {
        global $DB, $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('photogallery', [
            'course' => $course->id,
            'allowsubmissions' => 1,
            'requireapproval' => 1,
        ]);
        $gallery = $DB->get_record('photogallery', ['id' => $instance->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student', ['firstname' => 'Ana', 'lastname' => 'Lima']);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $submission = $this->getDataGenerator()->get_plugin_generator('mod_photogallery')->create_submission([
            'photogalleryid' => $gallery->id,
            'userid' => $student->id,
            'caption' => 'Tom & Jerry',
        ]);
        $DB->set_field('photogallery_submission', 'approvedonce', 1, ['id' => $submission->id]);
        $submission->approvedonce = 1;

        $this->setUser($teacher);
        $cm = get_fast_modinfo($course)->get_cm($instance->cmid);
        $output = $PAGE->get_renderer('core');
        $renderable = new moderation(
            $gallery,
            $cm->context,
            [$submission->id => $submission],
            'pending',
            ['pending' => 1, 'published' => 0, 'returned' => 0]
        );
        $data = $renderable->export_for_template($output);

        $this->assertTrue($data->ispending);
        $this->assertCount(1, $data->items);
        $this->assertSame('Ana Lima', $data->items[0]->authorname);
        $this->assertSame('Tom & Jerry', $data->items[0]->caption);
        $this->assertTrue($data->items[0]->edited);
        $this->assertTrue($data->items[0]->candelete);
        $this->assertFalse($data->items[0]->canedit);
        $this->assertStringContainsString('returnto=moderate', $data->items[0]->deleteurl);
        $this->assertStringContainsString('/submission/' . $submission->id . '/', $data->items[0]->url);

        $html = $output->render($renderable);
        $this->assertStringContainsString('Tom &amp; Jerry', $html);
        $this->assertStringContainsString('name="approve" value="' . $submission->id . '"', $html);

        // A non-editing teacher only sees the class tab, so no tabs are shown.
        $this->assertSame('', manage_nav::render($cm, 'moderate'));
        $this->setAdminUser();
        $this->assertStringContainsString(get_string('pendingcount', 'mod_photogallery', 1), manage_nav::render($cm, 'moderate'));

        $this->assertSame(submission_manager::STATUS_PENDING, (int) $submission->status);
    }

    /**
     * Returned photos show the comment, can be approved and are not returned twice.
     */
    public function test_returned_tab(): void {
        global $DB, $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('photogallery', [
            'course' => $course->id,
            'allowsubmissions' => 1,
            'requireapproval' => 1,
        ]);
        $gallery = $DB->get_record('photogallery', ['id' => $instance->id]);
        $cm = get_fast_modinfo($course)->get_cm($instance->cmid);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $submission = $this->getDataGenerator()->get_plugin_generator('mod_photogallery')->create_submission([
            'photogalleryid' => $gallery->id,
            'userid' => $student->id,
        ]);
        submission_manager::return_to_author($submission, $cm, "Too dark.\nTry outside.");
        $submission = $DB->get_record('photogallery_submission', ['id' => $submission->id]);

        $output = $PAGE->get_renderer('core');
        $renderable = new moderation(
            $gallery,
            $cm->context,
            [$submission->id => $submission],
            'returned',
            ['pending' => 0, 'published' => 0, 'returned' => 1]
        );
        $data = $renderable->export_for_template($output);

        $this->assertTrue($data->isreturned);
        $this->assertTrue($data->canapprove);
        $this->assertFalse($data->canreturn);
        $this->assertCount(3, $data->tabs);
        $this->assertTrue($data->tabs[2]->current);
        $this->assertTrue($data->items[0]->returned);
        $this->assertSame("Too dark.\nTry outside.", $data->items[0]->feedback);

        $html = $output->render($renderable);
        $this->assertStringContainsString('name="approve" value="' . $submission->id . '"', $html);
        $this->assertStringNotContainsString('name="return"', $html);

        // Without returned photos the tab is hidden, and the return panel is offered.
        $pending = new moderation($gallery, $cm->context, [], 'pending', ['pending' => 0, 'published' => 0, 'returned' => 0]);
        $this->assertCount(2, $pending->export_for_template($output)->tabs);
    }
}
