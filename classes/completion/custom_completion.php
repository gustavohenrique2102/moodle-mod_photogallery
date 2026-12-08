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
 * Custom completion rules of the photo gallery.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\completion;

use core_completion\activity_custom_completion;
use mod_photogallery\local\submission_manager;

/**
 * Completes the activity when a student has enough published photos.
 *
 * Pending and returned photos do not count, so with approval required the
 * teacher decides when a photo counts.
 */
class custom_completion extends activity_custom_completion {
    /**
     * Returns the completion state of one rule for the user.
     *
     * @param string $rule Rule name.
     * @return int COMPLETION_COMPLETE or COMPLETION_INCOMPLETE.
     */
    public function get_state(string $rule): int {
        $this->validate_rule($rule);

        $required = (int) ($this->cm->customdata['customcompletionrules']['completionsubmissions'] ?? 0);
        $published = submission_manager::count_published_for_user((int) $this->cm->instance, $this->userid);

        return $published >= $required ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    /**
     * Returns the rules this activity defines.
     *
     * @return string[]
     */
    public static function get_defined_custom_rules(): array {
        return ['completionsubmissions'];
    }

    /**
     * Returns the descriptions of the rules.
     *
     * @return array Rule name => description.
     */
    public function get_custom_rule_descriptions(): array {
        $required = (int) ($this->cm->customdata['customcompletionrules']['completionsubmissions'] ?? 0);

        return [
            'completionsubmissions' => get_string('completiondetail:submissions', 'mod_photogallery', $required),
        ];
    }

    /**
     * Returns the display order of the completion conditions.
     *
     * @return string[]
     */
    public function get_sort_order(): array {
        return ['completionview', 'completionsubmissions'];
    }
}
