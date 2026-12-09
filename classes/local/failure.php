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
 * Tells a rejected file from a failure worth trying again.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\local;

/**
 * Sorts the errors of background media work.
 *
 * The plugin's own checks reject a file for good: running them again gives the
 * same answer. Anything else, such as a database, storage or lock failure, may
 * pass on a later run, so the file is kept and the task tried again.
 */
final class failure {
    /** @var string[] Plugin errors that come from the system, not from the file. */
    private const TRANSIENT_CODES = ['medialockfailed', 'zipcreatefailed'];

    /**
     * Whether an error rejects the file for good.
     *
     * @param \Throwable $exception Error.
     * @return bool
     */
    public static function is_permanent(\Throwable $exception): bool {
        return $exception instanceof \moodle_exception
            && !$exception instanceof \dml_exception
            && !$exception instanceof \file_exception
            && $exception->module === 'mod_photogallery'
            && !in_array($exception->errorcode, self::TRANSIENT_CODES, true);
    }
}
