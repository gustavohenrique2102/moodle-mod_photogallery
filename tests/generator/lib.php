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

/**
 * Test data generator for the Photo gallery activity.
 *
 * @package   mod_photogallery
 * @category  test
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Test data generator for mod_photogallery.
 */
class mod_photogallery_generator extends testing_module_generator {
    /**
     * Creates a Photo gallery instance for tests.
     *
     * @param array|stdClass|null $record Instance data.
     * @param array|null $options Course module options.
     * @return stdClass
     */
    public function create_instance($record = null, ?array $options = null) {
        $record = (array) $record + [
            'previewcount' => 6,
            'images' => 0,
            'coverimage' => 0,
            'importzip' => 0,
        ];

        return parent::create_instance($record, (array) $options);
    }

    /**
     * Adds a student photo through the real submission rules.
     *
     * Required keys: photogalleryid, userid. Optional: groupid, caption,
     * alttext, content (image bytes) and status (forced after creation).
     *
     * @param array $record Submission data.
     * @return stdClass Submission record.
     */
    public function create_submission(array $record): stdClass {
        global $DB, $USER;

        $gallery = $DB->get_record('photogallery', ['id' => $record['photogalleryid']], '*', MUST_EXIST);
        $cm = get_fast_modinfo($gallery->course)->instances['photogallery'][$gallery->id];
        $author = \core_user::get_user($record['userid'], '*', MUST_EXIST);

        $previoususer = $USER;
        \core\session\manager::set_user($author);
        try {
            $draftitemid = file_get_unused_draft_itemid();
            get_file_storage()->create_file_from_string(
                [
                    'contextid' => \core\context\user::instance($author->id)->id,
                    'component' => 'user',
                    'filearea' => 'draft',
                    'itemid' => $draftitemid,
                    'filepath' => '/',
                    'filename' => $record['filename'] ?? 'photo.png',
                    'userid' => $author->id,
                ],
                $record['content'] ?? self::sample_png()
            );

            $submission = \mod_photogallery\local\submission_manager::create(
                $gallery,
                $cm,
                (int) $author->id,
                (int) ($record['groupid'] ?? 0),
                $draftitemid,
                $record['caption'] ?? 'My photo',
                $record['alttext'] ?? ''
            );
        } finally {
            \core\session\manager::set_user($previoususer);
        }

        if (isset($record['status'])) {
            $submission->status = (int) $record['status'];
            $DB->set_field('photogallery_submission', 'status', $submission->status, ['id' => $submission->id]);
        }

        return $submission;
    }

    /**
     * Returns a small valid PNG image.
     *
     * @param int $width Width.
     * @param int $height Height.
     * @return string PNG bytes.
     */
    public static function sample_png(int $width = 16, int $height = 12): string {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, imagecolorallocate($image, 40, 120, 200));
        ob_start();
        imagepng($image);

        return ob_get_clean();
    }
}
