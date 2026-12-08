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
 * Photograph order output.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\output;

use core\context\module as context_module;
use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use stdClass;
use stored_file;

/**
 * Thumbnail grid that teachers reorder by dragging.
 */
final class order implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param stored_file[] $files Teacher files in display order, cover first.
     * @param context_module $context Activity context.
     * @param string $galleryname Raw gallery name.
     * @param stdClass[] $metadata Metadata indexed by pathname hash.
     */
    public function __construct(
        /** @var stored_file[] Files in display order. */
        private readonly array $files,
        /** @var context_module Activity context. */
        private readonly context_module $context,
        /** @var string Gallery name. */
        private readonly string $galleryname,
        /** @var stdClass[] Metadata by pathname hash. */
        private readonly array $metadata
    ) {
    }

    /**
     * Exports data for the order template.
     *
     * @param renderer_base $output Renderer.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output): stdClass {
        $files = array_values($this->files);
        $items = item_builder::teacher_items($files, $this->context, $this->galleryname, $this->metadata, 'grid');

        $cover = null;
        $photos = [];
        foreach ($files as $index => $file) {
            $item = $items[$index];
            if ($file->get_filearea() === 'cover') {
                $cover = $item;
                continue;
            }

            $record = $this->metadata[$file->get_pathnamehash()] ?? null;
            if (!$record) {
                continue;
            }
            $label = $item->hascaption ? $item->caption : $item->filename;
            $photos[] = (object) [
                'id' => (int) $record->id,
                'thumbnailurl' => $item->thumbnailurl,
                'position' => $index + 1,
                'label' => $label,
                'movelabel' => get_string('movephoto', 'mod_photogallery', $label),
            ];
        }

        return (object) [
            'cmid' => $this->context->instanceid,
            'hascover' => $cover !== null,
            'cover' => $cover,
            'offset' => $cover !== null ? 1 : 0,
            'items' => $photos,
            'canreorder' => count($photos) > 1,
        ];
    }
}
