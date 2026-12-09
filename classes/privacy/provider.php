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
 * Privacy provider for the Photo gallery activity.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_photogallery\local\submission_manager;

/**
 * Exports and deletes the photos students add to a gallery.
 *
 * Teacher photos are course content and are not linked to a user.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** Export labels for each submission status. */
    private const STATUS_STRINGS = [
        submission_manager::STATUS_PENDING => 'privacy:statuspending',
        submission_manager::STATUS_PUBLISHED => 'privacy:statuspublished',
        submission_manager::STATUS_RETURNED => 'privacy:statusreturned',
    ];

    /**
     * Describes the personal data stored by the plugin.
     *
     * @param collection $collection Collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('photogallery_submission', [
            'userid' => 'privacy:metadata:photogallery_submission:userid',
            'groupid' => 'privacy:metadata:photogallery_submission:groupid',
            'caption' => 'privacy:metadata:photogallery_submission:caption',
            'alttext' => 'privacy:metadata:photogallery_submission:alttext',
            'status' => 'privacy:metadata:photogallery_submission:status',
            'feedback' => 'privacy:metadata:photogallery_submission:feedback',
            'timecreated' => 'privacy:metadata:photogallery_submission:timecreated',
            'timemodified' => 'privacy:metadata:photogallery_submission:timemodified',
        ], 'privacy:metadata:photogallery_submission');

        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:core_files');

        return $collection;
    }

    /**
     * Returns the galleries where the user added photos.
     *
     * @param int $userid User ID.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $sql = "SELECT ctx.id
                  FROM {photogallery_submission} s
                  JOIN {course_modules} cm ON cm.instance = s.photogalleryid
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :contextlevel
                 WHERE s.userid = :userid";

        $contextlist = new contextlist();
        $contextlist->add_from_sql($sql, [
            'modname' => 'photogallery',
            'contextlevel' => CONTEXT_MODULE,
            'userid' => $userid,
        ]);

        return $contextlist;
    }

    /**
     * Returns the users who added photos to a gallery.
     *
     * @param userlist $userlist List to fill.
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \core\context\module) {
            return;
        }

        $sql = "SELECT s.userid
                  FROM {photogallery_submission} s
                  JOIN {course_modules} cm ON cm.instance = s.photogalleryid
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                 WHERE cm.id = :cmid";

        $userlist->add_from_sql('userid', $sql, ['modname' => 'photogallery', 'cmid' => $context->instanceid]);
    }

    /**
     * Exports the photos and texts of a user.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        $userid = (int) $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            $galleryid = self::get_gallery_id($context);
            if ($galleryid === null) {
                continue;
            }

            $submissions = $DB->get_records(
                'photogallery_submission',
                ['photogalleryid' => $galleryid, 'userid' => $userid],
                'id ASC'
            );
            if (empty($submissions)) {
                continue;
            }

            helper::export_context_files($context, $contextlist->get_user());
            $contextdata = helper::get_context_data($context, $contextlist->get_user());
            writer::with_context($context)->export_data([], $contextdata);

            foreach ($submissions as $submission) {
                $subcontext = [get_string('privacy:submissionspath', 'mod_photogallery'), $submission->id];
                writer::with_context($context)
                    ->export_data($subcontext, (object) [
                        'caption' => $submission->caption,
                        'alttext' => $submission->alttext,
                        'status' => get_string(self::STATUS_STRINGS[(int) $submission->status]
                            ?? 'privacy:statuspending', 'mod_photogallery'),
                        'feedback' => (string) ($submission->feedback ?? ''),
                        'timecreated' => transform::datetime($submission->timecreated),
                        'timemodified' => transform::datetime($submission->timemodified),
                    ])
                    ->export_area_files($subcontext, 'mod_photogallery', submission_manager::FILEAREA, $submission->id);
            }
        }
    }

    /**
     * Deletes every student photo of a gallery.
     *
     * @param \context $context Activity context.
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        $galleryid = self::get_gallery_id($context);
        if ($galleryid === null) {
            return;
        }

        submission_manager::delete_all_for_gallery($galleryid, $context);
        self::delete_prepared_downloads($context);
    }

    /**
     * Deletes the prepared downloads of a gallery, which may hold copies of the deleted photos.
     *
     * They can be prepared again at any time with the remaining photos.
     *
     * @param \context $context Activity context.
     * @return void
     */
    private static function delete_prepared_downloads(\context $context): void {
        get_file_storage()->delete_area_files($context->id, 'mod_photogallery', \mod_photogallery\local\zip_exporter::FILEAREA);
    }

    /**
     * Deletes the photos of one user in the approved galleries.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int) $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            self::delete_for_users($context, [$userid]);
        }
    }

    /**
     * Deletes the photos of several users in one gallery.
     *
     * @param approved_userlist $userlist Approved users.
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::delete_for_users($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Deletes records and files of some users in one gallery.
     *
     * @param \context $context Activity context.
     * @param int[] $userids Users.
     * @return void
     */
    private static function delete_for_users(\context $context, array $userids): void {
        global $DB;

        $galleryid = self::get_gallery_id($context);
        if ($galleryid === null || empty($userids)) {
            return;
        }

        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['galleryid'] = $galleryid;
        $select = "photogalleryid = :galleryid AND userid {$insql}";

        foreach ($DB->get_fieldset_select('photogallery_submission', 'id', $select, $params) as $submissionid) {
            submission_manager::delete_files($context, (int) $submissionid);
        }
        $DB->delete_records_select('photogallery_submission', $select, $params);
        self::delete_prepared_downloads($context);
    }

    /**
     * Returns the gallery ID of a module context, or null for other contexts.
     *
     * @param \context $context Context.
     * @return int|null
     */
    private static function get_gallery_id(\context $context): ?int {
        if (!$context instanceof \core\context\module) {
            return null;
        }

        $cm = get_coursemodule_from_id('photogallery', $context->instanceid);

        return $cm ? (int) $cm->instance : null;
    }
}
