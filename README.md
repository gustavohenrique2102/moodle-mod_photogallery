[![Moodle Plugin CI](https://github.com/gustavohenrique2102/moodle-mod_photogallery/actions/workflows/moodle-ci.yml/badge.svg)](https://github.com/gustavohenrique2102/moodle-mod_photogallery/actions/workflows/moodle-ci.yml)

# Photo gallery (`mod_photogallery`)

Activity module for Moodle 5.2 that displays photographs as a course-page
mosaic and as a complete gallery with an accessible enlarged viewer.

## Main features

- Multiple image upload and ZIP folder import (the photos of a ZIP file are
  checked and added in the background after saving, with a notification).
- Optional featured image.
- Course-page mosaic with 3, 4, 5, 6, 8, 9, or 12 tiles.
- Captions and alternative text in **Manage gallery**, and drag-and-drop
  ordering in **Manage gallery > Order** (also works with the keyboard).
- Shared gallery: students can add their own photos with a short text.
- Optional teacher approval for student photos, and sending a photo back to
  the student with a comment.
- Notifications for photos waiting for approval, approved, or sent back.
- Completion rule: the student must have at least N published photos.
- Download of all published photos as a ZIP file, with a spreadsheet of
  captions.
- Groups and groupings support for student photos.
- Gallery page that keeps each photo's proportions, and a keyboard-accessible
  viewer with a thumbnail strip.
- Colours follow the site theme's primary colour.
- Generated and cached thumbnails.
- Backup, restore, duplication, course reset, and full Privacy API support.

## Shared gallery

Turn on **Allow students to add photos** in the activity settings to let each
student add up to 1, 2, or 3 photos, each with a short text. Student photos do
not count towards the 100-photo limit of the teacher's photos and are not
graded.

- **Require teacher approval** keeps new photos hidden from the class until a
  moderator approves them. Changing the text or replacing an approved photo
  hides it again until it is approved.
- Students describe each photo for screen readers (required) besides the
  short text shown to the class.
- Students can delete their own photos at any time; deletion is immediate.
- Teachers, non-editing teachers, and managers moderate in **Manage gallery >
  Class photos** (`mod/photogallery:moderate`). Students need
  `mod/photogallery:submit`.
- A moderator can **send a photo back** with a comment instead of deleting
  it. The student sees the comment, changes the photo or the text, and sends
  it again. A photo that was sent back is hidden from the class and still
  counts towards the student's limit.
- Approving, sending back, or deleting applies to the version the moderator
  saw: if the student changed the photo meanwhile, nothing happens and the
  moderator is asked to look again.
- Moderators get a notification when a photo waits for approval, and students
  get one when their photo is approved or sent back. Each user can change how
  they receive them in their notification preferences.
- With **Completion conditions > Add photos**, the activity is complete once
  the student has 1, 2, or 3 published photos. Photos waiting for approval or
  sent back do not count, nor do restored photos until they have been checked.
- In separate groups mode, students only see photos from their own groups,
  and moderators without **Access all groups** only see and moderate photos
  from their own groups. Teacher photos are always visible to everyone who
  can view the activity.

## Downloading the gallery

**Download photos (ZIP)** on the gallery page
(`mod/photogallery:downloadall`, given to teachers, non-editing teachers, and
managers) prepares a ZIP file in the background (Moodle cron must be running).
The user gets a notification when it is ready and downloads it from the same
page. Only that user can download it, and it is deleted after one day. It
contains:

- `teacher/`: the teacher's photos, numbered in display order;
- `class/`: published student photos, named after their author;
- `captions.csv`: file name, author, caption, and alternative text of each
  photo. Cells that start like a spreadsheet formula (`=`, `+`, `-`, `@`) get
  an apostrophe in front, so they open as text.

Folder and column names follow the user's language. Only published photos are
included. In separate groups mode the file follows
the group selected on the gallery page. A download holds at most 1,000 photos
or 2 GB; for a larger gallery, pick a group first. The request is checked
against these limits before anything is built. Asking again while a download
is being prepared does not start a second one, and at most 5 downloads of one
activity wait to be prepared at a time. Each user keeps one prepared file per
activity: preparing another, for any group, replaces it. One user's
downloads are built one at a time, so two requests for different groups end
with the newer file instead of removing each other.

A prepared file is checked again each time it is downloaded: if a photo in it
was sent back, deleted, or changed, its author name, caption, or alternative
text changed, or the user lost access to its group or to full names, the file
is removed and must be prepared again. A new file replaces the earlier one only
after it has passed this check. Each prepared file is kept in a folder
of its own with a manifest that names that exact file, so a download that
starts while a newer file replaces it is checked against its own contents. Sending back, deleting, or changing
a student photo also removes every prepared download of the activity at once.

## Requirements

- Moodle 5.2 or later (`2026042000`).
- PHP GD with JPEG, PNG, and WebP decoding/encoding support.
- PHP `zip`/`ZipArchive` for compressed-folder imports.
- PHP `exif` is recommended for JPEG orientation; a bounded built-in EXIF
  orientation parser is used when the extension is unavailable.

## Installation

Install a clean release ZIP, or copy a clean exported `photogallery` directory
to:

```text
public/mod/photogallery
```

Then visit **Site administration > Notifications** or run the Moodle CLI
upgrade script.

Never publish a working Git checkout below the web document root. In
particular, `.git`, `.svn`, and `.hg` directories must not be present in the
deployed plugin. Build releases with `git archive` (or an equivalent CI
artifact step), and also deny access to version-control and other dotfiles in
the web-server configuration.

## Limits

- Up to 100 photographs per gallery, including the featured image.
- Up to 10 MB per image, subject to the site and course upload limits.
- Up to 200 MB for all gallery photographs combined, including the featured
  image and images selected from a ZIP import.
- Direct uploads and ZIP imports support static JPEG, PNG, and WebP files.
- SVG and animated formats such as GIF, APNG, and animated WebP are rejected.

Image dimensions, decoded pixel count, signature, extension, and MIME type are
validated on the server. Accepted images are re-encoded before permanent
storage. JPEG orientation is applied and embedded EXIF/GPS, IPTC, XMP,
comments, and animation metadata are discarded. Administrators should still
keep the server image library patched and choose upload limits appropriate for
their infrastructure.

Photos restored from a backup, or kept from a version older than 2.0, are
cleaned in the background (Moodle cron must be running). Until that succeeds
they are neither listed nor served, and managers see how many photos are
waiting. A photo that cannot be cleaned stays hidden and should be replaced.

Pages only ever load small previews. While a preview is being prepared, a light
placeholder is shown; the full photo loads only when someone opens it. The gallery
page shows 30 photos at a time, and the course page only builds the tiles it
shows; the photo viewer loads the other photos from the server as the user
moves through them.

Previews of a new student photo are made in the background, so sending a photo
only costs one image check; until the previews exist, a placeholder is shown.

Student photos restored from a backup are re-encoded and get their previews in
the background, in batches. They are left out of the gallery, its counts, and
downloads until they have been checked; a restored file that is not a valid
image is removed. A photo that cannot be read, or fails because of the
database, is never removed: it stays hidden, managers see how many are waiting,
and it is tried again up to 5 times with a growing delay. A teacher's ZIP
import is kept until it is imported or rejected; a ZIP whose import Moodle
gave up on after repeated failures is removed a day after upload. A ZIP import
is dropped if its sender may no longer edit the activity when it runs.

The class photos list in **Manage gallery > Class photos** shows 30 photos per
page. In the photo viewer the preview strip shows the photos around the current
one; it is a single stop for the Tab key, and the arrow keys, Home, and End move
between photos.

The display order is managed in **Manage gallery > Order** by dragging the
photos, or with the keyboard. The featured image always remains first.

## Privacy

Teacher photos are course content and are not linked to a user (the uploader
is cleared when the activity is saved or restored, and by the upgrade to 2.2
for older files). Photos added by
students, with their text, are personal data: the plugin implements the Moodle
Privacy API, so site administrators can export or delete them for each user
(for example, for LGPD or GDPR requests). Course reset can also delete all
student photos while keeping the teacher's photos. The comment a teacher writes
when sending a photo back is stored with the photo and included in the export.

The ZIP download contains student photos and names, so it carries the same
personal data as the gallery itself; `mod/photogallery:downloadall` is marked
as a personal-data risk. Prepared downloads are kept for one day only, and are
deleted at once when a privacy request deletes student photos of the gallery.

Re-encoding removes embedded camera and location metadata, but the visible
photograph and its caption may still contain personal information. Site
administrators must apply their institutional publication, consent, access,
and retention policies, especially for minors.

## Documentation

Documentation, installation instructions, requirements, limits, and usage
information are maintained in this repository.

- Project repository: https://github.com/gustavohenrique2102/moodle-mod_photogallery
- Moodle Plugin CI: https://github.com/gustavohenrique2102/moodle-mod_photogallery/actions

## Support and bug reports

Bug reports, feature requests, and technical questions can be submitted through
the GitHub issue tracker:

https://github.com/gustavohenrique2102/moodle-mod_photogallery/issues

When reporting a problem, please include the Moodle version, PHP version,
database type, steps to reproduce the issue, and any relevant error messages.


## License

GNU GPL v3 or later.

## Screenshots

### Course page mosaic

![Course page mosaic](docs/screenshots/01-course-page-mosaic.png)

### Larger mosaic (12 photographs)

![Course page with a 12-photograph mosaic](docs/screenshots/05-course-page-large-gallery.png)

### Full gallery with teacher and class photos

![Full gallery](docs/screenshots/02-full-gallery.png)

### Accessible photograph viewer

![Photograph viewer](docs/screenshots/03-lightbox-viewer.png)

### Student contribution settings

![Student contribution settings](docs/screenshots/04-gallery-settings.png)

### Moderation queue

![Moderation queue](docs/screenshots/06-moderation.png)

### Adding a student photo

![Adding a student photo](docs/screenshots/07-submit-photo.png)

### Ordering photos by dragging

![Order tab](docs/screenshots/08-order.png)

### Sending a photo back with a comment

![Sending a photo back](docs/screenshots/09-send-back.png)

### What the student sees

![The teacher's comment on the student's photo](docs/screenshots/10-student-comment.png)

### Notification

![Notification of a photo sent back](docs/screenshots/11-notification.png)

