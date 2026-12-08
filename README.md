[![Moodle Plugin CI](https://github.com/gustavohenrique2102/moodle-mod_photogallery/actions/workflows/moodle-ci.yml/badge.svg)](https://github.com/gustavohenrique2102/moodle-mod_photogallery/actions/workflows/moodle-ci.yml)

# Photo gallery (`mod_photogallery`)

Activity module for Moodle 5.2 that displays photographs as a course-page
mosaic and as a complete gallery with an accessible enlarged viewer.

## Main features

- Multiple image upload and ZIP folder import.
- Optional featured image.
- Course-page mosaic with 3, 4, 5, 6, 8, 9, or 12 tiles.
- Captions, alternative text, and manual ordering in **Manage gallery**.
- Shared gallery: students can add their own photos with a short text.
- Optional teacher approval for student photos.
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
- Students can delete their own photos at any time; deletion is immediate.
- Teachers, non-editing teachers, and managers moderate in **Manage gallery >
  Class photos** (`mod/photogallery:moderate`). Students need
  `mod/photogallery:submit`.
- In separate groups mode, students only see photos from their own groups.
  Teacher photos are always visible to everyone who can view the activity.
- Student photos are re-encoded before they are stored, so camera and location
  metadata are removed immediately.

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

The display order is managed in **Manage gallery**, alongside captions and
alternative text. The featured image always remains first.

## Privacy

Teacher photos are course content and are not linked to a user. Photos added by
students, with their text, are personal data: the plugin implements the Moodle
Privacy API, so site administrators can export or delete them for each user
(for example, for LGPD or GDPR requests). Course reset can also delete all
student photos while keeping the teacher's photos.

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
