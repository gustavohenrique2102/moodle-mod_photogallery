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
 * Builds the contents of the gallery ZIP download.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\local;

use core\context\module as context_module;
use stdClass;
use stored_file;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/photogallery/lib.php');

/**
 * Lists the files of a gallery download.
 *
 * The archive has a folder for the teacher photographs, numbered in display
 * order, a folder for the published student photos the user can see, and a
 * CSV file with the author and caption of every photograph.
 */
final class zip_exporter {
    /** @var int Most files in one download. */
    public const MAX_FILES = 1000;

    /** @var int Most bytes of photographs in one download (2 GB). */
    public const MAX_BYTES = 2147483648;

    /**
     * Checks an archive against the download limits before it is built.
     *
     * @param array $entries Entries from get_entries().
     * @return string|null Name of the string that explains the refusal, or null when it fits.
     */
    public static function check_limits(array $entries): ?string {
        $files = 0;
        $bytes = 0;
        foreach ($entries as $entry) {
            if ($entry instanceof stored_file) {
                $files++;
                $bytes += (int) $entry->get_filesize();
            }
        }
        if ($files > self::MAX_FILES || $bytes > self::MAX_BYTES) {
            return 'ziptoolarge';
        }

        return null;
    }

    /**
     * Makes a CSV cell safe to open in a spreadsheet.
     *
     * A cell that starts with =, +, - or @ (after spaces, or with a tab or line
     * break first) would run as a formula, so it gets an apostrophe in front.
     *
     * @param string $value Cell value.
     * @return string
     */
    public static function csv_cell(string $value): string {
        if (preg_match('/^(?:[\t\r\n]|[\s\x{FEFF}]*[=+\-@])/u', $value)) {
            return "'" . $value;
        }

        return $value;
    }
    /**
     * Returns the archive entries, path => stored file or [contents].
     *
     * @param stdClass $gallery Gallery record.
     * @param \cm_info $cm Course module.
     * @param int $userid User downloading.
     * @param int $groupfilter Only this group when positive.
     * @return array
     */
    public static function get_entries(stdClass $gallery, \cm_info $cm, int $userid, int $groupfilter = 0): array {
        $context = context_module::instance($cm->id);
        $entries = [];
        $rows = [];
        $teacherfolder = get_string('zipfolderteacher', 'mod_photogallery');
        $classfolder = get_string('zipfolderclass', 'mod_photogallery');

        $metadata = photogallery_get_image_metadata((int) $gallery->id);
        $files = array_values(photogallery_get_display_images($context, (int) $gallery->id, $metadata));
        $digits = max(2, strlen((string) count($files)));
        foreach ($files as $index => $file) {
            $name = str_pad((string) ($index + 1), $digits, '0', STR_PAD_LEFT) . ' - ' . $file->get_filename();
            $path = self::unique_path($entries, $teacherfolder . '/' . clean_filename($name));
            $entries[$path] = $file;
            $record = $metadata[$file->get_pathnamehash()] ?? null;
            $rows[] = [$path, '', (string) ($record->caption ?? ''), (string) ($record->alttext ?? '')];
        }

        $submissions = submission_manager::get_visible(
            $gallery,
            $cm,
            $userid,
            $groupfilter,
            submission_manager::STATUS_PUBLISHED
        );
        $files = submission_manager::get_files($context, array_keys($submissions));
        $authors = self::get_authors($submissions);
        $viewfullnames = has_capability('moodle/site:viewfullnames', $context, $userid);
        foreach (array_reverse($submissions, true) as $submission) {
            $file = $files[(int) $submission->id] ?? null;
            if (!$file instanceof stored_file || !image_validator::is_sanitised($file)) {
                continue;
            }
            $author = isset($authors[$submission->userid])
                ? fullname($authors[$submission->userid], $viewfullnames)
                : get_string('unknownuser');
            $extension = pathinfo($file->get_filename(), PATHINFO_EXTENSION);
            $name = clean_filename($author) . ($extension !== '' ? '.' . strtolower($extension) : '');
            $path = self::unique_path($entries, $classfolder . '/' . $name);
            $entries[$path] = $file;
            $rows[] = [$path, $author, (string) $submission->caption, (string) $submission->alttext];
        }

        if ($rows) {
            $entries[get_string('zipcaptionsfile', 'mod_photogallery')] = [self::csv($rows)];
        }

        return $entries;
    }

    /**
     * Returns the ZIP file name for a gallery.
     *
     * @param stdClass $gallery Gallery record.
     * @param context_module $context Activity context.
     * @return string
     */
    public static function get_filename(stdClass $gallery, context_module $context): string {
        $name = clean_filename(format_string($gallery->name, true, ['context' => $context, 'escape' => false]));

        return ($name !== '' ? $name : 'photogallery') . '.zip';
    }

    /**
     * Loads the authors of the submissions.
     *
     * @param stdClass[] $submissions Submission records.
     * @return stdClass[] Users indexed by ID.
     */
    private static function get_authors(array $submissions): array {
        global $DB;

        if (!$submissions) {
            return [];
        }
        $userids = array_unique(array_map(static fn(stdClass $s): int => (int) $s->userid, $submissions));
        $fields = \core_user\fields::for_name()->get_sql('', false, '', '', false)->selects;

        return $DB->get_records_list('user', 'id', $userids, '', 'id, ' . $fields);
    }

    /**
     * Adds " (2)", " (3)"... before the extension until the path is free.
     *
     * @param array $entries Entries so far.
     * @param string $path Wanted path.
     * @return string
     */
    private static function unique_path(array $entries, string $path): string {
        if (!array_key_exists($path, $entries)) {
            return $path;
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $base = $extension !== '' ? substr($path, 0, -strlen($extension) - 1) : $path;
        for ($number = 2;; $number++) {
            $candidate = $base . ' (' . $number . ')' . ($extension !== '' ? '.' . $extension : '');
            if (!array_key_exists($candidate, $entries)) {
                return $candidate;
            }
        }
    }

    /**
     * Builds the captions CSV, with a byte order mark so spreadsheets read UTF-8.
     *
     * @param array $rows Rows of file, author, caption and alternative text.
     * @return string
     */
    private static function csv(array $rows): string {
        $handle = fopen('php://temp', 'w+');
        fputcsv($handle, [
            get_string('zipcolumnfile', 'mod_photogallery'),
            get_string('zipcolumnauthor', 'mod_photogallery'),
            get_string('zipcolumncaption', 'mod_photogallery'),
            get_string('zipcolumnalttext', 'mod_photogallery'),
        ], ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($handle, array_map([self::class, 'csv_cell'], $row), ',', '"', '');
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return "\xEF\xBB\xBF" . $csv;
    }
}
