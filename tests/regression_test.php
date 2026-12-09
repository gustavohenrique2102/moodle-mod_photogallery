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
use mod_photogallery\local\image_validator;
use mod_photogallery\local\metadata_manager;
use mod_photogallery\local\zip_importer;
use mod_photogallery\output\gallery;
use mod_photogallery\output\item_builder;
use mod_photogallery\output\text_formatter;
use mod_photogallery\task\sanitize_existing_media;

/**
 * Regression tests for media, ZIP, escaping and migration defects.
 *
 * @package   mod_photogallery
 * @category  test
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_photogallery\local\image_validator
 * @covers \mod_photogallery\local\zip_importer
 * @covers \mod_photogallery\output\text_formatter
 * @covers \mod_photogallery\task\sanitize_existing_media
 */
#[\PHPUnit\Framework\Attributes\Group('mod_photogallery')]
#[\PHPUnit\Framework\Attributes\CoversClass(image_validator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(zip_importer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(text_formatter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sanitize_existing_media::class)]
final class regression_test extends \advanced_testcase {
    /** Quadrant colours of a correctly displayed test image: TL, TR, BL, BR. */
    private const COLOURS = [
        [255, 0, 0],
        [0, 255, 0],
        [0, 0, 255],
        [255, 255, 0],
    ];

    /**
     * Loads the activity library once for the test case.
     */
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();

        global $CFG;
        require_once($CFG->dirroot . '/mod/photogallery/lib.php');
    }

    /**
     * Resets Moodle state and elevates permissions before each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Provides every EXIF orientation value.
     *
     * @return array
     */
    public static function orientation_provider(): array {
        $cases = [];
        for ($orientation = 1; $orientation <= 8; $orientation++) {
            $cases['orientation ' . $orientation] = [$orientation];
        }
        return $cases;
    }

    /**
     * Every EXIF orientation, including the mirrored ones, is displayed upright.
     *
     * @param int $orientation EXIF orientation value.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('orientation_provider')]
    public function test_jpeg_orientation_is_applied(int $orientation): void {
        $directory = make_temp_directory('mod_photogallery/' . random_string(20));
        $source = $directory . '/source.jpg';
        $destination = $directory . '/clean.jpg';
        file_put_contents($source, $this->jpeg_with_orientation($orientation));

        image_validator::sanitize_pathname($source, 'photo.jpg', $destination);

        $image = imagecreatefromjpeg($destination);
        $this->assertSame(64, imagesx($image));
        $this->assertSame(32, imagesy($image));
        foreach ([[16, 8], [48, 8], [16, 24], [48, 24]] as $quadrant => [$x, $y]) {
            $rgb = imagecolorat($image, $x, $y);
            $actual = [($rgb >> 16) & 255, ($rgb >> 8) & 255, $rgb & 255];
            foreach ($actual as $channel => $value) {
                $this->assertEqualsWithDelta(
                    self::COLOURS[$quadrant][$channel],
                    $value,
                    40,
                    'Wrong colour in quadrant ' . $quadrant
                );
            }
        }
        fulldelete($directory);
    }

    /**
     * Re-encoding a PNG keeps its transparency.
     */
    public function test_png_transparency_is_preserved(): void {
        $directory = make_temp_directory('mod_photogallery/' . random_string(20));
        $source = $directory . '/source.png';
        $destination = $directory . '/clean.png';

        $image = imagecreatetruecolor(4, 4);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 0, 0, 127));
        imagepng($image, $source);

        image_validator::sanitize_pathname($source, 'logo.png', $destination);

        $clean = imagecreatefrompng($destination);
        $this->assertSame(127, (imagecolorat($clean, 0, 0) >> 24) & 0x7F);
        fulldelete($directory);
    }

    /**
     * macOS metadata entries are skipped and decomposed accented names are accepted.
     */
    public function test_zip_from_macos_is_imported(): void {
        $course = $this->getDataGenerator()->create_course();
        $directory = make_temp_directory('mod_photogallery/' . random_string(20));
        $zippath = $directory . '/mac.zip';

        $archive = new \ZipArchive();
        $this->assertTrue($archive->open($zippath, \ZipArchive::CREATE));
        $this->assertTrue($archive->addFromString('Fotos/photo.png', $this->png_of_size(8, 8)));
        // The name São.png with a decomposed (NFD) "ã", as written by macOS.
        $this->assertTrue($archive->addFromString("Fotos/Sa\u{0303}o.png", $this->png_of_size(9, 9)));
        $this->assertTrue($archive->addFromString('__MACOSX/Fotos/._photo.png', 'AppleDouble metadata'));
        $this->assertTrue($archive->addFromString('Fotos/._São.png', 'AppleDouble metadata'));
        $this->assertTrue($archive->close());

        $zipdraftitemid = $this->create_zip_draft_from_path($zippath);
        $imagesdraftitemid = file_get_unused_draft_itemid();

        $this->assertSame(
            2,
            zip_importer::import_to_draft($zipdraftitemid, $imagesdraftitemid, $course)
        );

        $names = array_map(
            static fn(\stored_file $file): string => $file->get_filename(),
            zip_importer::get_draft_files($imagesdraftitemid)
        );
        sort($names);
        $this->assertSame(["S\u{00E3}o.png", 'photo.png'], $names);
        fulldelete($directory);
    }

    /**
     * Formatted values are escaped exactly once by the template.
     */
    public function test_caption_is_not_double_escaped(): void {
        global $DB, $PAGE;

        $this->assertSame('Tom & Jerry', text_formatter::plain('  Tom & Jerry ', \core\context\system::instance()));

        $course = $this->getDataGenerator()->create_course();
        $gallery = $this->getDataGenerator()->create_module('photogallery', [
            'course' => $course->id,
            'name' => 'Pais & Filhos',
            'images' => $this->create_draft_file('photo.png', $this->png_of_size(8, 8)),
        ]);
        $context = \core\context\module::instance($gallery->cmid);
        $DB->set_field('photogallery_image', 'caption', 'Tom & Jerry', ['photogalleryid' => $gallery->id]);
        $DB->set_field('photogallery_image', 'alttext', 'Cão "feliz"', ['photogalleryid' => $gallery->id]);

        $metadata = photogallery_get_image_metadata((int) $gallery->id);
        $renderable = new gallery(item_builder::teacher_items(
            photogallery_get_display_images($context, (int) $gallery->id, $metadata),
            $context,
            'Pais & Filhos',
            $metadata,
            'grid'
        ), ['all' => 1, 'teacher' => 1, 'students' => 0]);
        $output = $PAGE->get_renderer('core');
        $data = $renderable->export_for_template($output);

        $this->assertSame('Tom & Jerry', $data->images[0]->caption);
        $this->assertSame('Cão "feliz"', $data->images[0]->alt);

        $html = $output->render($renderable);
        $this->assertStringContainsString('Tom &amp; Jerry', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    /**
     * Background sanitisation keeps captions of the files it rewrites.
     */
    public function test_background_sanitisation_keeps_metadata(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $gallery = $this->getDataGenerator()->create_module('photogallery', [
            'course' => $course->id,
        ]);
        $context = \core\context\module::instance($gallery->cmid);

        // A legacy or cross-site restored file that still carries embedded text metadata.
        $legacy = get_file_storage()->create_file_from_string(
            [
                'contextid' => $context->id,
                'component' => 'mod_photogallery',
                'filearea' => 'images',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => 'legacy.png',
            ],
            $this->png_with_text_chunk()
        );
        $this->assertFalse(image_validator::is_sanitised($legacy));
        $oldcontenthash = $legacy->get_contenthash();

        $DB->insert_record('photogallery_image', (object) [
            'photogalleryid' => $gallery->id,
            'pathnamehash' => $legacy->get_pathnamehash(),
            'contenthash' => $oldcontenthash,
            'caption' => 'Legacy caption',
            'alttext' => 'Legacy alternative',
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $task = new sanitize_existing_media();
        $task->set_custom_data((object) ['galleryid' => (int) $gallery->id]);
        $task->execute();

        $rewritten = get_file_storage()->get_file_by_id($legacy->get_id());
        $this->assertNotSame($oldcontenthash, $rewritten->get_contenthash());
        $this->assertTrue(image_validator::is_sanitised($rewritten));
        $this->assertStringNotContainsString('GPS', $rewritten->get_content());

        // Reconciliation used to delete the metadata because its hash was stale.
        metadata_manager::reconcile_files((int) $gallery->id, $context, true);

        $record = $DB->get_record(
            'photogallery_image',
            ['photogalleryid' => $gallery->id, 'pathnamehash' => $rewritten->get_pathnamehash()],
            '*',
            MUST_EXIST
        );
        $this->assertSame('Legacy caption', $record->caption);
        $this->assertSame('Legacy alternative', $record->alttext);
        $this->assertSame($rewritten->get_contenthash(), $record->contenthash);
    }

    /**
     * Builds a four-colour image as it should be displayed.
     *
     * @param int $width Width.
     * @param int $height Height.
     * @return \GdImage
     */
    private function correct_image(int $width, int $height): \GdImage {
        $image = imagecreatetruecolor($width, $height);
        foreach ([[0, 0], [1, 0], [0, 1], [1, 1]] as $quadrant => [$column, $row]) {
            [$red, $green, $blue] = self::COLOURS[$quadrant];
            imagefilledrectangle(
                $image,
                (int) ($column * $width / 2),
                (int) ($row * $height / 2),
                (int) (($column + 1) * $width / 2) - 1,
                (int) (($row + 1) * $height / 2) - 1,
                imagecolorallocate($image, $red, $green, $blue)
            );
        }
        return $image;
    }

    /**
     * Builds a JPEG whose pixels are stored rotated or mirrored, with an EXIF tag
     * describing how to display it upright.
     *
     * @param int $orientation EXIF orientation value.
     * @return string JPEG bytes.
     */
    private function jpeg_with_orientation(int $orientation): string {
        $width = 64;
        $height = 32;
        $correct = $this->correct_image($width, $height);
        $transposed = in_array($orientation, [5, 6, 7, 8], true);
        $raw = imagecreatetruecolor($transposed ? $height : $width, $transposed ? $width : $height);

        for ($x = 0; $x < $width; $x++) {
            for ($y = 0; $y < $height; $y++) {
                [$rawx, $rawy] = match ($orientation) {
                    1 => [$x, $y],
                    2 => [$width - 1 - $x, $y],
                    3 => [$width - 1 - $x, $height - 1 - $y],
                    4 => [$x, $height - 1 - $y],
                    5 => [$y, $x],
                    6 => [$y, $width - 1 - $x],
                    7 => [$height - 1 - $y, $width - 1 - $x],
                    8 => [$height - 1 - $y, $x],
                };
                imagesetpixel($raw, $rawx, $rawy, imagecolorat($correct, $x, $y));
            }
        }

        ob_start();
        imagejpeg($raw, null, 100);
        $jpeg = ob_get_clean();

        $tiff = "MM\x00\x2A\x00\x00\x00\x08\x00\x01"
            . "\x01\x12\x00\x03\x00\x00\x00\x01" . pack('n', $orientation) . "\x00\x00"
            . "\x00\x00\x00\x00";
        $app1 = "Exif\x00\x00" . $tiff;

        return "\xFF\xD8\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2);
    }

    /**
     * Returns PNG bytes of a solid image with the given size.
     *
     * @param int $width Width.
     * @param int $height Height.
     * @return string
     */
    private function png_of_size(int $width, int $height): string {
        ob_start();
        imagepng($this->correct_image($width, $height));
        return ob_get_clean();
    }

    /**
     * Returns a valid PNG carrying a textual metadata chunk.
     *
     * @return string
     */
    private function png_with_text_chunk(): string {
        $png = $this->png_of_size(8, 8);
        $data = "Comment\x00GPS 1.0,2.0";
        $chunk = pack('N', strlen($data)) . 'tEXt' . $data . pack('N', crc32('tEXt' . $data));

        // Insert after the signature (8 bytes) and the IHDR chunk (25 bytes).
        return substr($png, 0, 33) . $chunk . substr($png, 33);
    }

    /**
     * Creates one regular file in a user draft area.
     *
     * @param string $filename Filename.
     * @param string $content File content.
     * @return int Draft item ID.
     */
    private function create_draft_file(string $filename, string $content): int {
        global $USER;

        $draftitemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string(
            [
                'contextid' => context_user::instance($USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftitemid,
                'filepath' => '/',
                'filename' => $filename,
                'userid' => $USER->id,
            ],
            $content
        );
        return $draftitemid;
    }

    /**
     * Copies a local ZIP into a user draft area.
     *
     * @param string $zippath Archive pathname.
     * @return int Draft item ID.
     */
    private function create_zip_draft_from_path(string $zippath): int {
        global $USER;

        $draftitemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_pathname(
            [
                'contextid' => context_user::instance($USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftitemid,
                'filepath' => '/',
                'filename' => 'gallery.zip',
                'userid' => $USER->id,
            ],
            $zippath
        );
        return $draftitemid;
    }
}
