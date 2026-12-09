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
 * Behat data generator for the photo gallery.
 *
 * @package   mod_photogallery
 * @category  test
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_photogallery_generator extends behat_generator_base {
    /**
     * Entities that can be created in Behat scenarios.
     *
     * Example: Given the following "mod_photogallery > submissions" exist:
     *   | gallery | user     | caption | status  | group |
     *   | G1      | student1 | Hello   | pending | GA    |
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'submissions' => [
                'singular' => 'submission',
                'datagenerator' => 'submission',
                'required' => ['gallery', 'user'],
                'switchids' => ['gallery' => 'photogalleryid', 'user' => 'userid', 'group' => 'groupid'],
            ],
        ];
    }

    /**
     * Turns a gallery idnumber into its instance ID.
     *
     * @param string $idnumber Activity ID number.
     * @return int
     */
    protected function get_gallery_id(string $idnumber): int {
        $cm = $this->get_cm_by_activity_name('photogallery', $idnumber);

        return (int) $cm->instance;
    }

    /**
     * Turns a readable status into its value.
     *
     * @param array $data Row data.
     * @return array
     */
    protected function preprocess_submission(array $data): array {
        if (isset($data['status']) && !is_numeric($data['status'])) {
            $data['status'] = match ($data['status']) {
                'pending' => \mod_photogallery\local\submission_manager::STATUS_PENDING,
                'returned' => \mod_photogallery\local\submission_manager::STATUS_RETURNED,
                default => \mod_photogallery\local\submission_manager::STATUS_PUBLISHED,
            };
        }

        return $data;
    }
}
