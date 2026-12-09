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
 * Course page mosaic.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use moodle_url;
use stdClass;

/**
 * Prepares the photo mosaic displayed on the course page.
 *
 * The first photo is the large cover. The arrangement depends on how many
 * tiles are shown, which is the largest supported layout that fits both the
 * teacher's choice and the number of photos.
 */
class preview implements renderable, templatable {
    /** Tile counts that have a dedicated arrangement. */
    public const LAYOUTS = [1, 2, 3, 4, 5, 6, 8, 9, 12];

    /**
     * Constructor.
     *
     * @param stdClass[] $items Items of the tiles on show, in order.
     * @param int $total Total number of photos, including those not shown.
     * @param int $previewcount Number of tiles chosen by the teacher.
     * @param moodle_url $galleryurl Full gallery URL.
     * @param string $intro Formatted activity introduction, or empty.
     * @param moodle_url|null $submiturl Submit page URL when the user may add a photo.
     * @param int $cmid Course module ID, so the photo viewer can load the photos not shown.
     */
    public function __construct(
        /** @var stdClass[] Display items in order. */
        private readonly array $items,
        /** @var int Total number of photos. */
        private readonly int $total,
        /** @var int Number of tiles chosen by the teacher. */
        private readonly int $previewcount,
        /** @var moodle_url Full gallery URL. */
        private readonly moodle_url $galleryurl,
        /** @var string Formatted activity introduction. */
        private readonly string $intro = '',
        /** @var moodle_url|null Submit page URL. */
        private readonly ?moodle_url $submiturl = null,
        /** @var int Course module ID. */
        private readonly int $cmid = 0
    ) {
    }

    /**
     * Returns how many tiles are shown for a choice and a number of photos.
     *
     * @param int $previewcount Teacher's choice.
     * @param int $total Number of photos.
     * @return int
     */
    public static function tile_count(int $previewcount, int $total): int {
        $wanted = min($previewcount, $total);
        $count = 0;
        foreach (self::LAYOUTS as $layout) {
            if ($layout <= $wanted) {
                $count = $layout;
            }
        }

        return $count;
    }

    /**
     * Exports data for the preview Mustache template.
     *
     * @param renderer_base $output Moodle renderer.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output) {
        $shown = self::tile_count($this->previewcount, $this->total);
        $remaining = max(0, $this->total - $shown);

        $tiles = [];
        foreach (array_slice($this->items, 0, $shown) as $index => $item) {
            $islast = $index === $shown - 1;
            $tiles[] = (object) ((array) $item + [
                'index' => $index,
                'iscover' => $index === 0,
                'showremaining' => $islast && $remaining > 0,
                'remaininglabel' => get_string('remainingphotos', 'mod_photogallery', $remaining),
                'remainingaccessiblelabel' => get_string('remainingphotosaccessible', 'mod_photogallery', $remaining),
            ]);
        }

        return (object) [
            'hasintro' => trim($this->intro) !== '',
            'intro' => $this->intro,
            'hasimages' => $shown > 0,
            'layoutclass' => 'mod-photogallery-mosaic-n' . $shown,
            'images' => $tiles,
            'source' => [
                (object) ['name' => 'cmid', 'value' => (string) $this->cmid],
                (object) ['name' => 'scope', 'value' => 'mosaic'],
                (object) ['name' => 'total', 'value' => (string) $this->total],
                (object) ['name' => 'offset', 'value' => '0'],
            ],
            'totalphotoslabel' => get_string('totalphotos', 'mod_photogallery', $this->total),
            'galleryurl' => $this->galleryurl->out(false),
            'viewmorelabel' => get_string('opengallery', 'mod_photogallery'),
            'cansubmit' => $this->submiturl !== null,
            'submiturl' => $this->submiturl ? $this->submiturl->out(false) : '',
            'noimages' => get_string($this->submiturl ? 'noimagesyetsubmit' : 'noimages', 'mod_photogallery'),
        ];
    }
}
