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
 * Moderation queue output.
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
use mod_photogallery\local\submission_manager;
use moodle_url;
use stdClass;

/**
 * Lists pending or published student photos with moderation actions.
 */
final class moderation implements renderable, templatable {
    /** @var int Photos on one page of a list. */
    public const PER_PAGE = 30;

    /**
     * Constructor.
     *
     * @param stdClass $gallery Gallery record.
     * @param context_module $context Activity context.
     * @param stdClass[] $submissions Submissions to list.
     * @param string $status pending, published or returned.
     * @param int[] $counts Photos per status in the current group filter.
     */
    public function __construct(
        /** @var stdClass Gallery record. */
        private readonly stdClass $gallery,
        /** @var context_module Activity context. */
        private readonly context_module $context,
        /** @var stdClass[] Submissions to list. */
        private readonly array $submissions,
        /** @var string Selected status filter. */
        private readonly string $status,
        /** @var int[] Photos per status. */
        private readonly array $counts
    ) {
    }

    /**
     * Exports data for the moderation template.
     *
     * @param renderer_base $output Renderer.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output): stdClass {
        global $USER;

        $cmid = $this->context->instanceid;
        $baseurl = new moodle_url('/mod/photogallery/moderate.php', ['id' => $cmid]);
        $items = item_builder::student_items(
            $this->submissions,
            $this->gallery,
            $this->context,
            $output,
            (int) $USER->id,
            'grid'
        );
        $files = submission_manager::get_files($this->context, array_keys($this->submissions));
        foreach ($items as $item) {
            $item->deleteurl = (new moodle_url($item->deleteurl, ['returnto' => 'moderate']))->out(false);
            // Each decision carries the version shown here.
            $item->revision = submission_manager::get_revision(
                $this->submissions[$item->id],
                $this->context,
                $files[(int) $item->id] ?? null
            );
        }

        $ispending = $this->status === 'pending';
        $isreturned = $this->status === 'returned';
        $tabs = [];
        foreach (['pending', 'published', 'returned'] as $status) {
            $count = (int) ($this->counts[$status] ?? 0);
            if ($status === 'returned' && $count === 0 && !$isreturned) {
                // The returned list appears only when it has something.
                continue;
            }
            $tabs[] = (object) [
                'url' => (new moodle_url($baseurl, ['status' => $status]))->out(false),
                'label' => get_string($status . 'tab', 'mod_photogallery', $count),
                'current' => $this->status === $status,
            ];
        }

        return (object) [
            'actionurl' => $baseurl->out(false),
            'cmid' => $cmid,
            'sesskey' => sesskey(),
            'ispending' => $ispending,
            'isreturned' => $isreturned,
            'canreturn' => !$isreturned,
            'canapprove' => $this->status !== 'published',
            'feedbackmax' => submission_manager::FEEDBACK_MAX_LENGTH,
            'tabs' => $tabs,
            'items' => $items,
            'hasitems' => !empty($items),
            'canapproveall' => $ispending && count($items) > 1,
            'approvalstate' => get_string(
                empty($this->gallery->requireapproval) ? 'approvalisoff' : 'approvalison',
                'mod_photogallery'
            ),
            'settingsurl' => (new moodle_url('/course/modedit.php', ['update' => $cmid]))->out(false),
            'cansettings' => has_capability('moodle/course:manageactivities', $this->context),
            'emptymessage' => get_string('no' . $this->status . 'photos', 'mod_photogallery'),
        ];
    }
}
