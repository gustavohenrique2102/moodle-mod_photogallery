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

use mod_photogallery\completion\custom_completion;
use mod_photogallery\local\notifier;
use mod_photogallery\local\submission_manager;

/**
 * Tests for returning photos, notifications and the completion rule.
 *
 * @package   mod_photogallery
 * @category  test
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_photogallery\local\submission_manager
 * @covers    \mod_photogallery\local\notifier
 * @covers    \mod_photogallery\completion\custom_completion
 */
#[\PHPUnit\Framework\Attributes\Group('mod_photogallery')]
#[\PHPUnit\Framework\Attributes\CoversClass(submission_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifier::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(custom_completion::class)]
final class workflow_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \mod_photogallery_generator Plugin generator. */
    private \mod_photogallery_generator $generator;

    /**
     * Prepares a course with completion for every test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_photogallery');
    }

    /**
     * A returned photo keeps the comment and leaves the class view.
     */
    public function test_return_hides_photo_and_keeps_comment(): void {
        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 0]);
        $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $classmate = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submission = $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $author->id]);

        submission_manager::return_to_author($submission, $cm, '  The photo is too dark.  ');

        $stored = $this->reload($submission);
        $this->assertSame(submission_manager::STATUS_RETURNED, (int) $stored->status);
        $this->assertSame('The photo is too dark.', $stored->feedback);
        $this->assertTrue(submission_manager::can_view($stored, $cm, (int) $author->id));
        $this->assertFalse(submission_manager::can_view($stored, $cm, (int) $classmate->id));
        $this->assertArrayNotHasKey($stored->id, submission_manager::get_visible($gallery, $cm, (int) $classmate->id));
        $this->assertArrayHasKey($stored->id, submission_manager::get_visible($gallery, $cm, (int) $author->id));

        // A returned photo still uses one of the author's places.
        $this->assertSame(1, submission_manager::count_for_user((int) $gallery->id, (int) $author->id));
    }

    /**
     * Returning needs a comment of a reasonable length.
     */
    public function test_return_requires_comment(): void {
        [$gallery, $cm] = $this->create_gallery();
        $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submission = $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $author->id]);

        try {
            submission_manager::return_to_author($submission, $cm, '   ');
            $this->fail('An empty comment was accepted.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('feedbackrequired', $exception->errorcode);
        }

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('feedbacktoolong', 'mod_photogallery', 1000));
        submission_manager::return_to_author($submission, $cm, str_repeat('a', 1001));
    }

    /**
     * Sending a returned photo again clears the comment and follows the approval setting.
     */
    public function test_sending_returned_photo_again(): void {
        foreach ([1 => submission_manager::STATUS_PENDING, 0 => submission_manager::STATUS_PUBLISHED] as $approval => $expected) {
            [$gallery, $cm] = $this->create_gallery(['requireapproval' => $approval]);
            $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
            $submission = $this->generator->create_submission([
                'photogalleryid' => $gallery->id,
                'userid' => $author->id,
                'caption' => 'Same text',
            ]);
            submission_manager::return_to_author($submission, $cm, 'Please write more.');

            // Nothing changed, but sending it again still answers the teacher.
            $updated = submission_manager::update($gallery, $cm, $this->reload($submission), null, 'Same text', '');

            $this->assertSame($expected, (int) $updated->status);
            $this->assertNull($this->reload($submission)->feedback);
        }
    }

    /**
     * Approving a returned photo publishes it and clears the comment.
     */
    public function test_approve_returned_photo(): void {
        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 1]);
        $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submission = $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $author->id]);
        submission_manager::return_to_author($submission, $cm, 'Crop it.');

        submission_manager::approve($this->reload($submission), $cm);

        $stored = $this->reload($submission);
        $this->assertSame(submission_manager::STATUS_PUBLISHED, (int) $stored->status);
        $this->assertNull($stored->feedback);
    }

    /**
     * A decision made on a version the moderator did not see is refused.
     */
    public function test_decisions_on_changed_photo_are_refused(): void {
        global $DB;
        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 1]);
        $context = \context_module::instance($cm->id);
        $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submission = $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $author->id]);
        $seen = submission_manager::get_revision($submission, $context);

        // The author edits the caption after the moderator opened the queue.
        $DB->set_field('photogallery_submission', 'caption', 'Something else', ['id' => $submission->id]);

        foreach (['approve', 'return', 'delete'] as $action) {
            try {
                match ($action) {
                    'approve' => submission_manager::approve($submission, $cm, $seen),
                    'return' => submission_manager::return_to_author($submission, $cm, 'Crop it.', $seen),
                    'delete' => submission_manager::delete($submission, $cm, $seen),
                };
                $this->fail("{$action} accepted a stale revision");
            } catch (\moodle_exception $exception) {
                $this->assertSame('submissionchanged', $exception->errorcode, $action);
            }
        }
        $stored = $this->reload($submission);
        $this->assertSame(submission_manager::STATUS_PENDING, (int) $stored->status);

        // With the current version the decision goes through, once.
        $current = submission_manager::get_revision($stored, $context);
        $this->assertTrue(submission_manager::approve($stored, $cm, $current));
        $this->assertSame(submission_manager::STATUS_PUBLISHED, (int) $this->reload($submission)->status);
        $this->expectException(\moodle_exception::class);
        submission_manager::approve($stored, $cm, $current);
    }

    /**
     * Photos, previews and pending counts are read in batches that match the single reads.
     */
    public function test_batch_reads_match_single_reads(): void {
        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 1]);
        $context = \context_module::instance($cm->id);
        $ids = [];
        foreach (range(1, 3) as $unused) {
            $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
            $ids[] = (int) $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $author->id])->id;
        }
        submission_manager::approve($this->reload((object) ['id' => $ids[0]]), $cm);

        $files = submission_manager::get_files($context, $ids);
        $grid = submission_manager::get_thumbnails($context, $ids, 'grid');
        $this->assertCount(3, $files);
        foreach ($ids as $id) {
            $submission = $this->reload((object) ['id' => $id]);
            $this->assertSame(submission_manager::get_file($submission, $context)->get_id(), $files[$id]->get_id());
            $this->assertSame(
                submission_manager::get_thumbnail($submission, $context, 'grid')?->get_id(),
                ($grid[$id] ?? null)?->get_id()
            );
        }
        $this->assertSame([], submission_manager::get_files($context, []));

        $this->assertSame(2, submission_manager::count_pending_for_moderator($cm, (int) get_admin()->id));
        $published = submission_manager::get_visible($gallery, $cm, (int) get_admin()->id, 0, submission_manager::STATUS_PUBLISHED);
        $this->assertSame([$ids[0]], array_keys($published));
    }

    /**
     * A deleted photo cannot be approved from an old page.
     */
    public function test_approving_deleted_photo_is_refused(): void {
        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 1]);
        $context = \context_module::instance($cm->id);
        $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submission = $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $author->id]);
        $seen = submission_manager::get_revision($submission, $context);
        submission_manager::delete($submission, $cm);

        $this->expectException(\moodle_exception::class);
        submission_manager::approve($submission, $cm, $seen);
    }

    /**
     * The returned event names the author.
     */
    public function test_return_event(): void {
        [$gallery, $cm] = $this->create_gallery();
        $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submission = $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $author->id]);

        $sink = $this->redirectEvents();
        submission_manager::return_to_author($submission, $cm, 'Crop it.');
        $events = array_values(array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof event\submission_returned
        ));

        $this->assertCount(1, $events);
        $this->assertSame((int) $author->id, (int) $events[0]->relateduserid);
        $this->assertSame((int) $submission->id, (int) $events[0]->objectid);
    }

    /**
     * Moderators hear about pending photos; the author and students do not.
     */
    public function test_pending_notification_goes_to_moderators(): void {
        [$gallery] = $this->create_gallery(['requireapproval' => 1]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $assistant = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $sink = $this->redirectMessages();
        $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $author->id]);
        $messages = $sink->get_messages_by_component_and_type('mod_photogallery', 'submissionpending');

        $recipients = array_map(static fn($message): int => (int) $message->useridto, $messages);
        sort($recipients);
        $expected = [(int) $teacher->id, (int) $assistant->id];
        sort($expected);
        $this->assertSame($expected, $recipients);
        $this->assertStringContainsString(fullname($author), reset($messages)->fullmessage);
    }

    /**
     * Without approval nobody is asked to review anything.
     */
    public function test_no_pending_notification_without_approval(): void {
        [$gallery] = $this->create_gallery(['requireapproval' => 0]);
        $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $sink = $this->redirectMessages();
        $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $author->id]);

        $this->assertCount(0, $sink->get_messages_by_component('mod_photogallery'));
    }

    /**
     * In separate groups, a moderator limited to one group only hears about that group.
     */
    public function test_pending_notification_respects_separate_groups(): void {
        [$gallery] = $this->create_gallery(['requireapproval' => 1], SEPARATEGROUPS);
        $groupa = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $groupb = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);

        // Non-editing teachers cannot see every group by default.
        $assistanta = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->getDataGenerator()->create_group_member(['groupid' => $groupa->id, 'userid' => $assistanta->id]);
        $assistantb = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->getDataGenerator()->create_group_member(['groupid' => $groupb->id, 'userid' => $assistantb->id]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');

        $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->getDataGenerator()->create_group_member(['groupid' => $groupa->id, 'userid' => $author->id]);

        $sink = $this->redirectMessages();
        $this->generator->create_submission([
            'photogalleryid' => $gallery->id,
            'userid' => $author->id,
            'groupid' => $groupa->id,
        ]);
        $recipients = array_map(
            static fn($message): int => (int) $message->useridto,
            $sink->get_messages_by_component_and_type('mod_photogallery', 'submissionpending')
        );

        $this->assertContains((int) $assistanta->id, $recipients);
        $this->assertContains((int) $teacher->id, $recipients);
        $this->assertNotContains((int) $assistantb->id, $recipients);
    }

    /**
     * A moderator limited to one group neither counts nor moderates other groups.
     */
    public function test_moderator_follows_separate_groups(): void {
        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 1], SEPARATEGROUPS);
        $groupa = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $groupb = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $assistant = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->getDataGenerator()->create_group_member(['groupid' => $groupa->id, 'userid' => $assistant->id]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');

        $submissions = [];
        foreach (['a' => $groupa, 'b' => $groupb] as $key => $group) {
            $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
            $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
            $submissions[$key] = $this->generator->create_submission([
                'photogalleryid' => $gallery->id,
                'userid' => $student->id,
                'groupid' => $group->id,
            ]);
        }

        $this->assertSame(1, submission_manager::count_pending_for_moderator($cm, (int) $assistant->id));
        $this->assertSame(2, submission_manager::count_pending_for_moderator($cm, (int) $teacher->id));
        $this->assertTrue(submission_manager::can_moderate($submissions['a'], $cm->context, (int) $assistant->id));
        $this->assertFalse(submission_manager::can_moderate($submissions['b'], $cm->context, (int) $assistant->id));
        $this->assertFalse(submission_manager::can_delete($gallery, $submissions['b'], $cm->context, (int) $assistant->id));
        $this->assertTrue(submission_manager::can_moderate($submissions['b'], $cm->context, (int) $teacher->id));
    }

    /**
     * In separate groups a photo without a group stays with its author and full-access users.
     */
    public function test_photo_without_group_does_not_cross_groups(): void {
        global $DB;

        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 0], SEPARATEGROUPS);
        $groupa = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->getDataGenerator()->create_group_member(['groupid' => $groupa->id, 'userid' => $author->id]);
        $peer = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->getDataGenerator()->create_group_member(['groupid' => $groupa->id, 'userid' => $peer->id]);
        $assistant = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->getDataGenerator()->create_group_member(['groupid' => $groupa->id, 'userid' => $assistant->id]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');

        $submission = $this->generator->create_submission([
            'photogalleryid' => $gallery->id,
            'userid' => $author->id,
            'groupid' => $groupa->id,
        ]);
        // An older photo, or one whose group was not restored.
        $DB->set_field('photogallery_submission', 'groupid', 0, ['id' => $submission->id]);
        $submission = $this->reload($submission);

        foreach ([$peer, $assistant] as $user) {
            $this->assertFalse(submission_manager::can_view($submission, $cm, (int) $user->id));
            $this->assertArrayNotHasKey($submission->id, submission_manager::get_visible($gallery, $cm, (int) $user->id));
            $this->assertSame([], array_filter(
                array_keys(\mod_photogallery\local\zip_exporter::get_entries($gallery, $cm, (int) $user->id)),
                static fn(string $name): bool => str_contains($name, '/')
                    && !str_starts_with($name, get_string('zipfolderteacher', 'mod_photogallery'))
            ));
        }
        $this->assertFalse(submission_manager::can_moderate($submission, $cm->context, (int) $assistant->id));
        $this->assertTrue(submission_manager::can_view($submission, $cm, (int) $author->id));
        $this->assertArrayHasKey($submission->id, submission_manager::get_visible($gallery, $cm, (int) $author->id));
        $this->assertTrue(submission_manager::can_moderate($submission, $cm->context, (int) $teacher->id));

        // Only moderators who can access all groups hear about it.
        $sink = $this->redirectMessages();
        $this->setUser($author);
        notifier::submission_pending($submission, $cm);
        $recipients = array_map(
            static fn($message): int => (int) $message->useridto,
            $sink->get_messages_by_component_and_type('mod_photogallery', 'submissionpending')
        );
        $this->assertContains((int) $teacher->id, $recipients);
        $this->assertNotContains((int) $assistant->id, $recipients);
    }

    /**
     * In separate groups a student without a group cannot add a photo, so it never goes to everyone.
     */
    public function test_student_without_group_cannot_submit_in_separate_groups(): void {
        [$gallery, $cm] = $this->create_gallery([], SEPARATEGROUPS);
        $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $this->assertTrue(submission_manager::needs_group_to_submit($cm, (int) $student->id));
        $this->assertFalse(submission_manager::can_submit($gallery, $cm->context, (int) $student->id));
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('invalidsubmissiongroup', 'mod_photogallery'));
        $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $student->id]);
    }

    /**
     * Visible groups still accept a student without a group.
     */
    public function test_student_without_group_can_submit_in_visible_groups(): void {
        [$gallery, $cm] = $this->create_gallery([], VISIBLEGROUPS);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $this->assertFalse(submission_manager::needs_group_to_submit($cm, (int) $student->id));
        $this->assertTrue(submission_manager::can_submit($gallery, $cm->context, (int) $student->id));
        $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $student->id]);
    }

    /**
     * The author is told about approval and about a return, with the comment.
     */
    public function test_author_notifications(): void {
        [$gallery, $cm] = $this->create_gallery(['requireapproval' => 1]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submission = $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $author->id]);
        $this->setUser($teacher);

        $sink = $this->redirectMessages();
        submission_manager::return_to_author($this->reload($submission), $cm, 'The photo is blurred.');
        submission_manager::approve($this->reload($submission), $cm);

        $returned = $sink->get_messages_by_component_and_type('mod_photogallery', 'submissionreturned');
        $approved = $sink->get_messages_by_component_and_type('mod_photogallery', 'submissionapproved');
        $this->assertCount(1, $returned);
        $this->assertCount(1, $approved);
        $returned = reset($returned);
        $this->assertSame((int) $author->id, (int) $returned->useridto);
        $this->assertSame((int) $teacher->id, (int) $returned->useridfrom);
        $this->assertStringContainsString('The photo is blurred.', $returned->fullmessage);
        $this->assertSame((int) $author->id, (int) reset($approved)->useridto);
    }

    /**
     * Messages use the language of the recipient.
     */
    public function test_notification_uses_recipient_language(): void {
        global $DB;

        [$gallery, $cm] = $this->create_gallery();
        $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $DB->set_field('user', 'lang', 'xx', ['id' => $author->id]);
        $submission = $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $author->id]);

        // An unknown language falls back to English without errors.
        $sink = $this->redirectMessages();
        submission_manager::return_to_author($submission, $cm, 'Crop it.');
        $messages = $sink->get_messages_by_component_and_type('mod_photogallery', 'submissionreturned');

        $this->assertCount(1, $messages);
        $this->assertStringContainsString('needs a change', reset($messages)->subject);
    }

    /**
     * Only published photos count for completion.
     */
    public function test_completion_counts_published_photos(): void {
        [$gallery, $cm] = $this->create_gallery([
            'requireapproval' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionsubmissions' => 1,
        ]);
        $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $completion = new \completion_info($this->course);

        $submission = $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $author->id]);
        $this->assertSame(COMPLETION_INCOMPLETE, $this->rule_state($cm, $author));
        $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_data($cm, false, $author->id)->completionstate);

        submission_manager::approve($this->reload($submission), $cm);
        $this->assertSame(COMPLETION_COMPLETE, $this->rule_state($cm, $author));
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($cm, false, $author->id)->completionstate);

        submission_manager::return_to_author($this->reload($submission), $cm, 'Change the caption.');
        $this->assertSame(COMPLETION_INCOMPLETE, $this->rule_state($cm, $author));
        $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_data($cm, false, $author->id)->completionstate);
    }

    /**
     * Deleting the photo undoes completion.
     */
    public function test_completion_after_delete(): void {
        [$gallery, $cm] = $this->create_gallery([
            'requireapproval' => 0,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionsubmissions' => 1,
        ]);
        $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $completion = new \completion_info($this->course);

        $submission = $this->generator->create_submission(['photogalleryid' => $gallery->id, 'userid' => $author->id]);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($cm, false, $author->id)->completionstate);

        submission_manager::delete($this->reload($submission), $cm);
        $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_data($cm, false, $author->id)->completionstate);
    }

    /**
     * The rule is described with the number of photos.
     */
    public function test_completion_rule_description(): void {
        [, $cm] = $this->create_gallery([
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionsubmissions' => 2,
        ]);
        $author = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $rules = new custom_completion($cm, (int) $author->id);

        $this->assertSame(['completionsubmissions'], custom_completion::get_defined_custom_rules());
        $this->assertSame(
            get_string('completiondetail:submissions', 'mod_photogallery', 2),
            $rules->get_custom_rule_descriptions()['completionsubmissions']
        );
        $this->assertSame(
            [get_string('completiondetail:submissions', 'mod_photogallery', 2)],
            mod_photogallery_get_completion_active_rule_descriptions($cm)
        );
    }

    /**
     * Returns the state of the custom rule for a user.
     *
     * @param \cm_info $cm Course module.
     * @param \stdClass $user User.
     * @return int
     */
    private function rule_state(\cm_info $cm, \stdClass $user): int {
        return (new custom_completion($cm, (int) $user->id))->get_state('completionsubmissions');
    }

    /**
     * Creates a gallery that accepts student photos.
     *
     * @param array $settings Instance settings.
     * @param int $groupmode Group mode.
     * @return array [gallery record, cm_info]
     */
    private function create_gallery(array $settings = [], int $groupmode = NOGROUPS): array {
        global $DB;

        $options = ['groupmode' => $groupmode];
        if (isset($settings['completion'])) {
            $options['completion'] = $settings['completion'];
            unset($settings['completion']);
        }

        $instance = $this->getDataGenerator()->create_module(
            'photogallery',
            $settings + ['course' => $this->course->id, 'allowsubmissions' => 1, 'maxpersubmitter' => 3],
            $options
        );
        $gallery = $DB->get_record('photogallery', ['id' => $instance->id], '*', MUST_EXIST);

        return [$gallery, get_fast_modinfo($this->course)->get_cm($instance->cmid)];
    }

    /**
     * Reloads a submission.
     *
     * @param \stdClass $submission Submission record.
     * @return \stdClass
     */
    private function reload(\stdClass $submission): \stdClass {
        global $DB;

        return $DB->get_record('photogallery_submission', ['id' => $submission->id], '*', MUST_EXIST);
    }
}
