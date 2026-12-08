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
 * Tabs shared by the manage and moderation screens.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\output;

use core\context\module as context_module;
use moodle_url;

/**
 * Renders the "Teacher photos / Order / Class photos" tabs.
 */
final class manage_nav {
    /**
     * Renders the tabs the user can open, or nothing when there is only one.
     *
     * @param \cm_info $cm Course module.
     * @param string $selected manage, order or moderate.
     * @return string HTML.
     */
    public static function render(\cm_info $cm, string $selected): string {
        global $DB, $OUTPUT, $USER;

        $context = context_module::instance($cm->id);
        $tabs = [];

        if (has_capability('mod/photogallery:manage', $context)) {
            $tabs[] = new \tabobject(
                'manage',
                new moodle_url('/mod/photogallery/editmetadata.php', ['id' => $cm->id]),
                get_string('teacherphotos', 'mod_photogallery')
            );
            $tabs[] = new \tabobject(
                'order',
                new moodle_url('/mod/photogallery/order.php', ['id' => $cm->id]),
                get_string('photoordertab', 'mod_photogallery')
            );
        }

        $hassubmissions = $DB->record_exists('photogallery_submission', ['photogalleryid' => $cm->instance]);
        if (
            has_capability('mod/photogallery:moderate', $context)
            && ($hassubmissions || !empty($cm->customdata['allowsubmissions']))
        ) {
            $pending = \mod_photogallery\local\submission_manager::count_pending_for_moderator($cm, (int) $USER->id);
            $label = get_string('classphotos', 'mod_photogallery');
            if ($pending > 0) {
                $label .= ' ' . \html_writer::span(
                    get_string('pendingcount', 'mod_photogallery', $pending),
                    'badge rounded-pill bg-primary ms-1'
                );
            }
            $tabs[] = new \tabobject(
                'moderate',
                new moodle_url('/mod/photogallery/moderate.php', ['id' => $cm->id]),
                $label
            );
        }

        if (count($tabs) < 2) {
            return '';
        }

        return $OUTPUT->tabtree($tabs, $selected);
    }
}
