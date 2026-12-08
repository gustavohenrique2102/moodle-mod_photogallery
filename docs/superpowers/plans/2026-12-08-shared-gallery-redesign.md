# mod_photogallery 2.0 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add student contributions (shared gallery) with moderation, groups and full Privacy API, then redesign every gallery screen, released as v2.0.0.

**Architecture:** Student contributions live in a new table `photogallery_submission` plus file areas `submission`/`submissionthumbs` (itemid = submission id). All business rules and the single visibility query live in `classes/local/submission_manager.php`; pages (`submit.php`, `moderate.php`) and outputs only call it. Teacher photos and student photos are converted into one "display item" array by `classes/output/item_builder.php`, which feeds the mosaic, gallery and lightbox templates.

**Tech Stack:** Moodle 5.2 (PHP 8.3+), File API, groups API, Privacy API, moodleform, Mustache, AMD ES module, CSS custom properties from Boost.

**Spec:** `docs/superpowers/specs/2026-12-08-shared-gallery-redesign-design.md`

## Global Constraints

- `$plugin->requires = 2026042000`; `$plugin->release = 'v2.0.0'`; `$plugin->version = 2026120800` (greater than the published 2026080800; 1.0.1 was never published).
- Every new string exists in `lang/en/photogallery.php` **and** `lang/pt_br/photogallery.php`.
- phpcs `--max-warnings 0`, phpdoc, validate, savepoints, mustache must pass locally after every task.
- Accent colours only via `var(--bs-primary)` / `rgba(var(--bs-primary-rgb), a)`; surfaces via `--bs-body-bg`, `--bs-body-color`, `--bs-secondary-color`, `--bs-border-color`. Only neutral black overlays may be literal colours. No gradients, no decorative shadows, radius 6px.
- Student images are sanitised (EXIF/GPS stripped) **before** being stored in `submission`; never deferred to cron.
- Caption max 500 chars (`metadata_manager::CAPTION_MAX_LENGTH`), alt text max 255 chars for students.
- Teacher photos are always visible to anyone with `view`; group rules apply only to student photos.
- No push or CI until Task 11 passes completely.

## Review Focus

1. A student guesses another submission's pluginfile URL (pending, or other group in separate mode) → must get 404. Test in Task 3.
2. A student double-submits quickly (two tabs) to beat the limit → second create must throw `submissionlimitreached`. Test in Task 2 (limit checked under `media_lock`).
3. A student in two groups, separate-groups mode, no active group → submit page must require a group choice, never silently store groupid 0. Test in Task 4.
4. Teacher disables `allowsubmissions` after students posted → published photos still shown, submit/edit/delete refused for students, moderators can still delete. Test in Task 2.
5. Privacy delete for a user whose photo is the mosaic cover candidate → file, thumbnails and record gone; mosaic renders without error. Test in Task 6.

---

### Task 1: Schema, settings and capabilities

**Files:**
- Modify: `db/install.xml`, `db/upgrade.php`, `db/access.php`, `version.php`, `mod_form.php`, `lib.php` (`photogallery_supports`, add/update instance persist new fields), `lang/en|pt_br/photogallery.php`
- Modify: `backup/moodle2/backup_photogallery_stepslib.php` (activity fields only)
- Test: `tests/mod_form_test.php`, new `tests/upgrade_test.php`

**Interfaces — Produces:**
- `photogallery` fields: `allowsubmissions` INT(1) default 0, `maxpersubmitter` INT(1) default 1, `requireapproval` INT(1) default 0.
- Table `photogallery_submission`: `id`, `photogalleryid` (FK), `userid` (FK user), `groupid` INT(10) default 0, `caption` TEXT, `alttext` CHAR(255) default '', `status` INT(1) default 0, `approvedonce` INT(1) default 0, `timecreated`, `timemodified`; indexes `(photogalleryid, userid)`, `(photogalleryid, status)`. (`approvedonce` drives the "Editada após aprovação" badge.)
- Capabilities `mod/photogallery:submit` (write, RISK_SPAM, student) and `mod/photogallery:moderate` (write, teacher, editingteacher, manager).
- `FEATURE_GROUPS` and `FEATURE_GROUPINGS` → true.

- [ ] Write `test_submission_settings_are_saved` (create instance via generator with `allowsubmissions=1, maxpersubmitter=3, requireapproval=1`, assert DB values) and `test_maxpersubmitter_validation` (form rejects 0 and 4).
- [ ] Run, expect FAIL (unknown column).
- [ ] Implement schema (XMLDB-valid), upgrade step `if ($oldversion < 2026120800)` adding fields + table + `upgrade_mod_savepoint(true, 2026120800, 'photogallery')`, form section `submissionssettings` with `hideIf` on `allowsubmissions`, select options `[1=>1,2=>2,3=>3]`, bump version.
- [ ] Run tests + `moodle-plugin-ci savepoints` + `validate`, expect PASS.
- [ ] Commit `Add shared gallery settings, table and capabilities`.

### Task 2: submission_manager (business rules)

**Files:**
- Create: `classes/local/submission_manager.php`
- Create: `classes/event/submission_created.php`, `submission_updated.php`, `submission_approved.php`, `submission_deleted.php` (crud c/u/u/d, edulevel participating; objecttable `photogallery_submission`)
- Test: `tests/submission_manager_test.php`; extend `tests/generator/lib.php` with `create_submission(array $record): stdClass` (uses a generated PNG).

**Interfaces — Consumes:** `image_validator::validate_draft_area/sanitize_draft_area`, `media_lock::acquire(int $cmid)`.
**Produces** (all static; `$gallery` = photogallery record, `$cm` = cm_info|stdClass):
- `const STATUS_PENDING = 0, STATUS_PUBLISHED = 1;`
- `get_file_options(stdClass $course): array` — maxfiles 1, subdirs 0, same maxbytes/types as teacher options, areamaxbytes = maxbytes.
- `count_for_user(int $galleryid, int $userid): int`
- `can_submit(stdClass $gallery, \context_module $ctx, int $userid): bool` — allowsubmissions && has_capability submit && count < maxpersubmitter.
- `create(stdClass $gallery, \cm_info $cm, int $userid, int $groupid, int $draftitemid, string $caption, string $alttext): stdClass` — under media_lock: re-check limit (throw `moodle_exception('submissionlimitreached')`), validate + sanitise draft, insert record (status = requireapproval ? PENDING : PUBLISHED), `file_save_draft_area_files` into `submission`/id, generate thumbnails, trigger event.
- `update(stdClass $gallery, \cm_info $cm, stdClass $submission, ?int $draftitemid, string $caption, string $alttext): stdClass` — if requireapproval and anything changed and status was PUBLISHED → status PENDING, `approvedonce=1`.
- `approve(stdClass $submission, \cm_info $cm): void`
- `delete(stdClass $submission, \cm_info $cm): void` — record + both file areas for that itemid.
- `delete_all_for_gallery(int $galleryid, \context_module $ctx): void`
- `can_edit(stdClass $gallery, stdClass $submission, \context_module $ctx, int $userid): bool` — owner && submit cap && allowsubmissions.
- `can_delete(...)` — moderators always; owner when `can_edit`.
- `get_visible(stdClass $gallery, \cm_info $cm, int $userid, ?int $groupfilter = null): array` — the one visibility query: moderators see all (pending included) filtered by `$groupfilter`; others see PUBLISHED in allowed groups (spec 5.5) plus their own any status. Order `timecreated DESC, id DESC`.
- `can_view(stdClass $submission, \cm_info $cm, int $userid): bool` — same rule for one record (used by pluginfile).
- `get_pending(stdClass $gallery, \cm_info $cm, ?int $groupfilter): array` (moderators).
- `get_file(stdClass $submission, \context_module $ctx): ?stored_file`, `get_thumbnail(stdClass $submission, \context_module $ctx, string $mode): ?stored_file` (`/grid/` or `/mosaic/`, filename `preview.jpg|png`), `generate_thumbnails(stored_file $file): void` (via `$file->resize_image` with the same sizes as thumbnail_manager; failure is silent, original is used).

- [ ] Write tests: `test_create_published_without_approval`, `test_create_pending_with_approval`, `test_limit_is_enforced` (max 2 → third throws `submissionlimitreached`), `test_exif_gps_is_removed` (JPEG with EXIF → stored file has no APP1 and `image_validator::is_sanitised`), `test_edit_after_approval_returns_to_pending` (caption change and file change both; `approvedonce=1`), `test_edit_without_approval_stays_published`, `test_student_delete_is_immediate` (record + files + thumbs gone), `test_disabled_submissions_block_students_not_moderators` (Review Focus 4), `test_visibility_matrix` (DataProvider: nogroups/separate/visible × owner/peer same group/peer other group/teacher; pending vs published), `test_events_are_triggered`.
- [ ] Run, expect FAIL (class missing).
- [ ] Implement manager + events + generator.
- [ ] Run, expect PASS; phpcs/phpdoc clean.
- [ ] Commit `Add submission manager with moderation and group visibility`.

### Task 3: File serving

**Files:** Modify `lib.php` (`photogallery_pluginfile`, `photogallery_get_file_areas`, `photogallery_get_file_info` keeps student areas out of the file browser). Test: `tests/pluginfile_test.php`.

**Consumes:** `submission_manager::can_view`.

- [ ] Write `test_submission_file_access` (DataProvider: owner pending ✓, peer pending ✗, peer published same group ✓, peer other group in separate mode ✗, moderator pending ✓, itemid of another gallery ✗, thumbs follow the same rule). Assert via a helper calling the access check `photogallery_can_serve_submission_file(stdClass $cm, \context_module $ctx, int $itemid): bool` (extracted so it is testable without `send_stored_file`).
- [ ] FAIL → implement (`submission`, `submissionthumbs` accepted; itemid must be a submission of this gallery; security headers unchanged) → PASS.
- [ ] Commit `Serve student photos only to users allowed to see them`.

### Task 4: Student submit page

**Files:** Create `submit.php`, `classes/form/submission.php`. Modify lang. Test: `tests/submission_form_test.php`.

**Consumes:** Task 2 API.
- URL `/mod/photogallery/submit.php?id={cmid}[&submissionid=N]`; requires login, `view` + `submit`; edit requires `can_edit`; delete is `?action=delete&submissionid=N&sesskey` with `$OUTPUT->confirm`.
- Form fields: `photo` (filemanager, Task 2 options; required on create, optional on edit), `caption` (textarea, PARAM_TEXT, max 500, required), `alttext` (text, max 255, optional), `groupid` (select, only when the user has >1 allowed group in separate/visible mode and no active group – Review Focus 3), static notice when `requireapproval`, static "Você enviou X de N".
- On success redirect to `view.php` with notification (`submissioncreated`/`submissionpending`/`submissionupdated`/`submissiondeleted`).

- [ ] Write `test_form_requires_photo_on_create`, `test_caption_length_limit`, `test_group_choice_required_for_multi_group_user`.
- [ ] FAIL → implement → PASS.
- [ ] Commit `Add the student submission page`.

### Task 5: Moderation page

**Files:** Create `moderate.php`, `templates/moderation.mustache`, `classes/output/moderation.php`. Test: `tests/moderation_test.php` (renders output, asserts pending items and badge).

- Requires `moderate`. Group selector (`groups_print_activity_menu`). Actions POST with sesskey: `approve` (submissionid), `approveselected` (submissionids[]), `delete` (confirm). Items: thumbnail, author fullname + picture, group name, caption, time, "Editada após aprovação" badge when `approvedonce`.
- [ ] `test_moderation_lists_only_pending_in_group`, `test_bulk_approve` → FAIL → implement → PASS → commit `Add the moderation queue`.

### Task 6: Privacy, backup/restore, reset, delete instance

**Files:** Replace `classes/privacy/provider.php`; modify backup/restore stepslib + tasks, `lib.php` (`photogallery_reset_course_form_definition`, `photogallery_reset_course_form_defaults`, `photogallery_reset_userdata`, delete_instance calls `delete_all_for_gallery`). Tests: `tests/privacy/provider_test.php` (extends `\core_privacy\tests\provider_testcase`), extend `tests/backup/restore_test.php`, `tests/lib_test.php`.

- Provider: `metadata\provider`, `core_userlist_provider`, `plugin\provider`; metadata strings `privacy:metadata:photogallery_submission[:field]`, `privacy:metadata:core_files`. Export path `[get_string('submissions','mod_photogallery'), $submission->id]` with caption, alttext, status string, times; files via `export_area_files`.
- Backup: `submissions/submission` under userinfo, `annotate_ids('user','userid')`, `annotate_ids('group','groupid')`, `annotate_files('mod_photogallery','submission','id')`. Restore: `process_photogallery_submission` maps userid/groupid, `set_mapping('photogallery_submission', old, new, true)`, `add_related_files(..., 'submission', 'photogallery_submission')`; after_execute regenerates thumbnails.
- [ ] Tests: `test_get_contexts_for_userid`, `test_export_user_data`, `test_delete_data_for_user`, `test_delete_data_for_users`, `test_delete_data_for_all_users_in_context` (each asserts files and thumbnails gone — Review Focus 5), `test_backup_restore_with_userinfo` (submissions + files restored, user mapped), `test_backup_without_userinfo_has_no_submissions`, `test_reset_removes_submissions`, `test_delete_instance_removes_submissions`.
- [ ] FAIL → implement → PASS → also run core `privacy/tests/provider_test.php` → PASS.
- [ ] Commit `Implement privacy provider, backup, reset for student photos`.

### Task 7: Unified display items + mosaic

**Files:** Create `classes/output/item_builder.php`; rewrite `classes/output/preview.php`, `templates/preview.mustache`; modify `photogallery_cm_info_view`. Test: extend `tests/regression_test.php` caption test still passes; new `tests/output_test.php`.

**Produces:** `item_builder::teacher_items(\context_module $ctx, int $galleryid, string $galleryname, array $metadata): array` and `item_builder::student_items(array $submissions, \context_module $ctx, stdClass $viewer): array` → items `{id, url, thumbnailurl, mosaicurl, alt, caption, hascaption, source: 'teacher'|'student', authorname?, authorpicture?, pending?, canedit?, editurl?, deleteurl?, timecreated}`.
- Mosaic: teacher items first, then visible published student items, sliced to previewcount; layout class `mod-photogallery-mosaic--n{count}` where count = number of tiles actually shown (min(previewcount, total)); "+N" on last tile when total > shown. Buttons: "Abrir galeria", and "Enviar minha foto" when `can_submit`.
- [ ] `test_mosaic_layout_class_per_count` (DataProvider 3,4,5,6,8,9,12 + fewer photos than previewcount), `test_mosaic_hides_pending_and_other_group`, `test_mosaic_shows_submit_button_only_when_allowed`.
- [ ] FAIL → implement → PASS → commit `Rebuild the course page mosaic on unified items`.

### Task 8: Gallery page (masonry, tabs, group filter)

**Files:** Rewrite `view.php` body, `classes/output/gallery.php`, `templates/gallery.mustache`. Test: `tests/output_test.php`.
- Header row: title, "Enviar minha foto" (if can_submit; shows "X de N"), "Gerenciar galeria" (manage), "Moderação (n)" (moderate, n pending).
- Tabs `?filter=all|teacher|students` only when student items exist; `groups_print_activity_menu` when the activity uses groups.
- Masonry via CSS columns; own pending card shows badge "Aguardando aprovação" and Editar/Apagar links.
- [ ] `test_gallery_filters`, `test_own_pending_visible_only_to_owner` → FAIL → implement → PASS → commit `Redesign the full gallery`.

### Task 9: Manage gallery (editmetadata)

**Files:** Modify `editmetadata.php`, `classes/form/metadata.php` (only rendering and order controls; keep save logic), create `templates/manage.mustache` if needed. Test: existing `metadata_manager_test` + `test_move_buttons_reorder` in `tests/metadata_manager_test.php`.
- Thumbnail grid + side editing panel per spec; per-item "Mover para cima/baixo" submit buttons that change `sortorder` server-side (no JS); missing alt text flag; "Moderação" tab link for moderators.
- [ ] Test FAIL → implement → PASS → commit `Redesign the manage gallery screen`.

### Task 10: Lightbox, styles, JS

**Files:** Rewrite `amd/src/lightbox.js`, rebuild `amd/build/lightbox.min.js(.map)`, rewrite `styles.css`.
- Lightbox reads `data-action="open-image"` items inside the same `[data-region="photogallery"]`; shows author, caption, counter, thumbnail strip; keyboard ←/→/Esc; focus trap; restores focus; respects `prefers-reduced-motion`. Optional drag-reorder enhancement in manage screen writes the order into the existing hidden sortorder fields (no web service).
- Build: try `npx grunt amd --root=public/mod/photogallery` in the local Moodle (install Moodle's npm deps; skip packages fetched from github). If impossible, build with Moodle's babel config manually and report to the user that grunt only runs in CI.
- [ ] Manual check: Playwright screenshots of mosaic (3/5/12), gallery, lightbox, manage, moderation, submit in light and dark (`data-bs-theme="dark"`).
- [ ] Commit `New lightbox and stylesheet`.

### Task 11: Final verification and release

- [ ] README/CHANGES updated for 2.0 (pt/en features, privacy note), screenshots in `docs/screenshots` replaced.
- [ ] Full local: phplint, phpcs (0 warnings), phpdoc, validate, savepoints, mustache, PHPUnit full plugin suite + core privacy provider test, upgrade from a DB at version 2026080800.
- [ ] Push branch once; report result of the single Actions run.
