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
 * Plain-text formatting for values rendered by Mustache.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\output;

/**
 * Formats user text once, leaving HTML escaping to the template engine.
 */
final class text_formatter {
    /**
     * Applies Moodle filters and returns unescaped plain text.
     *
     * format_string() returns HTML-escaped text. Passing that to a {{variable}}
     * escapes it a second time, so "A & B" would be displayed as "A &amp; B".
     *
     * @param string $text Raw stored text.
     * @param \context $context Context used by filters.
     * @return string Plain text that must still be escaped on output.
     */
    public static function plain(string $text, \context $context): string {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        $formatted = format_string($text, true, [
            'context' => $context,
            'escape' => false,
        ]);

        return trim(html_entity_decode(
            strip_tags($formatted),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        ));
    }
}
