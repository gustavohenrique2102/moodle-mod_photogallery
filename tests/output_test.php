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
use mod_photogallery\output\preview;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/photogallery/lib.php');

/**
 * Tests for the course mosaic and the gallery page output.
 *
 * @package   mod_photogallery
 * @category  test
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_photogallery\output\preview
 * @covers    \mod_photogallery\output\gallery
 * @covers    ::photogallery_cm_info_view
 */
#[\PHPUnit\Framework\Attributes\Group('mod_photogallery')]
#[\PHPUnit\Framework\Attributes\CoversClass(preview::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(output\gallery::class)]
#[\PHPUnit\Framework\Attributes\CoversFunction('photogallery_cm_info_view')]
final class output_test extends \advanced_testcase {
    /**
     * The tile count follows the teacher's choice and the supported layouts.
     *
     * @param int $previewcount Teacher's choice.
     * @param int $total Number of photos.
     * @param int $expected Tiles shown.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('tile_count_provider')]
    public function test_mosaic_tile_count(int $previewcount, int $total, int $expected): void {
        $this->assertSame($expected, preview::tile_count($previewcount, $total));
    }

    /**
     * Choices, photo counts and the expected number of tiles.
     *
     * @return array
     */
    public static function tile_count_provider(): array {
        return [
            'three of many' => [3, 40, 3],
            'four of many' => [4, 40, 4],
            'five of many' => [5, 40, 5],
            'six of many' => [6, 40, 6],
            'eight of many' => [8, 40, 8],
            'nine of many' => [9, 40, 9],
            'twelve of many' => [12, 40, 12],
            'twelve of ten' => [12, 10, 9],
            'twelve of seven' => [12, 7, 6],
            'five of two' => [5, 2, 2],
            'eight of one' => [8, 1, 1],
            'empty' => [6, 0, 0],
        ];
    }

    /**
     * The mosaic mixes teacher and published student photos and shows +N.
     */
    public function test_mosaic_shows_published_student_photos_only(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $instance = $generator->create_module('photogallery', [
            'course' => $course->id,
            'previewcount' => 3,
            'allowsubmissions' => 1,
            'requireapproval' => 1,
            'maxpersubmitter' => 3,
        ]);
        $student = $generator->create_and_enrol($course, 'student', ['firstname' => 'Ana', 'lastname' => 'Lima']);
        $peer = $generator->create_and_enrol($course, 'student');
        $plugin = $generator->get_plugin_generator('mod_photogallery');
        foreach (['First', 'Second', 'Third', 'Fourth'] as $caption) {
            $plugin->create_submission([
                'photogalleryid' => $instance->id,
                'userid' => $student->id,
                'caption' => $caption,
                'status' => $caption === 'Fourth' ? submission_manager::STATUS_PENDING : submission_manager::STATUS_PUBLISHED,
            ]);
            if ($caption === 'Third') {
                $DB->set_field('photogallery', 'maxpersubmitter', 4, ['id' => $instance->id]);
            }
        }
        rebuild_course_cache($course->id, true);

        $this->setUser($peer);
        $cm = get_fast_modinfo($course)->get_cm($instance->cmid);
        $html = $cm->get_formatted_content();

        $this->assertStringContainsString('mod-photogallery-mosaic-n3', $html);
        $this->assertSame(3, substr_count($html, 'mod-photogallery-tile"') + substr_count($html, 'mod-photogallery-tile '));
        $this->assertStringNotContainsString('Fourth', $html);
        $this->assertStringContainsString('Ana Lima', $html);
        $this->assertStringContainsString('submit.php', $html);
        $this->assertStringNotContainsString('mod-photogallery-tile-more', $html);
    }

    /**
     * Tabs filter teacher and student photos; the owner sees their pending photo.
     */
    public function test_gallery_filters_and_own_pending_photo(): void {
        global $DB, $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $instance = $generator->create_module('photogallery', [
            'course' => $course->id,
            'allowsubmissions' => 1,
            'requireapproval' => 1,
        ]);
        $gallery = $DB->get_record('photogallery', ['id' => $instance->id]);
        $owner = $generator->create_and_enrol($course, 'student');
        $peer = $generator->create_and_enrol($course, 'student');
        $generator->get_plugin_generator('mod_photogallery')->create_submission([
            'photogalleryid' => $instance->id,
            'userid' => $owner->id,
            'caption' => 'My pending photo',
        ]);
        $cm = get_fast_modinfo($course)->get_cm($instance->cmid);
        $output = $PAGE->get_renderer('core');
        $baseurl = new \moodle_url('/mod/photogallery/view.php', ['id' => $cm->id]);

        $build = function (int $userid, string $filter) use ($gallery, $cm, $output, $baseurl): \stdClass {
            $all = new \mod_photogallery\local\collection($gallery, $cm, $userid);
            $counts = ['all' => $all->count(), 'teacher' => $all->count_teacher(), 'students' => $all->count_students()];
            $photos = new \mod_photogallery\local\collection($gallery, $cm, $userid, 'gallery', $filter);
            $items = $photos->get_items(0, 30, $output);
            return (new output\gallery($items, $counts, $filter, $baseurl))->export_for_template($output);
        };

        $this->setUser($owner);
        $data = $build((int) $owner->id, 'students');
        $this->assertTrue($data->showtabs);
        $this->assertCount(1, $data->images);
        $this->assertTrue($data->images[0]->pending);
        $this->assertTrue($data->images[0]->canedit);
        $this->assertCount(0, $build((int) $owner->id, 'teacher')->images);

        $this->setUser($peer);
        $data = $build((int) $peer->id, 'all');
        $this->assertFalse($data->showtabs);
        $this->assertFalse($data->hasimages);
    }

    /**
     * Students cannot see the submit button when contributions are off.
     */
    public function test_mosaic_shows_submit_button_only_when_allowed(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $instance = $generator->create_module('photogallery', ['course' => $course->id, 'allowsubmissions' => 0]);
        $student = $generator->create_and_enrol($course, 'student');

        $this->setUser($student);
        $html = get_fast_modinfo($course)->get_cm($instance->cmid)->get_formatted_content();

        $this->assertStringNotContainsString('submit.php', $html);
        $this->assertStringContainsString(get_string('noimages', 'mod_photogallery'), $html);
    }
}
