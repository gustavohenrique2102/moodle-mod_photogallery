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

    /**
     * Constructor.
     *
     * @param stdClass[] $teacheritems Teacher photo items.
     * @param stdClass[] $studentitems Student photo items.
     * @param string $filter Selected filter: all, teacher or students.
     * @param moodle_url|null $baseurl Page URL used for the filter links, or null without tabs.
     */
    public function __construct(
        /** @var stdClass[] Teacher photo items. */
        private readonly array $teacheritems,
        /** @var stdClass[] Student photo items. */
        private readonly array $studentitems = [],
        /** @var string Selected filter. */
        private readonly string $filter = 'all',
        /** @var moodle_url|null Page URL for the filter links. */
        private readonly ?moodle_url $baseurl = null
    ) {
    }

    /**
     * Exports data for the gallery Mustache template.
     *
     * @param renderer_base $output Moodle renderer.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output) {
        $showtabs = $this->baseurl !== null && !empty($this->studentitems);
        $filter = $showtabs && in_array($this->filter, self::FILTERS, true) ? $this->filter : 'all';

        $items = match ($filter) {
            'teacher' => $this->teacheritems,
            'students' => $this->studentitems,
            default => array_merge($this->teacheritems, $this->studentitems),
        };

        $counts = [
            'all' => count($this->teacheritems) + count($this->studentitems),
            'teacher' => count($this->teacheritems),
            'students' => count($this->studentitems),
        ];

        $tabs = [];
        if ($showtabs) {
            foreach (self::FILTERS as $name) {
                $tabs[] = (object) [
                    'url' => (new moodle_url($this->baseurl, ['filter' => $name]))->out(false),
                    'label' => get_string('filter' . $name, 'mod_photogallery'),
                    'count' => $counts[$name],
                    'current' => $name === $filter,
                ];
            }
        }

        return (object) [
            'showtabs' => $showtabs,
            'tabs' => $tabs,
            'hasimages' => !empty($items),
            'images' => array_values($items),
            'noimages' => get_string('noimages', 'mod_photogallery'),
        ];
    }
}
