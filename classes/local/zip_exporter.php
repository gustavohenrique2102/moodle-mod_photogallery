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

    /** @var string File area of the prepared downloads, one item per user. */
    public const FILEAREA = 'export';

    /** @var int Seconds a prepared download is kept. */
    public const KEEP_FOR = DAYSECS;

    /** @var string Name of the file listing what a prepared download holds, next to it. */
    public const MANIFEST = 'manifest.json';

    /** @var int Most downloads of one activity waiting to be prepared at once. */
    public const MAX_QUEUED = 5;

    /** @var string Condition on task_adhoc for tasks Moodle has not given up on after repeated failures. */
    public const LIVE_TASK = '(attemptsavailable IS NULL OR attemptsavailable > 0)';

    /** @var int Most old files deleted by one cleanup run. */
    public const CLEANUP_LIMIT = 2000;

    /** @var int Seconds to wait for another request on the same downloads. */
    private const LOCK_TIMEOUT = 10;

    /** @var int Times the worker builds an archive again when the gallery changed meanwhile. */
    private const BUILD_ATTEMPTS = 3;

    /**
     * Asks for a download to be prepared in the background.
     *
     * @param \cm_info $cm Course module.
     * @param int $userid User downloading.
     * @param int $groupfilter Only this group when positive.
     * @return void
     */
    public static function queue(\cm_info $cm, int $userid, int $groupfilter): void {
        $task = new \mod_photogallery\task\prepare_download();
        $task->set_userid($userid);
        $task->set_custom_data((object) ['cmid' => (int) $cm->id, 'groupid' => max(0, $groupfilter)]);
        // The same request twice is queued once.
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Whether a download for this user and group is waiting to be prepared.
     *
     * @param \cm_info $cm Course module.
     * @param int $userid User downloading.
     * @param int $groupfilter Group.
     * @return bool
     */
    public static function is_queued(\cm_info $cm, int $userid, int $groupfilter): bool {
        global $DB;

        return $DB->record_exists_select(
            'task_adhoc',
            'classname = :classname AND userid = :userid AND ' . self::LIVE_TASK
                . ' AND ' . $DB->sql_compare_text('customdata', 255) . ' = :customdata',
            [
                'classname' => '\\' . \mod_photogallery\task\prepare_download::class,
                'userid' => $userid,
                'customdata' => json_encode((object) ['cmid' => (int) $cm->id, 'groupid' => max(0, $groupfilter)]),
            ]
        );
    }

    /**
     * Returns the prepared download of a user for a group, if it is still kept.
     *
     * @param context_module $context Activity context.
     * @param int $userid User.
     * @param int $groupfilter Group.
     * @return stored_file|null
     */
    public static function get_prepared(context_module $context, int $userid, int $groupfilter): ?stored_file {
        $files = get_file_storage()->get_area_files(
            $context->id,
            'mod_photogallery',
            self::FILEAREA,
            $userid,
            'timecreated DESC, id DESC',
            false
        );
        $prefix = self::group_path($groupfilter);
        foreach ($files as $file) {
            if (
                $file->get_filename() !== self::MANIFEST
                && str_starts_with($file->get_filepath(), $prefix)
                && (int) $file->get_timecreated() > time() - self::KEEP_FOR
            ) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Builds the archive and keeps it for the user.
     *
     * @param stdClass $gallery Gallery record.
     * @param \cm_info $cm Course module.
     * @param int $userid User downloading.
     * @param int $groupfilter Only this group when positive.
     * @return stored_file
     * @throws \moodle_exception When there is nothing to download or the limits are exceeded,
     *     or medialockfailed when another build of the same user is still running.
     */
    public static function prepare(stdClass $gallery, \cm_info $cm, int $userid, int $groupfilter): stored_file {
        // One build at a time per user and activity: two builds checked together
        // would each remove the other. A second one waits, or fails with
        // medialockfailed and its task runs again later.
        $lock = self::lock('build:' . $cm->id . ':' . $userid);
        try {
            return self::build_checked($gallery, $cm, $userid, $groupfilter);
        } finally {
            $lock->release();
        }
    }

    /**
     * Builds until a build passes its final check, then keeps it.
     *
     * Called with the user's build lock held.
     *
     * @param stdClass $gallery Gallery record.
     * @param \cm_info $cm Course module.
     * @param int $userid User downloading.
     * @param int $groupfilter Only this group when positive.
     * @return stored_file
     */
    private static function build_checked(stdClass $gallery, \cm_info $cm, int $userid, int $groupfilter): stored_file {
        for ($attempt = 1;; $attempt++) {
            $file = self::build($gallery, $cm, $userid, $groupfilter);
            // Checked after it is stored: a photo withdrawn while the archive was built
            // either shows up here, or its withdrawal deletes the stored archive.
            if (self::is_current($file, $cm, $userid)) {
                self::promote($file, $cm, $userid);
                return $file;
            }
            self::delete_prepared($file);
            if ($attempt >= self::BUILD_ATTEMPTS) {
                throw new \moodle_exception('downloadoutdated', 'mod_photogallery');
            }
        }
    }

    /**
     * Keeps a checked build as the user's only prepared download.
     *
     * The earlier builds stay until a new one has passed the final check, so a
     * failed rebuild never leaves the user without a valid download.
     *
     * @param stored_file $file Checked build.
     * @param \cm_info $cm Course module.
     * @param int $userid Owner.
     * @return void
     */
    private static function promote(stored_file $file, \cm_info $cm, int $userid): void {
        $lock = self::lock('publish:' . $cm->id . ':' . $userid);
        try {
            get_file_storage()->delete_area_files_select(
                $file->get_contextid(),
                'mod_photogallery',
                self::FILEAREA,
                '= :itemid AND filepath <> :path',
                ['itemid' => $userid, 'path' => $file->get_filepath()]
            );
        } finally {
            $lock->release();
        }
    }

    /**
     * Builds the archive and its manifest and stores them for the user.
     *
     * Each build goes to a folder of its own, with a manifest that names the
     * exact archive, so a check never pairs one build's manifest with another
     * build's archive. Earlier builds are removed by {@see self::promote()}.
     *
     * @param stdClass $gallery Gallery record.
     * @param \cm_info $cm Course module.
     * @param int $userid User downloading.
     * @param int $groupfilter Only this group when positive.
     * @return stored_file
     */
    private static function build(stdClass $gallery, \cm_info $cm, int $userid, int $groupfilter): stored_file {
        $context = context_module::instance($cm->id);
        $manifest = null;
        $entries = self::get_entries($gallery, $cm, $userid, $groupfilter, $manifest);
        if (!$entries) {
            throw new \moodle_exception('zipnothing', 'mod_photogallery');
        }
        $limit = self::check_limits($entries);
        if ($limit !== null) {
            throw new \moodle_exception($limit, 'mod_photogallery', '', (object) [
                'files' => self::MAX_FILES,
                'size' => display_size(self::MAX_BYTES),
            ]);
        }

        $zippath = make_request_directory() . '/gallery.zip';
        if (!get_file_packer('application/zip')->archive_to_pathname($entries, $zippath)) {
            throw new \moodle_exception('zipcreatefailed', 'mod_photogallery');
        }
        $manifest['archivehash'] = \file_storage::hash_from_path($zippath);

        $fs = get_file_storage();
        $path = self::group_path($groupfilter) . time() . '-' . random_string(10) . '/';
        $record = [
            'contextid' => $context->id,
            'component' => 'mod_photogallery',
            'filearea' => self::FILEAREA,
            'itemid' => $userid,
            'filepath' => $path,
            'userid' => $userid,
        ];
        try {
            // The manifest first: a folder with no archive yet is never offered.
            $fs->create_file_from_string($record + ['filename' => self::MANIFEST], json_encode($manifest));
            $file = $fs->create_file_from_pathname($record + ['filename' => self::get_filename($gallery, $context)], $zippath);
        } finally {
            @unlink($zippath);
        }

        return $file;
    }

    /**
     * Takes a lock on the downloads of an activity.
     *
     * @param string $key What is locked.
     * @return \core\lock\lock
     * @throws \moodle_exception medialockfailed when another request holds it too long.
     */
    private static function lock(string $key): \core\lock\lock {
        $lock = \core\lock\lock_config::get_lock_factory('mod_photogallery_export')->get_lock($key, self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new \moodle_exception('medialockfailed', 'mod_photogallery');
        }

        return $lock;
    }

    /**
     * Whether a prepared download still matches what its user may download.
     *
     * The manifest must name this exact archive. Every photo in it must still
     * be in the gallery with the same content, author name, caption and
     * alternative text, every student photo must still be published and
     * visible to the user, groups included, and full names need the right to
     * see them.
     *
     * @param stored_file $file Prepared download.
     * @param \cm_info $cm Course module, as seen by the user.
     * @param int $userid Owner of the download.
     * @return bool
     */
    public static function is_current(stored_file $file, \cm_info $cm, int $userid): bool {
        global $DB;

        $context = context_module::instance($cm->id);
        if (
            (int) $file->get_itemid() !== $userid
            || (int) $file->get_contextid() !== (int) $context->id
            || $file->get_filename() === self::MANIFEST
            || !has_capability('mod/photogallery:downloadall', $context, $userid)
        ) {
            return false;
        }
        $manifestfile = get_file_storage()->get_file(
            $context->id,
            'mod_photogallery',
            self::FILEAREA,
            $userid,
            $file->get_filepath(),
            self::MANIFEST
        );
        $manifest = $manifestfile ? json_decode($manifestfile->get_content(), true) : null;
        if (
            !is_array($manifest)
            || !isset($manifest['archivehash'], $manifest['groupid'], $manifest['fullnames'], $manifest['teacher'])
            || !isset($manifest['submissions'])
            || !hash_equals((string) $manifest['archivehash'], $file->get_contenthash())
        ) {
            return false;
        }

        $fullnames = (bool) $manifest['fullnames'];
        if ($fullnames && !has_capability('moodle/site:viewfullnames', $context, $userid)) {
            return false;
        }
        $groupid = (int) $manifest['groupid'];
        if (
            $groupid > 0
            && groups_get_activity_groupmode($cm) == SEPARATEGROUPS
            && !has_capability('moodle/site:accessallgroups', $context, $userid)
            && !groups_is_member($groupid, $userid)
        ) {
            return false;
        }

        $teacher = (array) $manifest['teacher'];
        if ($teacher) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($teacher), SQL_PARAMS_NAMED, 'hash');
            $params['contextid'] = $context->id;
            $current = $DB->get_records_select_menu(
                'files',
                "contextid = :contextid AND pathnamehash {$insql}",
                $params,
                '',
                'pathnamehash, contenthash'
            );
            $metadata = photogallery_get_image_metadata((int) $cm->instance);
            foreach ($teacher as $pathnamehash => $expected) {
                $record = $metadata[$pathnamehash] ?? null;
                $revision = self::revision('', (string) ($record->caption ?? ''), (string) ($record->alttext ?? ''));
                if ($expected !== [$current[$pathnamehash] ?? null, $revision]) {
                    return false;
                }
            }
        }

        $submissions = (array) $manifest['submissions'];
        if ($submissions) {
            $visible = submission_manager::get_visible(
                (object) ['id' => (int) $cm->instance],
                $cm,
                $userid,
                $groupid,
                submission_manager::STATUS_PUBLISHED,
                0,
                0,
                false,
                array_keys($submissions)
            );
            $files = submission_manager::get_files($context, array_keys($visible));
            $authors = self::get_authors($visible);
            foreach ($submissions as $submissionid => $expected) {
                $submission = $visible[(int) $submissionid] ?? null;
                $photo = $files[(int) $submissionid] ?? null;
                if (!$submission || !$photo) {
                    return false;
                }
                $revision = self::revision(
                    self::author_name($authors, $submission, $fullnames),
                    (string) $submission->caption,
                    (string) $submission->alttext
                );
                if ($expected !== [$photo->get_contenthash(), $revision]) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Fingerprint of the words exported with a photo.
     *
     * @param string $author Author name as written in the archive.
     * @param string $caption Caption.
     * @param string $alttext Alternative text.
     * @return string
     */
    private static function revision(string $author, string $caption, string $alttext): string {
        return sha1(json_encode([$author, $caption, $alttext]));
    }

    /**
     * Name of a photo's author as written in the archive.
     *
     * @param stdClass[] $authors Users indexed by ID.
     * @param stdClass $submission Submission record.
     * @param bool $fullnames Whether full names are shown.
     * @return string
     */
    private static function author_name(array $authors, stdClass $submission, bool $fullnames): string {
        return isset($authors[$submission->userid])
            ? fullname($authors[$submission->userid], $fullnames)
            : get_string('unknownuser');
    }

    /**
     * Deletes a prepared download and its manifest.
     *
     * @param stored_file $file Prepared download.
     * @return void
     */
    public static function delete_prepared(stored_file $file): void {
        get_file_storage()->delete_area_files_select(
            $file->get_contextid(),
            'mod_photogallery',
            self::FILEAREA,
            '= :itemid AND filepath = :path',
            ['itemid' => $file->get_itemid(), 'path' => $file->get_filepath()]
        );
    }

    /**
     * Deletes every prepared download of an activity.
     *
     * Called when a photo leaves the gallery or changes, so no archive keeps it.
     *
     * @param \context $context Activity context.
     * @return void
     */
    public static function delete_all(\context $context): void {
        get_file_storage()->delete_area_files($context->id, 'mod_photogallery', self::FILEAREA);
    }

    /**
     * Deletes prepared downloads older than {@see self::KEEP_FOR}, a bounded number per run.
     *
     * @return int Files deleted.
     */
    public static function delete_expired(): int {
        global $DB;

        $records = $DB->get_records_select(
            'files',
            "component = 'mod_photogallery' AND filearea = :area AND filename <> '.' AND timecreated < :before",
            ['area' => self::FILEAREA, 'before' => time() - self::KEEP_FOR],
            'id ASC',
            'id',
            0,
            self::CLEANUP_LIMIT
        );

        return self::delete_files_by_id(array_keys($records));
    }

    /**
     * Deletes ZIP files of teacher imports that no task will import any more.
     *
     * A file stays while its import task is waiting or being tried again; once
     * Moodle gives up on the task after repeated failures, the file is removed
     * a day after it was uploaded. A bounded number is handled per run.
     *
     * @param int $limit Most files examined in this run.
     * @return int Files deleted.
     */
    public static function delete_abandoned_imports(int $limit = self::CLEANUP_LIMIT): int {
        global $DB;

        // The scan goes on from where the last run stopped, so files still
        // waiting for their task cannot hold back the ones after them.
        $afterid = (int) get_config('mod_photogallery', 'importcleanupafterid');
        $records = $DB->get_records_select(
            'files',
            "component = 'mod_photogallery' AND filearea = :area AND filename <> '.' AND timecreated < :before
             AND id > :afterid",
            ['area' => \mod_photogallery\task\import_zip::FILEAREA, 'before' => time() - DAYSECS, 'afterid' => $afterid],
            'id ASC',
            'id',
            0,
            $limit
        );
        // A short batch reached the end: the next run starts again from the beginning.
        set_config(
            'importcleanupafterid',
            count($records) < $limit ? 0 : max(array_keys($records)),
            'mod_photogallery'
        );
        if (!$records) {
            return 0;
        }

        // The files the import tasks still waiting will read, in one query.
        $waiting = [];
        $tasks = $DB->get_recordset_select(
            'task_adhoc',
            'classname = :classname AND ' . self::LIVE_TASK,
            ['classname' => '\\' . \mod_photogallery\task\import_zip::class],
            '',
            'id, customdata'
        );
        foreach ($tasks as $task) {
            $data = json_decode((string) $task->customdata);
            if (isset($data->fileid)) {
                $waiting[(int) $data->fileid] = true;
            }
        }
        $tasks->close();

        return self::delete_files_by_id(array_diff(array_keys($records), array_keys($waiting)));
    }

    /**
     * Deletes stored files by ID.
     *
     * @param int[] $ids File IDs.
     * @return int Files deleted.
     */
    private static function delete_files_by_id(array $ids): int {
        $fs = get_file_storage();
        $deleted = 0;
        foreach ($ids as $id) {
            $file = $fs->get_file_by_id((int) $id);
            if ($file) {
                $file->delete();
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Folder of the prepared download for a group.
     *
     * @param int $groupfilter Group, 0 for all.
     * @return string
     */
    private static function group_path(int $groupfilter): string {
        return '/' . max(0, $groupfilter) . '/';
    }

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
     * Checks a download request against the limits before anything is built.
     *
     * Uses counts and sizes from the database, so a refused request costs a
     * few queries. Teacher photos are few and come from one file area. The
     * worker checks the limits again on what it actually packs.
     *
     * @param stdClass $gallery Gallery record.
     * @param \cm_info $cm Course module.
     * @param int $userid User downloading.
     * @param int $groupfilter Only this group when positive.
     * @return string|null Name of the string that explains the refusal, or null when it may be queued.
     */
    public static function precheck(stdClass $gallery, \cm_info $cm, int $userid, int $groupfilter): ?string {
        $context = context_module::instance($cm->id);
        $teacher = photogallery_get_display_images($context, (int) $gallery->id);
        [$files, $bytes] = submission_manager::measure_visible(
            $gallery,
            $cm,
            $userid,
            $groupfilter,
            submission_manager::STATUS_PUBLISHED
        );
        $files += count($teacher);
        foreach ($teacher as $file) {
            $bytes += (int) $file->get_filesize();
        }
        if ($files === 0) {
            return 'zipnothing';
        }
        if ($files > self::MAX_FILES || $bytes > self::MAX_BYTES) {
            return 'ziptoolarge';
        }
        return null;
    }

    /**
     * Queues a download unless the activity already has too many waiting.
     *
     * The check and the queueing happen under one lock per activity, so
     * requests at the same moment cannot share the last place.
     *
     * @param \cm_info $cm Course module.
     * @param int $userid User downloading.
     * @param int $groupfilter Group.
     * @return string|null downloadbusy when refused, null when queued or already waiting.
     */
    public static function queue_if_allowed(\cm_info $cm, int $userid, int $groupfilter): ?string {
        global $DB;

        $lock = self::lock('queue:' . $cm->id);
        try {
            if (self::is_queued($cm, $userid, $groupfilter)) {
                return null;
            }
            $queued = $DB->count_records_select(
                'task_adhoc',
                'classname = :classname AND ' . self::LIVE_TASK . ' AND ' . $DB->sql_like('customdata', ':customdata'),
                [
                    'classname' => '\\' . \mod_photogallery\task\prepare_download::class,
                    'customdata' => '{"cmid":' . (int) $cm->id . ',%',
                ]
            );
            if ($queued >= self::MAX_QUEUED) {
                return 'downloadbusy';
            }
            self::queue($cm, $userid, $groupfilter);
        } finally {
            $lock->release();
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
     * @param array|null $manifest Set to the photos included, for {@see self::is_current()}.
     * @return array
     */
    public static function get_entries(
        stdClass $gallery,
        \cm_info $cm,
        int $userid,
        int $groupfilter = 0,
        ?array &$manifest = null
    ): array {
        $context = context_module::instance($cm->id);
        $entries = [];
        $rows = [];
        $viewfullnames = has_capability('moodle/site:viewfullnames', $context, $userid);
        $manifest = [
            'groupid' => max(0, $groupfilter),
            'fullnames' => $viewfullnames,
            'teacher' => [],
            'submissions' => [],
        ];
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
            $caption = (string) ($record->caption ?? '');
            $alttext = (string) ($record->alttext ?? '');
            $manifest['teacher'][$file->get_pathnamehash()] = [
                $file->get_contenthash(),
                self::revision('', $caption, $alttext),
            ];
            $rows[] = [$path, '', $caption, $alttext];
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
        foreach (array_reverse($submissions, true) as $submission) {
            $file = $files[(int) $submission->id] ?? null;
            if (!$file instanceof stored_file || !image_validator::is_sanitised($file)) {
                continue;
            }
            $author = self::author_name($authors, $submission, $viewfullnames);
            $extension = pathinfo($file->get_filename(), PATHINFO_EXTENSION);
            $name = clean_filename($author) . ($extension !== '' ? '.' . strtolower($extension) : '');
            $path = self::unique_path($entries, $classfolder . '/' . $name);
            $entries[$path] = $file;
            $manifest['submissions'][(int) $submission->id] = [
                $file->get_contenthash(),
                self::revision($author, (string) $submission->caption, (string) $submission->alttext),
            ];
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
