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
 * Web service that saves the photograph order.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_photogallery\local\metadata_manager;

/**
 * Saves the order chosen by dragging photographs on the Order tab.
 */
final class set_image_order extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module ID'),
            'imageids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Photograph metadata ID'),
                'Every photograph except the cover, in the new order'
            ),
        ]);
    }

    /**
     * Saves the order.
     *
     * @param int $cmid Course module ID.
     * @param int[] $imageids Photograph IDs in the new order.
     * @return array
     */
    public static function execute(int $cmid, array $imageids): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/photogallery/lib.php');

        [
            'cmid' => $cmid,
            'imageids' => $imageids,
        ] = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'imageids' => $imageids,
        ]);

        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'photogallery');
        $context = \core\context\module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/photogallery:manage', $context);

        $changed = metadata_manager::set_order((int) $cm->instance, $context, $imageids);
        if ($changed) {
            // The course page mosaic follows the gallery order.
            rebuild_course_cache($course->id, true);
        }

        return ['changed' => $changed];
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'changed' => new external_value(PARAM_BOOL, 'Whether the order changed'),
        ]);
    }
}
