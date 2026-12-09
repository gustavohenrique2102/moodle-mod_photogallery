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
 * Web service that returns one page of photos for the photo viewer.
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
use mod_photogallery\local\collection;

/**
 * Returns the photos the viewer has not loaded yet, with the same rules as the gallery page.
 */
final class get_photos extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module ID'),
            'scope' => new external_value(PARAM_ALPHA, 'gallery or mosaic', VALUE_DEFAULT, collection::SCOPE_GALLERY),
            'filter' => new external_value(PARAM_ALPHA, 'all, teacher or students', VALUE_DEFAULT, 'all'),
            'groupid' => new external_value(PARAM_INT, 'Only student photos of this group when positive', VALUE_DEFAULT, 0),
            'offset' => new external_value(PARAM_INT, 'Position of the first photo, from 0', VALUE_DEFAULT, 0),
            'limit' => new external_value(PARAM_INT, 'Number of photos', VALUE_DEFAULT, 30),
        ]);
    }

    /**
     * Returns one page of photos.
     *
     * @param int $cmid Course module ID.
     * @param string $scope gallery or mosaic.
     * @param string $filter all, teacher or students.
     * @param int $groupid Group filter.
     * @param int $offset First position.
     * @param int $limit Number of photos.
     * @return array
     */
    public static function execute(
        int $cmid,
        string $scope = collection::SCOPE_GALLERY,
        string $filter = 'all',
        int $groupid = 0,
        int $offset = 0,
        int $limit = 30
    ): array {
        global $DB, $PAGE, $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'scope' => $scope,
            'filter' => $filter,
            'groupid' => $groupid,
            'offset' => $offset,
            'limit' => $limit,
        ]);

        [$course, $cm] = get_course_and_cm_from_cmid($params['cmid'], 'photogallery');
        $context = \core\context\module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/photogallery:view', $context);

        $gallery = $DB->get_record('photogallery', ['id' => $cm->instance], '*', MUST_EXIST);
        $scope = $params['scope'] === collection::SCOPE_MOSAIC ? collection::SCOPE_MOSAIC : collection::SCOPE_GALLERY;
        $filter = in_array($params['filter'], ['all', 'teacher', 'students'], true) ? $params['filter'] : 'all';
        $limit = min(collection::MAX_PAGE, max(1, $params['limit']));

        // Separate groups are enforced by the query itself; the group only narrows the list.
        $photos = new collection(
            $gallery,
            get_fast_modinfo($course)->get_cm($cm->id),
            (int) $USER->id,
            $scope,
            $filter,
            max(0, $params['groupid'])
        );
        $items = $photos->get_items(max(0, $params['offset']), $limit, $PAGE->get_renderer('core'), null);

        return [
            'total' => $photos->count(),
            'photos' => array_map(static fn(\stdClass $item): array => [
                'index' => (int) $item->index,
                'url' => (string) $item->url,
                'thumbnailurl' => (string) $item->thumbnailurl,
                'alt' => (string) $item->alt,
                'caption' => (string) $item->caption,
                'author' => (string) ($item->authorname ?? ''),
            ], $items),
        ];
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'total' => new external_value(PARAM_INT, 'Number of photos in the collection'),
            'photos' => new external_multiple_structure(new external_single_structure([
                'index' => new external_value(PARAM_INT, 'Position in the collection, from 0'),
                'url' => new external_value(PARAM_URL, 'Full photo URL'),
                'thumbnailurl' => new external_value(PARAM_RAW, 'Small preview URL, or empty'),
                'alt' => new external_value(PARAM_TEXT, 'Alternative text'),
                'caption' => new external_value(PARAM_TEXT, 'Caption'),
                'author' => new external_value(PARAM_TEXT, 'Author name for student photos'),
            ])),
        ]);
    }
}
