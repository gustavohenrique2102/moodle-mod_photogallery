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
 * The ordered photos a user sees in a gallery, read one page at a time.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\local;

use core\context\module as context_module;
use mod_photogallery\output\item_builder;
use renderer_base;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/photogallery/lib.php');

/**
 * Teacher photos first, in the teacher's order, then student photos, newest first.
 *
 * Only the page asked for is built: the gallery page, the course mosaic and
 * the photo viewer each read the slice they show.
 */
final class collection {
    /** @var string The gallery page: students also see their own photos waiting or sent back. */
    public const SCOPE_GALLERY = 'gallery';

    /** @var string The course page mosaic: published photos only. */
    public const SCOPE_MOSAIC = 'mosaic';

    /** @var int Most photos read by one request of the photo viewer. */
    public const MAX_PAGE = 50;

    /** @var context_module Activity context. */
    private context_module $context;

    /** @var array|null Teacher files in display order, loaded on first use. */
    private ?array $teacherfiles = null;

    /** @var array|null Teacher metadata, loaded on first use. */
    private ?array $metadata = null;

    /** @var int|null Number of student photos, counted on first use. */
    private ?int $studentcount = null;

    /**
     * Constructor.
     *
     * @param stdClass $gallery Gallery record.
     * @param \cm_info $cm Course module.
     * @param int $userid Viewer ID.
     * @param string $scope SCOPE_GALLERY or SCOPE_MOSAIC.
     * @param string $filter all, teacher or students.
     * @param int $groupfilter Only student photos of this group when positive.
     */
    public function __construct(
        /** @var stdClass Gallery record. */
        private readonly stdClass $gallery,
        /** @var \cm_info Course module. */
        private readonly \cm_info $cm,
        /** @var int Viewer ID. */
        private readonly int $userid,
        /** @var string Scope. */
        private readonly string $scope = self::SCOPE_GALLERY,
        /** @var string Filter. */
        private readonly string $filter = 'all',
        /** @var int Group filter. */
        private readonly int $groupfilter = 0
    ) {
        $this->context = context_module::instance($cm->id);
    }

    /**
     * Number of teacher photos included.
     *
     * @return int
     */
    public function count_teacher(): int {
        return $this->filter === 'students' ? 0 : count($this->get_teacher_files());
    }

    /**
     * Number of student photos included.
     *
     * @return int
     */
    public function count_students(): int {
        if ($this->filter === 'teacher') {
            return 0;
        }
        if ($this->studentcount === null) {
            $this->studentcount = submission_manager::count_visible(
                $this->gallery,
                $this->cm,
                $this->userid,
                $this->groupfilter,
                $this->student_status()
            );
        }

        return $this->studentcount;
    }

    /**
     * Number of photos in the collection.
     *
     * @return int
     */
    public function count(): int {
        return $this->count_teacher() + $this->count_students();
    }

    /**
     * Builds the display items of one page.
     *
     * @param int $offset Position of the first photo, from 0.
     * @param int $limit Number of photos.
     * @param renderer_base $output Renderer for user pictures.
     * @param string|null $mode Preview size to prepare (grid or mosaic), or null to only use existing small previews.
     * @return stdClass[] Items, each with its position in the collection as "index".
     */
    public function get_items(int $offset, int $limit, renderer_base $output, ?string $mode = 'grid'): array {
        $offset = max(0, $offset);
        $limit = max(0, $limit);
        $items = [];

        $teachercount = $this->count_teacher();
        if ($limit > 0 && $offset < $teachercount) {
            $files = array_slice($this->get_teacher_files(), $offset, $limit);
            $built = item_builder::teacher_items(
                $files,
                $this->context,
                (string) $this->gallery->name,
                $this->get_metadata(),
                $mode,
                $offset + 1
            );
            foreach (array_values($built) as $position => $item) {
                $item->index = $offset + $position;
                $items[] = $item;
            }
        }

        $studentoffset = max(0, $offset - $teachercount);
        $studentlimit = $limit - count($items);
        if ($studentlimit > 0 && $this->filter !== 'teacher') {
            $submissions = submission_manager::get_visible(
                $this->gallery,
                $this->cm,
                $this->userid,
                $this->groupfilter,
                $this->student_status(),
                $studentoffset,
                $studentlimit
            );
            $built = item_builder::student_items(
                $submissions,
                $this->gallery,
                $this->context,
                $output,
                $this->userid,
                $mode ?? 'grid'
            );
            $positions = array_flip(array_map('intval', array_keys($submissions)));
            foreach ($built as $item) {
                // Photos still waiting for the media check are skipped, so positions come from the query.
                $item->index = $teachercount + $studentoffset + $positions[(int) $item->id];
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * Status the student photos must have in this scope.
     *
     * @return int|null
     */
    private function student_status(): ?int {
        return $this->scope === self::SCOPE_MOSAIC ? submission_manager::STATUS_PUBLISHED : null;
    }

    /**
     * Teacher files in display order.
     *
     * @return \stored_file[]
     */
    private function get_teacher_files(): array {
        if ($this->teacherfiles === null) {
            $this->teacherfiles = array_values(photogallery_get_display_images(
                $this->context,
                (int) $this->gallery->id,
                $this->get_metadata()
            ));
        }

        return $this->teacherfiles;
    }

    /**
     * Teacher metadata indexed by pathname hash.
     *
     * @return array
     */
    private function get_metadata(): array {
        if ($this->metadata === null) {
            $this->metadata = photogallery_get_image_metadata((int) $this->gallery->id);
        }

        return $this->metadata;
    }
}
