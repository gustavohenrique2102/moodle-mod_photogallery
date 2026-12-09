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
