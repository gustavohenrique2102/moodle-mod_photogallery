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

namespace mod_photogallery;

use mod_photogallery\local\submission_manager;
use mod_photogallery\local\zip_exporter;

/**
 * Tests for the gallery ZIP download.
 *
 * @package   mod_photogallery
 * @category  test
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_photogallery\local\zip_exporter
 */
#[\PHPUnit\Framework\Attributes\Group('mod_photogallery')]
#[\PHPUnit\Framework\Attributes\CoversClass(zip_exporter::class)]
final class zip_exporter_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \mod_photogallery_generator Plugin generator. */
    private \mod_photogallery_generator $generator;

    /**
     * Prepares a course for every test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_photogallery');
    }

    /**
     * Teacher photos are numbered, only published student photos are included,
     * repeated names stay apart and the CSV lists every photo.
     */
    public function test_entries(): void {
        [$gallery, $cm] = $this->create_gallery(['b.png', 'a.png'], ['requireapproval' => 1]);
        $ana = $this->getDataGenerator()->create_and_enrol($this->course, 'student', [
            'firstname' => 'Ana',
            'lastname' => 'Lima',
        ]);
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $first = $this->generator->create_submission([
            'photogalleryid' => $gallery->id,
            'userid' => $ana->id,
            'caption' => 'Me, "at home"',
        ]);
        $second = $this->generator->create_submission([
            'photogalleryid' => $gallery->id,
            'userid' => $ana->id,
            'filename' => 'second.png',
            'content' => \mod_photogallery_generator::sample_png(20, 20),
        ]);
        $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $other->id]);
        submission_manager::approve($first, $cm);
        submission_manager::approve($second, $cm);

        $entries = zip_exporter::get_entries($gallery, $cm, (int) get_admin()->id);

        $this->assertSame([
            'teacher/01 - b.png',
            'teacher/02 - a.png',
            'class/Ana Lima.png',
            'class/Ana Lima (2).png',
            'captions.csv',
        ], array_keys($entries));
        $this->assertInstanceOf(\stored_file::class, $entries['class/Ana Lima.png']);
        $this->assertSame((int) $first->id, (int) $entries['class/Ana Lima.png']->get_itemid());

        $csv = $entries['captions.csv'][0];
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('"class/Ana Lima.png","Ana Lima","Me, ""at home"""', $csv);
    }

    /**
     * A moderator limited to one group only gets that group's photos.
     */
    public function test_separate_groups(): void {
        [$gallery, $cm] = $this->create_gallery([], [], SEPARATEGROUPS);
        $groupa = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $groupb = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $assistant = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->getDataGenerator()->create_group_member(['groupid' => $groupa->id, 'userid' => $assistant->id]);

        foreach ([$groupa, $groupb] as $group) {
            $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['firstname' => $group->name]);
            $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
            $this->generator->create_submission([
                'photogalleryid' => $gallery->id,
                'userid' => $student->id,
                'groupid' => $group->id,
            ]);
        }

        $entries = zip_exporter::get_entries($gallery, $cm, (int) $assistant->id);
        $photos = array_filter(array_keys($entries), static fn(string $path): bool => str_starts_with($path, 'class/'));

        $this->assertCount(1, $photos);
        $this->assertStringStartsWith('class/' . $groupa->name, reset($photos));
    }

    /**
     * An empty gallery has nothing to download, and the entries make a valid archive.
     */
    public function test_archive(): void {
        [$empty, $emptycm] = $this->create_gallery([]);
        $this->assertSame([], zip_exporter::get_entries($empty, $emptycm, (int) get_admin()->id));

        [$gallery, $cm] = $this->create_gallery(['a.png']);
        $entries = zip_exporter::get_entries($gallery, $cm, (int) get_admin()->id);
        $path = make_request_directory() . '/test.zip';

        $this->assertTrue(get_file_packer('application/zip')->archive_to_pathname($entries, $path));
        $listed = array_map(
            static fn($file): string => $file->pathname,
            get_file_packer('application/zip')->list_files($path)
        );
        sort($listed);
        $this->assertSame(['captions.csv', 'teacher/01 - a.png'], $listed);
        $this->assertSame('Trip photos.zip', zip_exporter::get_filename($gallery, $cm->context));
    }

    /**
     * Captions that a spreadsheet would run as formulas are written as text.
     */
    public function test_csv_cells_are_not_formulas(): void {
        foreach (['=1+1', '+SUM(A1)', '-2', '@cmd', '  =HYPERLINK("x")', "\tx", "\rx", "\u{FEFF}=1"] as $value) {
            $this->assertSame("'" . $value, zip_exporter::csv_cell($value), json_encode($value));
        }
        foreach (['Beach at noon', 'a=b', '', '3 - 2', 'e-mail'] as $value) {
            $this->assertSame($value, zip_exporter::csv_cell($value));
        }

        [$gallery, $cm] = $this->create_gallery(['a.png']);
        $GLOBALS['DB']->set_field('photogallery_image', 'caption', '=HYPERLINK("http://example.com")', []);
        $entries = zip_exporter::get_entries($gallery, $cm, (int) get_admin()->id);
        $this->assertStringContainsString("'=HYPERLINK", $entries['captions.csv'][0]);
    }

    /**
     * Downloads past the file or size limit are refused before any archive is built.
     */
    public function test_limits(): void {
        [$gallery, $cm] = $this->create_gallery(['a.png', 'b.png']);
        $entries = zip_exporter::get_entries($gallery, $cm, (int) get_admin()->id);
        $this->assertNull(zip_exporter::check_limits($entries));

        $files = array_values(array_filter($entries, static fn($entry): bool => $entry instanceof \stored_file));
        $file = $files[0];
        $many = [];
        for ($i = 0; $i <= zip_exporter::MAX_FILES; $i++) {
            $many['f' . $i] = $file;
        }
        $this->assertSame('ziptoolarge', zip_exporter::check_limits($many));
    }

    /**
     * Teacher photographs are course content and keep no uploader.
     */
    public function test_teacher_files_have_no_owner(): void {
        global $DB;
        [, $cm] = $this->create_gallery(['a.png', 'b.png']);
        $owners = $DB->get_fieldset_select(
            'files',
            'userid',
            "contextid = ? AND component = 'mod_photogallery' AND filearea = 'images' AND filename <> '.'",
            [$cm->context->id]
        );
        $this->assertCount(2, $owners);
        $this->assertSame([null, null], $owners);
    }

    /**
     * The download is prepared in the background, kept for its owner and deleted after a day.
     */
    public function test_background_download(): void {
        global $DB;
        [$gallery, $cm] = $this->create_gallery(['a.png', 'b.png']);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);

        zip_exporter::queue($cm, (int) $teacher->id, 0);
        zip_exporter::queue($cm, (int) $teacher->id, 0);
        $this->assertTrue(zip_exporter::is_queued($cm, (int) $teacher->id, 0));
        $this->assertSame(1, $DB->count_records('task_adhoc', ['userid' => $teacher->id]));

        $sink = $this->redirectMessages();
        ob_start();
        $this->runAdhocTasks(\mod_photogallery\task\prepare_download::class);
        ob_end_clean();

        $this->assertFalse(zip_exporter::is_queued($cm, (int) $teacher->id, 0));
        $file = zip_exporter::get_prepared($cm->context, (int) $teacher->id, 0);
        $this->assertNotNull($file);
        $this->assertSame('Trip photos.zip', $file->get_filename());
        $this->assertNull(zip_exporter::get_prepared($cm->context, (int) get_admin()->id, 0));
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('download', $messages[0]->eventtype);

        // Old downloads are removed.
        $DB->set_field('files', 'timecreated', time() - DAYSECS - 1, ['id' => $file->get_id()]);
        $this->assertNull(zip_exporter::get_prepared($cm->context, (int) $teacher->id, 0));
        $this->assertSame(1, zip_exporter::delete_expired());
        $this->assertFalse($DB->record_exists('files', ['id' => $file->get_id()]));
    }

    /**
     * The download capability is given to teachers, not students.
     */
    public function test_capability(): void {
        [, $cm] = $this->create_gallery([]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $this->assertTrue(has_capability('mod/photogallery:downloadall', $cm->context, $teacher));
        $this->assertFalse(has_capability('mod/photogallery:downloadall', $cm->context, $student));
    }

    /**
     * A prepared download stops being served when a photo in it is returned,
     * deleted or changed, even when nothing removed the file.
     */
    public function test_prepared_download_follows_the_gallery(): void {
        global $DB;
        [$gallery, $cm] = $this->create_gallery(['a.png']);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submission = $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $student->id]);

        $file = zip_exporter::prepare($gallery, $cm, (int) $teacher->id, 0);
        $this->assertTrue(zip_exporter::is_current($file, $cm, (int) $teacher->id));
        $this->assertFalse(zip_exporter::is_current($file, $cm, (int) $student->id));
        $this->assertNotNull(zip_exporter::get_prepared($cm->context, (int) $teacher->id, 0));

        // A change the export did not hear about, as when it races a worker.
        $DB->set_field('photogallery_submission', 'status', submission_manager::STATUS_PENDING, ['id' => $submission->id]);
        $this->assertFalse(zip_exporter::is_current($file, $cm, (int) $teacher->id));
        $DB->set_field('photogallery_submission', 'status', submission_manager::STATUS_PUBLISHED, ['id' => $submission->id]);
        $this->assertTrue(zip_exporter::is_current($file, $cm, (int) $teacher->id));

        // A teacher photo removed from the gallery.
        $teacherphoto = $DB->get_record_select(
            'files',
            "contextid = ? AND filearea = 'images' AND filename <> '.'",
            [$cm->context->id]
        );
        get_file_storage()->get_file_by_id($teacherphoto->id)->delete();
        $this->assertFalse(zip_exporter::is_current($file, $cm, (int) $teacher->id));

        // Returning or deleting a photo removes every prepared download of the activity.
        $file = zip_exporter::prepare($gallery, $cm, (int) $teacher->id, 0);
        submission_manager::return_to_author($submission, $cm, 'Please crop it');
        $this->assertNull(zip_exporter::get_prepared($cm->context, (int) $teacher->id, 0));
        $this->assertSame(0, $DB->count_records('files', [
            'contextid' => $cm->context->id,
            'filearea' => zip_exporter::FILEAREA,
        ]));
    }

    /**
     * A user who leaves a group can no longer fetch a download of that group.
     */
    public function test_prepared_download_follows_group_membership(): void {
        [$gallery, $cm] = $this->create_gallery([], [], SEPARATEGROUPS);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $assistant = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        foreach ([$assistant, $student] as $user) {
            $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
        }
        $this->generator->create_submission([
            'photogalleryid' => $gallery->id,
            'userid' => $student->id,
            'groupid' => $group->id,
        ]);

        $file = zip_exporter::prepare($gallery, $cm, (int) $assistant->id, (int) $group->id);
        $this->assertTrue(zip_exporter::is_current($file, $cm, (int) $assistant->id));

        groups_remove_member($group->id, $assistant->id);
        $cm = get_fast_modinfo($this->course->id, $assistant->id)->get_cm($cm->id);
        $this->assertFalse(zip_exporter::is_current($file, $cm, (int) $assistant->id));
    }

    /**
     * A request is checked with counts before anything is built, and the number
     * of downloads waiting in one activity is limited.
     */
    public function test_precheck(): void {
        [$empty, $emptycm] = $this->create_gallery([]);
        $this->assertSame('zipnothing', zip_exporter::precheck($empty, $emptycm, (int) get_admin()->id, 0));

        [$gallery, $cm] = $this->create_gallery(['a.png']);
        $teachers = [];
        for ($i = 0; $i <= zip_exporter::MAX_QUEUED; $i++) {
            $teachers[] = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        }
        foreach (array_slice($teachers, 0, zip_exporter::MAX_QUEUED) as $teacher) {
            $this->assertNull(zip_exporter::precheck($gallery, $cm, (int) $teacher->id, 0));
            $this->assertNull(zip_exporter::queue_if_allowed($cm, (int) $teacher->id, 0));
        }
        $last = end($teachers);
        $this->assertNull(zip_exporter::precheck($gallery, $cm, (int) $last->id, 0));
        $this->assertSame('downloadbusy', zip_exporter::queue_if_allowed($cm, (int) $last->id, 0));
        $this->assertFalse(zip_exporter::is_queued($cm, (int) $last->id, 0));
        // Asking again for a download already waiting is not refused.
        $this->assertNull(zip_exporter::queue_if_allowed($cm, (int) $teachers[0]->id, 0));
        // Another activity has its own limit.
        [, $othercm] = $this->create_gallery(['b.png']);
        $this->assertNull(zip_exporter::queue_if_allowed($othercm, (int) $last->id, 0));
    }

    /**
     * A download task Moodle gave up on no longer counts as waiting, so the user
     * can ask again and the activity limit is not used up.
     */
    public function test_abandoned_download_task_does_not_block(): void {
        global $DB;
        [$gallery, $cm] = $this->create_gallery(['a.png']);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');

        zip_exporter::queue($cm, (int) $teacher->id, 0);
        $this->assertTrue(zip_exporter::is_queued($cm, (int) $teacher->id, 0));
        $DB->set_field('task_adhoc', 'attemptsavailable', 0, ['userid' => $teacher->id]);
        $this->assertFalse(zip_exporter::is_queued($cm, (int) $teacher->id, 0));

        for ($i = 0; $i < zip_exporter::MAX_QUEUED; $i++) {
            $other = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
            zip_exporter::queue($cm, (int) $other->id, 0);
        }
        $DB->set_field_select('task_adhoc', 'attemptsavailable', 0, 'id > 0');
        $this->assertNull(zip_exporter::precheck($gallery, $cm, (int) $teacher->id, 0));
        $this->assertNull(zip_exporter::queue_if_allowed($cm, (int) $teacher->id, 0));
        $this->assertTrue(zip_exporter::is_queued($cm, (int) $teacher->id, 0));
    }

    /**
     * A user keeps one prepared download per activity.
     */
    public function test_one_prepared_download_per_user(): void {
        global $DB;
        [$gallery, $cm] = $this->create_gallery(['a.png'], [], SEPARATEGROUPS);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');

        zip_exporter::prepare($gallery, $cm, (int) $teacher->id, 0);
        zip_exporter::prepare($gallery, $cm, (int) $teacher->id, (int) $group->id);

        $this->assertNull(zip_exporter::get_prepared($cm->context, (int) $teacher->id, 0));
        $this->assertNotNull(zip_exporter::get_prepared($cm->context, (int) $teacher->id, (int) $group->id));
        $this->assertSame(2, $DB->count_records_select(
            'files',
            "contextid = ? AND filearea = ? AND filename <> '.'",
            [$cm->context->id, zip_exporter::FILEAREA]
        ));
    }

    /**
     * A teacher ZIP whose import task was given up is removed after a day; one
     * still waiting is kept.
     */
    public function test_abandoned_imports_are_removed(): void {
        global $DB;
        [, $cm] = $this->create_gallery([]);
        $fs = get_file_storage();
        $files = [];
        foreach (['waiting', 'abandoned'] as $name) {
            $files[$name] = $fs->create_file_from_string([
                'contextid' => $cm->context->id,
                'component' => 'mod_photogallery',
                'filearea' => \mod_photogallery\task\import_zip::FILEAREA,
                'itemid' => 0,
                'filepath' => '/',
                'filename' => $name . '.zip',
            ], 'zip');
            $task = new \mod_photogallery\task\import_zip();
            $task->set_custom_data((object) ['cmid' => (int) $cm->id, 'fileid' => (int) $files[$name]->get_id()]);
            \core\task\manager::queue_adhoc_task($task);
        }
        $DB->set_field_select(
            'files',
            'timecreated',
            time() - DAYSECS - 1,
            'filearea = ?',
            [\mod_photogallery\task\import_zip::FILEAREA]
        );
        $DB->set_field_select(
            'task_adhoc',
            'attemptsavailable',
            0,
            $DB->sql_like('customdata', '?'),
            ['%"fileid":' . $files['abandoned']->get_id() . '}']
        );

        $this->assertSame(1, zip_exporter::delete_abandoned_imports());
        $this->assertNotFalse($fs->get_file_by_id($files['waiting']->get_id()));
        $this->assertFalse($fs->get_file_by_id($files['abandoned']->get_id()));
    }

    /**
     * A manifest only vouches for the archive it was written with: an archive
     * replaced by a newer build, or a manifest naming another archive, fails.
     */
    public function test_manifest_is_bound_to_its_archive(): void {
        [$gallery, $cm] = $this->create_gallery(['a.png']);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');

        $first = zip_exporter::prepare($gallery, $cm, (int) $teacher->id, 0);
        $second = zip_exporter::prepare($gallery, $cm, (int) $teacher->id, 0);
        $this->assertNotSame($first->get_filepath(), $second->get_filepath());
        // A request that loaded the first archive before it was replaced.
        $this->assertFalse(zip_exporter::is_current($first, $cm, (int) $teacher->id));
        $this->assertTrue(zip_exporter::is_current($second, $cm, (int) $teacher->id));
        $this->assertEquals($second->get_id(), zip_exporter::get_prepared($cm->context, (int) $teacher->id, 0)->get_id());

        // A manifest that names other content.
        $fs = get_file_storage();
        $manifest = $fs->get_file(
            $cm->context->id,
            'mod_photogallery',
            zip_exporter::FILEAREA,
            $teacher->id,
            $second->get_filepath(),
            zip_exporter::MANIFEST
        );
        $data = json_decode($manifest->get_content(), true);
        $data['archivehash'] = sha1('another archive');
        $record = [
            'contextid' => $cm->context->id,
            'component' => 'mod_photogallery',
            'filearea' => zip_exporter::FILEAREA,
            'itemid' => $teacher->id,
            'filepath' => $second->get_filepath(),
            'filename' => zip_exporter::MANIFEST,
        ];
        $manifest->delete();
        $fs->create_file_from_string($record, json_encode($data));
        $this->assertFalse(zip_exporter::is_current($second, $cm, (int) $teacher->id));

        // Removing a stale build leaves a newer one alone.
        $third = zip_exporter::prepare($gallery, $cm, (int) $teacher->id, 0);
        zip_exporter::delete_prepared($second);
        $this->assertTrue(zip_exporter::is_current($third, $cm, (int) $teacher->id));
    }

    /**
     * The words written in the archive are checked too: author names, captions
     * and alternative texts, and the right to see full names.
     */
    public function test_exported_words_are_checked(): void {
        global $DB;
        [$gallery, $cm] = $this->create_gallery(['a.png']);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submission = $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $student->id]);
        $userid = (int) $teacher->id;

        $file = zip_exporter::prepare($gallery, $cm, $userid, 0);
        $DB->set_field('photogallery_submission', 'caption', 'Changed', ['id' => $submission->id]);
        $this->assertFalse(zip_exporter::is_current($file, $cm, $userid));

        $file = zip_exporter::prepare($gallery, $cm, $userid, 0);
        $DB->set_field('photogallery_image', 'alttext', 'New description', ['photogalleryid' => $gallery->id]);
        $this->assertFalse(zip_exporter::is_current($file, $cm, $userid));

        $file = zip_exporter::prepare($gallery, $cm, $userid, 0);
        $DB->set_field('user', 'lastname', 'Renamed', ['id' => $student->id]);
        $this->assertFalse(zip_exporter::is_current($file, $cm, $userid));

        $file = zip_exporter::prepare($gallery, $cm, $userid, 0);
        $this->assertTrue(zip_exporter::is_current($file, $cm, $userid));
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/site:viewfullnames', CAP_PROHIBIT, $role, $cm->context->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertFalse(zip_exporter::is_current($file, $cm, $userid));
    }

    /**
     * A new build replaces the earlier one only after its final check; until
     * then, and if it fails, the earlier one stays available.
     */
    public function test_new_build_replaces_the_old_one_only_once_checked(): void {
        [$gallery, $cm] = $this->create_gallery(['a.png']);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $userid = (int) $teacher->id;
        $first = zip_exporter::prepare($gallery, $cm, $userid, 0);

        // A build stored but not checked yet.
        $build = new \ReflectionMethod(zip_exporter::class, 'build');
        $pending = $build->invoke(null, $gallery, $cm, $userid, 0);
        $this->assertTrue(zip_exporter::is_current($first, $cm, $userid));
        // It fails its check and is removed: the first one is still there.
        zip_exporter::delete_prepared($pending);
        $this->assertTrue(zip_exporter::is_current($first, $cm, $userid));
        $this->assertEquals($first->get_id(), zip_exporter::get_prepared($cm->context, $userid, 0)->get_id());

        // A build that passes replaces it.
        $second = zip_exporter::prepare($gallery, $cm, $userid, 0);
        $this->assertFalse(zip_exporter::is_current($first, $cm, $userid));
        $this->assertEquals($second->get_id(), zip_exporter::get_prepared($cm->context, $userid, 0)->get_id());
    }

    /**
     * One build at a time per user and activity: two builds checked together
     * would each remove the other. While one runs, another task waits, then
     * fails as a temporary error and runs again later; the earlier download stays.
     */
    public function test_builds_of_one_user_do_not_overlap(): void {
        [$gallery, $cm] = $this->create_gallery(['a.png']);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $userid = (int) $teacher->id;
        $first = zip_exporter::prepare($gallery, $cm, $userid, 0);

        // Another process is building for the same user. PostgreSQL locks are
        // re-entrant within one connection, so file locks stand in for two processes.
        set_config('lock_factory', '\\core\\lock\\file_lock_factory');
        $lock = \core\lock\lock_config::get_lock_factory('mod_photogallery_export')
            ->get_lock('build:' . $cm->id . ':' . $userid, 0);
        $this->assertNotFalse($lock);
        $task = new \mod_photogallery\task\prepare_download();
        $task->set_userid($userid);
        $task->set_custom_data((object) ['cmid' => (int) $cm->id, 'groupid' => 0]);
        try {
            $task->execute();
            $this->fail('A second build ran while the first one held the lock.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('medialockfailed', $exception->errorcode);
            $this->assertFalse(\mod_photogallery\local\failure::is_permanent($exception));
        } finally {
            $lock->release();
        }
        $this->assertEquals($first->get_id(), zip_exporter::get_prepared($cm->context, $userid, 0)->get_id());

        // Another user is not held up.
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->assertNotNull(zip_exporter::prepare($gallery, $cm, (int) $other->id, 0));
    }

    /**
     * The cleanup of abandoned imports moves on past files still waiting for their task.
     */
    public function test_import_cleanup_moves_past_waiting_files(): void {
        global $DB;
        [, $cm] = $this->create_gallery([]);
        $fs = get_file_storage();
        $files = [];
        foreach (['waiting1', 'waiting2', 'abandoned'] as $name) {
            $files[$name] = $fs->create_file_from_string([
                'contextid' => $cm->context->id,
                'component' => 'mod_photogallery',
                'filearea' => \mod_photogallery\task\import_zip::FILEAREA,
                'itemid' => 0,
                'filepath' => '/',
                'filename' => $name . '.zip',
            ], $name);
            if ($name !== 'abandoned') {
                $task = new \mod_photogallery\task\import_zip();
                $task->set_custom_data((object) ['cmid' => (int) $cm->id, 'fileid' => (int) $files[$name]->get_id()]);
                \core\task\manager::queue_adhoc_task($task);
            }
        }
        $DB->set_field_select(
            'files',
            'timecreated',
            time() - DAYSECS - 1,
            'filearea = ?',
            [\mod_photogallery\task\import_zip::FILEAREA]
        );

        // Two files per run: the first run only finds files still waiting.
        $this->assertSame(0, zip_exporter::delete_abandoned_imports(2));
        $this->assertSame(1, zip_exporter::delete_abandoned_imports(2));
        $this->assertFalse($fs->get_file_by_id($files['abandoned']->get_id()));
        $this->assertNotFalse($fs->get_file_by_id($files['waiting1']->get_id()));
        // The end was reached, so the next run starts from the beginning.
        $this->assertSame(0, (int) get_config('mod_photogallery', 'importcleanupafterid'));
    }

    /**
     * Creates a gallery with teacher photographs.
     *
     * @param string[] $filenames Teacher photograph names.
     * @param array $settings Instance settings.
     * @param int $groupmode Group mode.
     * @return array [gallery record, cm_info]
     */
    private function create_gallery(array $filenames, array $settings = [], int $groupmode = NOGROUPS): array {
        global $DB, $USER;

        $draftitemid = file_get_unused_draft_itemid();
        foreach ($filenames as $index => $filename) {
            get_file_storage()->create_file_from_string([
                'contextid' => \core\context\user::instance($USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftitemid,
                'filepath' => '/',
                'filename' => $filename,
            ], \mod_photogallery_generator::sample_png(16 + $index, 12));
        }

        $instance = $this->getDataGenerator()->create_module(
            'photogallery',
            $settings + [
                'course' => $this->course->id,
                'name' => 'Trip photos',
                'allowsubmissions' => 1,
                'maxpersubmitter' => 3,
                'images' => $draftitemid,
            ],
            ['groupmode' => $groupmode]
        );
        $gallery = $DB->get_record('photogallery', ['id' => $instance->id], '*', MUST_EXIST);

        return [$gallery, get_fast_modinfo($this->course)->get_cm($instance->cmid)];
    }
}
