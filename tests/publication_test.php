<?php
// This file is part of Moodle - https://moodle.org/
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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/photogallery/lib.php');

use core\context\module as context_module;
use mod_photogallery\local\metadata_manager;
use mod_photogallery\task\sanitize_existing_media;

/**
 * Only sanitised teacher photographs are listed and served.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\Group('mod_photogallery')]
#[\PHPUnit\Framework\Attributes\CoversFunction('photogallery_is_publishable_file')]
#[\PHPUnit\Framework\Attributes\CoversFunction('photogallery_get_display_images')]
#[\PHPUnit\Framework\Attributes\CoversFunction('photogallery_pluginfile')]
#[\PHPUnit\Framework\Attributes\CoversClass(sanitize_existing_media::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(metadata_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_photogallery\output\item_builder::class)]
final class publication_test extends \advanced_testcase {
    /**
     * A restored original stays hidden and unserved until the background task cleans it.
     */
    public function test_unsanitised_photo_is_hidden_until_sanitised(): void {
        global $DB;

        [$gallery, $cm, $context] = $this->create_gallery();
        $raw = $this->add_raw_file($context, 'images', 'restored.png', $this->png(30, 20));

        $this->assertFalse(photogallery_is_publishable_file($raw));
        $this->assertCount(1, photogallery_get_display_images($context, (int) $gallery->id));
        $this->assertSame(1, photogallery_count_unpublished_media($context));
        $this->assertFalse(photogallery_pluginfile(
            get_course($cm->course),
            $cm,
            $context,
            'images',
            [0, 'restored.png'],
            false
        ));
        $this->assertStringContainsString('1 photo(s)', photogallery_unpublished_media_notice($context));

        $this->run_sanitiser((int) $gallery->id);

        $this->assertCount(2, photogallery_get_display_images($context, (int) $gallery->id));
        $this->assertSame(0, photogallery_count_unpublished_media($context));
        $this->assertSame('', photogallery_unpublished_media_notice($context));
        // The task, not a page view, creates the metadata record.
        $this->assertSame(2, $DB->count_records('photogallery_image', ['photogalleryid' => $gallery->id]));
    }

    /**
     * A file the sanitiser rejects is never published.
     */
    public function test_rejected_photo_stays_hidden(): void {
        // The task rolls back its own transaction for the rejected file, which needs a real one.
        $this->preventResetByRollback();
        [$gallery, , $context] = $this->create_gallery();
        $this->add_raw_file($context, 'cover', 'broken.png', 'this is not an image');

        $this->run_sanitiser((int) $gallery->id);

        $images = photogallery_get_display_images($context, (int) $gallery->id);
        $this->assertCount(1, $images);
        $this->assertSame('images', reset($images)->get_filearea());
        $this->assertSame(1, photogallery_count_unpublished_media($context));
    }

    /**
     * Students never see the hidden-media notice.
     */
    public function test_notice_is_only_for_managers(): void {
        [, $cm, $context] = $this->create_gallery();
        $this->add_raw_file($context, 'images', 'restored.png', $this->png(30, 20));
        $student = $this->getDataGenerator()->create_and_enrol(get_course($cm->course), 'student');

        $this->setUser($student);

        $this->assertSame('', photogallery_unpublished_media_notice($context));
    }

    /**
     * Saving the editor creates a record still missing, so the page never writes on GET.
     */
    public function test_save_creates_missing_metadata_record(): void {
        global $DB;

        [$gallery, , $context] = $this->create_gallery();
        $DB->delete_records('photogallery_image', ['photogalleryid' => $gallery->id]);
        $images = array_values(photogallery_get_display_images($context, (int) $gallery->id));
        $revision = metadata_manager::get_revision((int) $gallery->id, $context);

        metadata_manager::save((int) $gallery->id, $context, $images, (object) [
            'pathnamehash_0' => $images[0]->get_pathnamehash(),
            'caption_0' => 'A caption',
            'alttext_0' => 'A description',
            'targetposition_0' => 1,
        ], $revision);

        $record = $DB->get_record('photogallery_image', ['photogalleryid' => $gallery->id], '*', MUST_EXIST);
        $this->assertSame('A caption', $record->caption);
        $this->assertSame($images[0]->get_pathnamehash(), $record->pathnamehash);
    }

    /**
     * A photo without a ready preview never sends its original as a thumbnail.
     */
    public function test_missing_preview_never_uses_original(): void {
        [$gallery, , $context] = $this->create_gallery();
        $files = array_values(photogallery_get_display_images($context, (int) $gallery->id));
        get_file_storage()->delete_area_files($context->id, 'mod_photogallery', 'thumbs');

        $visible = \mod_photogallery\output\item_builder::teacher_items($files, $context, 'G', [], 'grid');
        $hidden = \mod_photogallery\output\item_builder::teacher_items($files, $context, 'G', [], null);
        $this->assertSame('', $visible[0]->thumbnailurl);
        $this->assertSame('', $hidden[0]->thumbnailurl);

        $this->assertNotNull(\mod_photogallery\local\thumbnail_manager::generate_preview_now($files[0], $context, 'grid'));

        $hidden = \mod_photogallery\output\item_builder::teacher_items($files, $context, 'G', [], null);
        $this->assertStringContainsString('/mod_photogallery/thumbs/', $hidden[0]->thumbnailurl);
        $this->assertStringNotContainsString('/mod_photogallery/images/', $hidden[0]->thumbnailurl);
    }

    /**
     * Creates a gallery with one photograph saved through the activity form.
     *
     * @return array Gallery record, course module and context.
     */
    private function create_gallery(): array {
        global $USER;

        $this->resetAfterTest();
        $this->setAdminUser();

        $draftitemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \core\context\user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftitemid,
            'filepath' => '/',
            'filename' => 'first.png',
        ], $this->png(16, 12));

        $course = $this->getDataGenerator()->create_course();
        $gallery = $this->getDataGenerator()->create_module('photogallery', [
            'course' => $course->id,
            'images' => $draftitemid,
        ]);
        $cm = get_coursemodule_from_id('photogallery', $gallery->cmid, 0, false, MUST_EXIST);

        return [$gallery, $cm, context_module::instance($cm->id)];
    }

    /**
     * Stores a file directly, as a restore or an old version would leave it.
     *
     * @param context_module $context Activity context.
     * @param string $filearea images or cover.
     * @param string $filename File name.
     * @param string $content File content.
     * @return \stored_file
     */
    private function add_raw_file(context_module $context, string $filearea, string $filename, string $content): \stored_file {
        return get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_photogallery',
            'filearea' => $filearea,
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $filename,
        ], $content);
    }

    /**
     * Runs the sanitisation task for one gallery.
     *
     * @param int $galleryid Gallery ID.
     * @return void
     */
    private function run_sanitiser(int $galleryid): void {
        $task = new sanitize_existing_media();
        $task->set_custom_data((object) ['galleryid' => $galleryid]);
        ob_start();
        $task->execute();
        ob_end_clean();
    }

    /**
     * Returns a PNG of the given size.
     *
     * @param int $width Width.
     * @param int $height Height.
     * @return string
     */
    private function png(int $width, int $height): string {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 40, 120, 200));
        ob_start();
        imagepng($image);
        return (string) ob_get_clean();
    }
}
