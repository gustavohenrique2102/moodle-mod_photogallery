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
use core_external\external_api;
use mod_photogallery\external\set_image_order;
use mod_photogallery\local\metadata_manager;
use mod_photogallery\output\order;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/photogallery/lib.php');

/**
 * Tests for reordering photographs by dragging.
 *
 * @package   mod_photogallery
 * @category  test
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_photogallery\local\metadata_manager
 * @covers    \mod_photogallery\external\set_image_order
 * @covers    \mod_photogallery\output\order
 */
#[\PHPUnit\Framework\Attributes\Group('mod_photogallery')]
#[\PHPUnit\Framework\Attributes\CoversClass(metadata_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(set_image_order::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(order::class)]
final class order_test extends \advanced_testcase {
    /**
     * A new order changes the display order, and saving it again changes nothing.
     */
    public function test_set_order(): void {
        [$gallery, $context] = $this->create_gallery(['a.png', 'b.png', 'c.png']);
        $ids = $this->ids_in_display_order($gallery, $context);

        $this->assertTrue(metadata_manager::set_order((int) $gallery->id, $context, array_reverse($ids)));
        $this->assertSame(array_reverse($ids), $this->ids_in_display_order($gallery, $context));
        $this->assertSame(
            ['c.png', 'b.png', 'a.png'],
            array_map(
                static fn(\stored_file $file): string => $file->get_filename(),
                array_values(photogallery_get_display_images($context, (int) $gallery->id))
            )
        );

        $this->assertFalse(metadata_manager::set_order((int) $gallery->id, $context, array_reverse($ids)));
    }

    /**
     * The cover stays first and is not part of the list.
     */
    public function test_cover_stays_first(): void {
        [$gallery, $context] = $this->create_gallery(['a.png', 'b.png'], 'cover.png');
        $ids = $this->ids_in_display_order($gallery, $context);
        $this->assertCount(2, $ids);

        metadata_manager::set_order((int) $gallery->id, $context, array_reverse($ids));

        $files = array_values(photogallery_get_display_images($context, (int) $gallery->id));
        $this->assertSame('cover', $files[0]->get_filearea());
        $this->assertSame(['cover.png', 'b.png', 'a.png'], array_map(
            static fn(\stored_file $file): string => $file->get_filename(),
            $files
        ));
    }

    /**
     * A list that is not exactly the current photographs is refused.
     *
     * @param string $case How the list is wrong.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_order_provider')]
    public function test_invalid_order_is_refused(string $case): void {
        [$gallery, $context] = $this->create_gallery(['a.png', 'b.png', 'c.png']);
        $ids = $this->ids_in_display_order($gallery, $context);
        $list = match ($case) {
            'missing' => array_slice($ids, 0, 2),
            'duplicate' => [$ids[0], $ids[0], $ids[1]],
            'foreign' => [$ids[0], $ids[1], 999999],
        };

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('metadataconflict', 'mod_photogallery'));
        metadata_manager::set_order((int) $gallery->id, $context, $list);
    }

    /**
     * Wrong lists for the order.
     *
     * @return array
     */
    public static function invalid_order_provider(): array {
        return [
            'missing' => ['missing'],
            'duplicate' => ['duplicate'],
            'foreign' => ['foreign'],
        ];
    }

    /**
     * The web service saves the order for managers only.
     */
    public function test_web_service(): void {
        [$gallery, $context, $course] = $this->create_gallery(['a.png', 'b.png']);
        $ids = $this->ids_in_display_order($gallery, $context);

        $result = external_api::clean_returnvalue(
            set_image_order::execute_returns(),
            set_image_order::execute((int) $gallery->cmid, array_reverse($ids))
        );
        $this->assertTrue($result['changed']);
        $this->assertSame(array_reverse($ids), $this->ids_in_display_order($gallery, $context));

        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $this->expectException(\required_capability_exception::class);
        set_image_order::execute((int) $gallery->cmid, $ids);
    }

    /**
     * The Order page lists movable photographs with their positions.
     */
    public function test_order_output(): void {
        global $PAGE;

        [$gallery, $context] = $this->create_gallery(['a.png', 'b.png'], 'cover.png');
        $metadata = metadata_manager::get_by_pathnamehash((int) $gallery->id);
        $files = photogallery_get_display_images($context, (int) $gallery->id, $metadata);

        $data = (new order($files, $context, 'Trip', $metadata))->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data->hascover);
        $this->assertSame(1, $data->offset);
        $this->assertTrue($data->canreorder);
        $this->assertSame([2, 3], array_map(static fn($item): int => $item->position, $data->items));
        $this->assertSame(['a.png', 'b.png'], array_map(static fn($item): string => $item->label, $data->items));
        $this->assertSame(get_string('movephoto', 'mod_photogallery', 'a.png'), $data->items[0]->movelabel);
    }

    /**
     * Returns the movable metadata IDs in display order.
     *
     * @param \stdClass $gallery Gallery instance.
     * @param context_module $context Activity context.
     * @return int[]
     */
    private function ids_in_display_order(\stdClass $gallery, context_module $context): array {
        $metadata = metadata_manager::get_by_pathnamehash((int) $gallery->id);
        $ids = [];
        foreach (photogallery_get_display_images($context, (int) $gallery->id, $metadata) as $file) {
            if ($file->get_filearea() === 'images') {
                $ids[] = (int) $metadata[$file->get_pathnamehash()]->id;
            }
        }

        return $ids;
    }

    /**
     * Creates a gallery with photographs and an optional cover.
     *
     * @param string[] $filenames Photograph file names.
     * @param string|null $cover Cover file name.
     * @return array Gallery instance, context and course.
     */
    private function create_gallery(array $filenames, ?string $cover = null): array {
        $this->resetAfterTest();
        $this->setAdminUser();
        // Loads the plugin generator, which provides the sample images.
        $this->getDataGenerator()->get_plugin_generator('mod_photogallery');

        $course = $this->getDataGenerator()->create_course();
        $gallery = $this->getDataGenerator()->create_module('photogallery', [
            'course' => $course->id,
            'images' => $this->draft($filenames),
            'coverimage' => $cover === null ? 0 : $this->draft([$cover]),
        ]);
        $context = context_module::instance($gallery->cmid);
        metadata_manager::reconcile_files((int) $gallery->id, $context, true);

        return [$gallery, $context, $course];
    }

    /**
     * Creates a draft area with PNG files.
     *
     * @param string[] $filenames File names.
     * @return int Draft item ID.
     */
    private function draft(array $filenames): int {
        global $USER;

        $draftitemid = file_get_unused_draft_itemid();
        foreach ($filenames as $index => $filename) {
            get_file_storage()->create_file_from_string([
                'contextid' => \core\context\user::instance($USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftitemid,
                'filepath' => '/',
                'filename' => $filename,
            ], \mod_photogallery_generator::sample_png(16 + $index, 12 + strlen($filename)));
        }

        return $draftitemid;
    }
}
