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

use mod_photogallery\external\get_photos;
use mod_photogallery\local\collection;
use mod_photogallery\local\submission_manager;

/**
 * Tests for reading the gallery a page at a time.
 *
 * @package   mod_photogallery
 * @category  test
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_photogallery\local\collection
 * @covers    \mod_photogallery\external\get_photos
 */
#[\PHPUnit\Framework\Attributes\Group('mod_photogallery')]
#[\PHPUnit\Framework\Attributes\CoversClass(collection::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(get_photos::class)]
final class collection_test extends \advanced_testcase {
    /**
     * Pages put together give the whole collection, teacher photos first.
     */
    public function test_pages_cover_the_whole_collection(): void {
        global $PAGE;
        [$gallery, $cm, $course] = $this->create_gallery(3, 4);
        $admin = (int) get_admin()->id;

        $photos = new collection($gallery, $cm, $admin);
        $this->assertSame(3, $photos->count_teacher());
        $this->assertSame(4, $photos->count_students());
        $this->assertSame(7, $photos->count());

        $seen = [];
        for ($offset = 0; $offset < 7; $offset += 2) {
            foreach ($photos->get_items($offset, 2, $PAGE->get_renderer('core')) as $item) {
                $seen[$item->index] = $item->isstudent;
            }
        }
        ksort($seen);
        $this->assertSame([0, 1, 2, 3, 4, 5, 6], array_keys($seen));
        $this->assertSame([false, false, false, true, true, true, true], array_values($seen));

        $students = new collection($gallery, $cm, $admin, collection::SCOPE_GALLERY, 'students');
        $this->assertSame(4, $students->count());
        $this->assertSame(0, $students->get_items(0, 1, $PAGE->get_renderer('core'))[0]->index);
    }

    /**
     * The course mosaic only counts published student photos.
     */
    public function test_mosaic_scope_counts_published_only(): void {
        [$gallery, $cm, $course] = $this->create_gallery(1, 2, ['requireapproval' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->assertSame(1, (new collection($gallery, $cm, (int) $student->id, collection::SCOPE_MOSAIC))->count());
        $this->assertSame(3, (new collection($gallery, $cm, (int) get_admin()->id))->count());
    }

    /**
     * The web service returns a page with the same rules as the gallery page.
     */
    public function test_web_service_page(): void {
        [$gallery, $cm, $course] = $this->create_gallery(2, 3, ['requireapproval' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $result = get_photos::execute($cm->id, 'gallery', 'all', 0, 1, 10);
        $result = \core_external\external_api::clean_returnvalue(get_photos::execute_returns(), $result);
        // Pending photos of other students are not counted.
        $this->assertSame(2, $result['total']);
        $this->assertCount(1, $result['photos']);
        $this->assertSame(1, $result['photos'][0]['index']);

        $other = $this->getDataGenerator()->create_user();
        $this->setUser($other);
        $this->expectException(\require_login_exception::class);
        get_photos::execute($cm->id);
    }

    /**
     * Creates a gallery with teacher and student photos.
     *
     * @param int $teacherphotos Number of teacher photos.
     * @param int $studentphotos Number of student photos.
     * @param array $settings Instance settings.
     * @return array [gallery record, cm_info, course]
     */
    private function create_gallery(int $teacherphotos, int $studentphotos, array $settings = []): array {
        global $DB, $USER;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_photogallery');
        $draftitemid = file_get_unused_draft_itemid();
        for ($i = 1; $i <= $teacherphotos; $i++) {
            get_file_storage()->create_file_from_string([
                'contextid' => \core\context\user::instance($USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftitemid,
                'filepath' => '/',
                'filename' => "t{$i}.png",
            ], \mod_photogallery_generator::sample_png(10 + $i, 10));
        }
        $instance = $this->getDataGenerator()->create_module('photogallery', $settings + [
            'course' => $course->id,
            'allowsubmissions' => 1,
            'maxpersubmitter' => 3,
            'images' => $draftitemid,
        ]);
        for ($i = 1; $i <= $studentphotos; $i++) {
            $author = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $generator->create_submission(['photogalleryid' => $instance->id, 'userid' => $author->id]);
        }
        $gallery = $DB->get_record('photogallery', ['id' => $instance->id], '*', MUST_EXIST);

        return [$gallery, get_fast_modinfo($course)->get_cm($instance->cmid), $course];
    }
}
