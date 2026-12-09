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
 * Full gallery page output.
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
 * Masonry of teacher and student photos with optional source tabs.
 */
class gallery implements renderable, templatable {
    /** Filters offered when the gallery has student photos. */
    public const FILTERS = ['all', 'teacher', 'students'];

    /** Photos on one page of the gallery. */
    public const PER_PAGE = 30;

    /**
     * Constructor.
     *
     * @param stdClass[] $items Items of the current page, built by collection::get_items().
     * @param int[] $counts Number of photos for each filter: all, teacher and students.
     * @param string $filter Selected filter: all, teacher or students.
     * @param moodle_url|null $baseurl Page URL used for the filter links, or null without tabs.
     * @param array $source What the photo viewer needs to load other pages: cmid, scope,
     *     filter, groupid, total and offset.
     */
    public function __construct(
        /** @var stdClass[] Items of the current page. */
        private readonly array $items,
        /** @var int[] Counts for each filter. */
        private readonly array $counts,
        /** @var string Selected filter. */
        private readonly string $filter = 'all',
        /** @var moodle_url|null Page URL for the filter links. */
        private readonly ?moodle_url $baseurl = null,
        /** @var array Source of the other pages for the photo viewer. */
        private readonly array $source = []
    ) {
    }

    /**
     * Exports data for the gallery Mustache template.
     *
     * @param renderer_base $output Moodle renderer.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output) {
        $showtabs = $this->baseurl !== null && ($this->counts['students'] ?? 0) > 0;
        $filter = $showtabs && in_array($this->filter, self::FILTERS, true) ? $this->filter : 'all';

        $tabs = [];
        if ($showtabs) {
            foreach (self::FILTERS as $name) {
                $tabs[] = (object) [
                    'url' => (new moodle_url($this->baseurl, ['filter' => $name]))->out(false),
                    'label' => get_string('filter' . $name, 'mod_photogallery'),
                    'count' => (int) ($this->counts[$name] ?? 0),
                    'current' => $name === $filter,
                ];
            }
        }

        $source = [];
        foreach ($this->source as $name => $value) {
            $source[] = (object) ['name' => $name, 'value' => (string) $value];
        }

        return (object) [
            'showtabs' => $showtabs,
            'tabs' => $tabs,
            'hasimages' => !empty($this->items),
            'images' => array_values($this->items),
            'source' => $source,
            'noimages' => get_string('noimages', 'mod_photogallery'),
        ];
    }
}
