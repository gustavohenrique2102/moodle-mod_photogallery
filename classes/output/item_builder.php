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
 * Builds template data for teacher and student photos.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\output;

use core\context\module as context_module;
use core\output\renderer_base;
use mod_photogallery\local\image_validator;
use mod_photogallery\local\submission_manager;
use mod_photogallery\local\thumbnail_manager;
use moodle_url;
use stdClass;
use stored_file;

/**
 * Turns teacher files and student submissions into one item shape.
 *
 * Every item has: key, url, thumbnailurl, alt, caption, hascaption,
 * isstudent. Student items add authorname, authorpicture, groupname,
 * timelabel, pending, edited, canedit, editurl, candelete and deleteurl.
 */
final class item_builder {
    /**
     * Builds items for the teacher photos, in display order.
     *
     * @param stored_file[] $files Teacher files in display order.
     * @param context_module $context Activity context.
     * @param string $galleryname Raw gallery name.
     * @param array $metadata Metadata indexed by pathname hash.
     * @param string|null $mode Preview size (grid or mosaic), or null for no preview.
     * @param int $firstnumber Position of the first file, for the automatic alternative text.
     * @return stdClass[]
     */
    public static function teacher_items(
        array $files,
        context_module $context,
        string $galleryname,
        array $metadata,
        ?string $mode,
        int $firstnumber = 1
    ): array {
        $files = array_values($files);
        $formattedname = text_formatter::plain($galleryname, $context);
        // Entries that are not shown (the +N in the mosaic) only reuse grid previews that
        // already exist. Originals are never used as previews: they load only when opened.
        $previews = $mode === null
            ? thumbnail_manager::get_existing_previews($files, $context, 'grid')
            : thumbnail_manager::queue_missing_for_mode($files, $context, $mode);

        $items = [];
        foreach ($files as $index => $file) {
            $record = $metadata[$file->get_pathnamehash()] ?? null;
            $caption = text_formatter::plain((string) ($record->caption ?? ''), $context);
            $alttext = text_formatter::plain((string) ($record->alttext ?? ''), $context);
            $preview = $previews[$file->get_contenthash()] ?? null;

            $items[] = (object) [
                'key' => 't' . $file->get_id(),
                'url' => self::file_url($file, 'oid'),
                'thumbnailurl' => $preview ? self::file_url($preview, 'rev') : '',
                'filename' => $file->get_filename(),
                'alt' => $alttext !== '' ? $alttext : get_string('imagealt', 'mod_photogallery', (object) [
                    'number' => $firstnumber + $index,
                    'gallery' => $formattedname,
                ]),
                'caption' => $caption,
                'hascaption' => $caption !== '',
                'isstudent' => false,
            ];
        }

        return $items;
    }

    /**
     * Builds items for student photos.
     *
     * @param stdClass[] $submissions Submission records in display order.
     * @param stdClass $gallery Gallery record.
     * @param context_module $context Activity context.
     * @param renderer_base $output Renderer used for user pictures.
     * @param int $viewerid Current user ID.
     * @param string $mode Preview size, grid or mosaic.
     * @return stdClass[]
     */
    public static function student_items(
        array $submissions,
        stdClass $gallery,
        context_module $context,
        renderer_base $output,
        int $viewerid,
        string $mode
    ): array {
        global $DB;

        if (empty($submissions)) {
            return [];
        }

        $userids = array_unique(array_map(static fn(stdClass $s): int => (int) $s->userid, $submissions));
        $userfields = \core_user\fields::for_userpic()->get_sql('', false, '', '', false)->selects;
        $users = $DB->get_records_list('user', 'id', $userids, '', $userfields);

        $groupids = array_filter(array_unique(array_map(static fn(stdClass $s): int => (int) $s->groupid, $submissions)));
        $groups = $groupids ? $DB->get_records_list('groups', 'id', $groupids, '', 'id, name') : [];

        $viewfullnames = has_capability('moodle/site:viewfullnames', $context, $viewerid);
        $cmid = $context->instanceid;

        // Photos and previews of the whole list, two queries in all.
        $ids = array_map(static fn(stdClass $s): int => (int) $s->id, $submissions);
        $files = submission_manager::get_files($context, $ids);
        $previews = submission_manager::get_thumbnails($context, $ids, $mode);

        $items = [];
        foreach ($submissions as $submission) {
            $file = $files[(int) $submission->id] ?? null;
            if (!$file instanceof stored_file || !image_validator::is_sanitised($file)) {
                continue;
            }
            $preview = $previews[(int) $submission->id] ?? null;
            $user = $users[$submission->userid] ?? null;
            $authorname = $user ? fullname($user, $viewfullnames) : get_string('unknownuser');
            $caption = text_formatter::plain((string) $submission->caption, $context);
            $alttext = text_formatter::plain((string) $submission->alttext, $context);

            $canedit = submission_manager::can_edit($gallery, $submission, $context, $viewerid);
            $isreturned = (int) $submission->status === submission_manager::STATUS_RETURNED;
            $feedback = $isreturned && ((int) $submission->userid === $viewerid
                || has_capability('mod/photogallery:moderate', $context, $viewerid))
                ? text_formatter::plain((string) $submission->feedback, $context)
                : '';
            $candelete = submission_manager::can_delete($gallery, $submission, $context, $viewerid);

            $items[] = (object) [
                'key' => 's' . $submission->id,
                'id' => (int) $submission->id,
                'url' => self::file_url($file, 'oid'),
                'thumbnailurl' => $preview ? self::file_url($preview, 'rev') : '',
                'filename' => $file->get_filename(),
                // Older photos may lack a description: the caption says more about them than the author's name.
                'alt' => $alttext !== '' ? $alttext
                    : ($caption !== '' ? $caption : get_string('studentphotoalt', 'mod_photogallery', $authorname)),
                'caption' => $caption,
                'hascaption' => $caption !== '',
                'isstudent' => true,
                'authorname' => $authorname,
                'authorpicture' => $user
                    ? $output->user_picture($user, ['size' => 32, 'link' => false, 'alttext' => false])
                    : '',
                'groupname' => isset($groups[$submission->groupid])
                    ? format_string($groups[$submission->groupid]->name, true, ['context' => $context])
                    : '',
                'timelabel' => userdate((int) $submission->timemodified, get_string('strftimedatetimeshort', 'langconfig')),
                'pending' => (int) $submission->status === submission_manager::STATUS_PENDING,
                'returned' => $isreturned,
                'feedback' => $feedback,
                'hasfeedback' => $feedback !== '',
                'edited' => !empty($submission->approvedonce),
                'canedit' => $canedit,
                'editurl' => $canedit
                    ? (new moodle_url('/mod/photogallery/submit.php', [
                        'id' => $cmid,
                        'submissionid' => $submission->id,
                    ]))->out(false)
                    : '',
                'candelete' => $candelete,
                'deleteurl' => $candelete
                    ? (new moodle_url('/mod/photogallery/submit.php', [
                        'id' => $cmid,
                        'submissionid' => $submission->id,
                        'action' => 'delete',
                    ]))->out(false)
                    : '',
            ];
        }

        return $items;
    }

    /**
     * Returns the pluginfile URL of a stored file with a cache-busting parameter.
     *
     * @param stored_file $file Stored file.
     * @param string $param Parameter name for the modification time.
     * @return string
     */
    private static function file_url(stored_file $file, string $param): string {
        $url = moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $file->get_itemid(),
            $file->get_filepath(),
            $file->get_filename(),
            false
        );
        $url->param($param, $file->get_timemodified());

        return $url->out(false);
    }
}
