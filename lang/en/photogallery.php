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
 * English language strings for the Photo gallery activity.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allowsubmissions'] =
    'Allow students to add photos';
$string['allowsubmissions_help'] =
    'When enabled, each student can add their own photos with a short text, for example to introduce themselves or to record an activity. Photos are not graded.';
$string['alttexttoolong'] =
    'The alternative text cannot be longer than {$a} characters.';
$string['animatedimagenotsupported'] =
    'The photograph "{$a}" is animated. Only static JPEG, PNG, and WebP images are supported.';
$string['approvalisoff'] =
    'Student photos are published without approval.';
$string['approvalison'] =
    'Teacher approval is required.';
$string['approve'] =
    'Approve';
$string['approveall'] =
    'Approve all on this page';
$string['awaitingapproval'] =
    'Waiting for approval';
$string['backtogallery'] =
    'Back to gallery';
$string['batchuploadinfo'] =
    'To upload several photographs at once, select the files on your computer and drag them all into the area above.';
$string['captiontoolong'] =
    'The text cannot be longer than {$a} characters.';
$string['changesetting'] =
    'Change';
$string['classphotos'] =
    'Class photos';
$string['completiondetail:submissions'] =
    'Photos published: {$a}';
$string['completionsubmissions'] =
    'Student must have this many published photos';
$string['completionsubmissions_help'] =
    'The activity is complete when the student has at least this many photos visible to the class. Photos waiting for approval or returned with a comment do not count.';
$string['completionsubmissionsneedsubmissions'] =
    'Turn on "Allow students to add photos" to use this condition.';
$string['completionsubmissionstoomany'] =
    'The number of photos can\'t be more than the photos each student may add.';
$string['coveralwaysfirst'] =
    'Cover, always first';
$string['coverheading'] =
    'Featured image';
$string['coverimage'] =
    'Featured image';
$string['coverimage_help'] =
    'This image will be displayed first and will occupy the main position in the mosaic. If no image is added, the first photograph in the gallery will be used automatically.';
$string['deletephoto'] =
    'Delete photo';
$string['deletephotoconfirm'] =
    'Delete this photo? This cannot be undone.';
$string['downloadbusy'] =
    'Too many downloads of this gallery are being prepared. Try again in a few minutes.';
$string['downloadfile'] =
    'Download ZIP file';
$string['downloadintro'] =
    'The ZIP file is prepared in the background and kept for one day. You get a notification when it is ready. You keep one prepared file per gallery: preparing another, for any group, replaces it. Limit: {$a->files} photos or {$a->size}.';
$string['downloadoutdated'] =
    'The prepared ZIP file no longer matches the gallery, or what you may see in it, so it was removed. Prepare it again to get the current photos.';
$string['downloadprepare'] =
    'Prepare ZIP file';
$string['downloadprepareagain'] =
    'Prepare again with the current photos';
$string['downloadpreparing'] =
    'Your download is being prepared. Come back to this page, or open the link in the notification.';
$string['downloadreadyinfo'] =
    'Prepared on {$a->time} ({$a->size}).';
$string['downloadzip'] =
    'Download photos (ZIP)';
$string['editedafterapproval'] =
    'Changed after it was approved';
$string['editmetadata'] =
    'Manage gallery';
$string['editmetadatatitle'] =
    'Manage gallery: {$a}';
$string['editphoto'] =
    'Edit my photo';
$string['eventimagemetadataupdated'] =
    'Image metadata updated';
$string['eventsubmissionapproved'] =
    'Student photo approved';
$string['eventsubmissioncreated'] =
    'Student photo added';
$string['eventsubmissiondeleted'] =
    'Student photo deleted';
$string['eventsubmissionreturned'] =
    'Student photo returned';
$string['eventsubmissionupdated'] =
    'Student photo updated';
$string['featuredimagefixed'] =
    'The featured image remains in the first position. To replace it, edit the gallery settings.';
$string['featuredimageposition'] =
    'Position 1 — fixed featured image';
$string['feedbackfor'] =
    'What should {$a} change?';
$string['feedbackfromteacher'] =
    'Comment from your teacher';
$string['feedbackhelp'] =
    'The photo is hidden from the class until the student sends it again.';
$string['feedbackrequired'] =
    'Write a comment so the student knows what to change.';
$string['feedbacksent'] =
    'Comment sent to the student';
$string['feedbacktoolong'] =
    'The comment can have at most {$a} characters.';
$string['filterall'] =
    'All';
$string['filterphotos'] =
    'Filter photos';
$string['filterstudents'] =
    'From the class';
$string['filterteacher'] =
    'From the teacher';
$string['fixandresend'] =
    'Change and send again';
$string['galleryareatoolarge'] =
    'The gallery photographs exceed the combined storage limit of {$a}.';
$string['gallerysettings'] = 'Gallery settings';
$string['imagealt'] =
    'Photograph {$a->number} from the {$a->gallery} gallery';
$string['imagedimensionstoolarge'] =
    'The photograph "{$a->filename}" exceeds the limit of {$a->maxdimension} pixels per side or {$a->maxmegapixels} megapixels.';
$string['imageposition'] =
    'Photograph {$a->current} of {$a->total}';
$string['imageprocessingunavailable'] =
    'The server cannot safely process the image format used by "{$a}".';
$string['images'] = 'Photographs';
$string['images_help'] =
    'Upload static JPEG, PNG, or WebP photographs. A gallery can contain up to 100 photographs including the featured image, with a limit of 10 MB per file and 200 MB in total. Manage the display order in “Manage gallery”.';
$string['imagetoolarge'] =
    'The photograph "{$a}" exceeds the allowed file size.';
$string['imagetotalpixelstoolarge'] =
    'The selected photographs exceed the combined decoded-image limit of {$a} megapixels.';
$string['importpending'] =
    '{$a} ZIP file(s) waiting to be added to this gallery.';
$string['importqueued'] =
    'The photos of the ZIP file are being added in the background. You will get a notification when they are ready.';
$string['importseparator'] = 'OR';
$string['importzip'] = 'Import compressed folder';
$string['importzip_help'] =
    'Compress static JPEG, PNG, or WebP photographs as a ZIP file and upload it. After you save, the photographs are checked and added in the background, and you get a notification when they are in. The ZIP file is deleted afterwards.';
$string['invalidimage'] =
    'The file "{$a}" is not a valid static JPEG, PNG, or WebP photograph.';
$string['invalidmaxpersubmitter'] =
    'Choose between 1 and 3 photos per student.';
$string['invalidsubmission'] =
    'This photo does not belong to this gallery.';
$string['invalidsubmissiongroup'] =
    'Choose one of your groups for this photo.';
$string['invalidtargetposition'] =
    'Enter a position between {$a->minimum} and {$a->maximum}.';
$string['invalidzip'] =
    'The uploaded file is not a valid ZIP archive.';
$string['invalidzipimage'] =
    'The file "{$a}" has an image extension, but its content is not a valid photograph.';
$string['lightboxtitle'] = 'Photograph viewer';
$string['managephotos'] = 'Manage photos';
$string['managephotosintro'] =
    'Add new photographs, remove existing images, or import a compressed folder. To upload multiple images at once, select the files on your computer and drag them all into the photographs field.';
$string['managephotosnotice'] =
    'Photographs removed from this file manager will be deleted from the gallery after you save the changes.';
$string['managephotostitle'] =
    'Manage photos: {$a}';
$string['maxpersubmitter'] =
    'Photos per student';
$string['maxpersubmitter_help'] =
    'The maximum number of photos each student can have in the gallery, including those waiting for approval. This limit is separate from the limit for the teacher\'s photos.';
$string['mediaconflict'] =
    'The photograph was replaced while it was being processed. No changes were made.';
$string['medialockfailed'] =
    'The gallery is being updated by another process. Please wait and try again.';
$string['mediaretry'] =
    'Some photos could not be processed and will be tried again later.';
$string['messagedownloadfailedbody'] =
    'The ZIP file of {$a->gallery} ({$a->course}) could not be prepared: {$a->error} {$a->url}';
$string['messagedownloadfailedsubject'] =
    'Your download of {$a->gallery} could not be prepared';
$string['messagedownloadreadybody'] =
    'The ZIP file of {$a->gallery} ({$a->course}) is ready. It is kept for one day: {$a->url}';
$string['messagedownloadreadysubject'] =
    'Your download of {$a->gallery} is ready';
$string['messageimportdonebody'] =
    '{$a->count} photo(s) from your ZIP file were added to {$a->gallery} ({$a->course}): {$a->url}';
$string['messageimportdonesubject'] =
    'Photos added to {$a->gallery}';
$string['messageimportfailedbody'] =
    'No photos from your ZIP file were added to {$a->gallery} ({$a->course}): {$a->error} {$a->url}';
$string['messageimportfailedsubject'] =
    'The ZIP file for {$a->gallery} could not be imported';
$string['messageprovider:download'] =
    'Your gallery download is ready';
$string['messageprovider:import'] =
    'Photos from a ZIP file were added to a gallery';
$string['messageprovider:submissionapproved'] =
    'Your photo was approved';
$string['messageprovider:submissionpending'] =
    'Student photo waiting for approval';
$string['messageprovider:submissionreturned'] =
    'Your photo was returned with a comment';
$string['messagesubmissionapprovedbody'] =
    'Your photo in "{$a->gallery}" ({$a->course}) is now visible to the class.

See the gallery: {$a->url}';
$string['messagesubmissionapprovedsubject'] =
    'Your photo in {$a->gallery} was approved';
$string['messagesubmissionpendingbody'] =
    '{$a->author} added a photo to "{$a->gallery}" ({$a->course}). It waits for your approval.

Review it: {$a->url}';
$string['messagesubmissionpendingsubject'] =
    'New photo to review in {$a->gallery}';
$string['messagesubmissionreturnedbody'] =
    'A teacher sent your photo in "{$a->gallery}" ({$a->course}) back to you with this comment:

{$a->feedback}

Change it and send it again: {$a->url}';
$string['messagesubmissionreturnedsubject'] =
    'Your photo in {$a->gallery} needs a change';
$string['metadataconflict'] =
    'The gallery changed while this page was open. Your changes were not saved. Review the current values and try again.';
$string['metadataintro'] =
    'Add a caption, alternative text for people who use screen readers, and set the display order. The featured image always remains first.';
$string['metadatalockfailed'] =
    'The gallery is currently being changed by another request. Wait a moment and try again.';
$string['metadataupdated'] =
    'The captions and alternative text have been updated.';
$string['metadatavaluetoolong'] =
    'This metadata value cannot contain more than {$a} characters.';
$string['missingalttext'] =
    'No description for screen readers';
$string['moderationstatus'] =
    'Photo status';
$string['modulename'] = 'Photo gallery';
$string['modulename_help'] =
    '<h4>Key features</h4>
    <p>Allows several photographs to be uploaded, one image to be featured, and the collection to be displayed as a mosaic, grid, and enlarged viewer.</p>

    <h4>Ways to use it</h4>
    <p>The gallery can be used for event records, institutional presentations, highlights, visual announcements and educational content.</p>';
$string['modulename_summary'] =
    'Displays photographs in a course-page mosaic and a complete gallery with an enlarged viewer.';
$string['modulename_tip'] =
    'Add objective alternative text and useful captions to make the gallery more accessible.';
$string['modulenameplural'] = 'Photo galleries';
$string['movephoto'] =
    'Move {$a}';
$string['movephotodown'] =
    '↓ Move down';
$string['movephotonumber'] =
    'Move photo {$a} to this position';
$string['movephotoup'] =
    '↑ Move up';
$string['movetoposition'] =
    'Move';
$string['nextimage'] = 'Next photograph';
$string['noautocompletioninline'] =
    'Completion based on viewing cannot be used because this activity displays its photographs directly on the course page.';
$string['nogroupforsubmission'] =
    'This gallery shows photos by group. You are not in a group yet, so you cannot add a photo. Ask your teacher to add you to a group.';
$string['noimages'] = 'No photographs have been added to this gallery.';
$string['noimagesyetsubmit'] =
    'No photos yet. Be the first to add yours.';
$string['nopendingphotos'] =
    'No photos are waiting for approval.';
$string['nophotosmetadata'] =
    'The gallery does not yet contain photographs to edit.';
$string['nopublishedphotos'] =
    'No student photos have been published yet.';
$string['noreturnedphotos'] =
    'No photos are waiting for changes from students.';
$string['opengallery'] =
    'Open gallery';
$string['orderhelp'] =
    'Drag the photos into the order you want. Each change is saved at once. With the keyboard, move to a photo and press Enter to choose its new place.';
$string['ordernotenough'] =
    'Add at least two photos to change the order.';
$string['ordersaved'] =
    'New order saved.';
$string['pendingcount'] =
    '{$a} pending';
$string['pendingtab'] =
    'Pending ({$a})';
$string['photoalttext'] =
    'Alternative text';
$string['photoalttext_help'] =
    'Objectively describe the visual content of the photograph for people who use screen readers.';
$string['photocaption'] =
    'Caption';
$string['photocaption_help'] =
    'Visible text that identifies or provides context for the photograph. The caption may be displayed below the image or in the enlarged viewer.';
$string['photogallery:addinstance'] = 'Add a new photo gallery';
$string['photogallery:downloadall'] =
    'Download all photos as a ZIP file';
$string['photogallery:manage'] = 'Manage the gallery photos';
$string['photogallery:moderate'] =
    'Approve and delete photos added by students';
$string['photogallery:submit'] =
    'Add own photos to a shared gallery';
$string['photogallery:view'] = 'View the photo gallery';
$string['photogalleryname'] = 'Gallery name';
$string['photogalleryname_help'] =
    'Enter a name identifying the event, course, or set of photographs.';
$string['photoitem'] =
    'Photograph {$a}';
$string['photoorder'] =
    'Photograph order';
$string['photoordertab'] =
    'Order';
$string['photoorderupdated'] =
    'The photograph order has been updated.';
$string['photoreturned'] =
    'The photo was returned to the student.';
$string['photosapproved'] =
    'Photos approved: {$a}.';
$string['photosimported'] =
    '{$a} photographs were imported from the ZIP archive.';
$string['photostrip'] =
    'All photos';
$string['photosupdated'] =
    'The gallery photographs have been updated.';
$string['photounavailable'] =
    'This photo is not available right now.';
$string['pluginadministration'] = 'Photo gallery administration';
$string['pluginname'] = 'Photo gallery';
$string['previewcount'] = 'Photos displayed in the mosaic';
$string['previewcount_help'] =
    'Defines how many photographs are displayed directly on the course page or site home page. All other photographs remain available on the full gallery page.';
$string['previewphotos'] = '{$a} photos';
$string['previousimage'] = 'Previous photograph';
$string['privacy:metadata:core_files'] =
    'The photos added by students are stored with the Moodle file system. Photos added by teachers are course content and are not linked to a user.';
$string['privacy:metadata:photogallery_submission'] =
    'Photos that students add to a gallery, with their text.';
$string['privacy:metadata:photogallery_submission:alttext'] =
    'The description of the photo for screen readers.';
$string['privacy:metadata:photogallery_submission:caption'] =
    'The text written by the student.';
$string['privacy:metadata:photogallery_submission:feedback'] =
    'The comment a teacher wrote when returning the photo to its author.';
$string['privacy:metadata:photogallery_submission:groupid'] =
    'The group the photo was shared with.';
$string['privacy:metadata:photogallery_submission:status'] =
    'Whether the photo is published or waiting for approval.';
$string['privacy:metadata:photogallery_submission:timecreated'] =
    'When the photo was added.';
$string['privacy:metadata:photogallery_submission:timemodified'] =
    'When the photo or its text was last changed.';
$string['privacy:metadata:photogallery_submission:userid'] =
    'The student who added the photo.';
$string['privacy:statuspending'] =
    'Waiting for approval';
$string['privacy:statuspublished'] =
    'Published';
$string['privacy:statusreturned'] =
    'Returned with a comment';
$string['privacy:submissionspath'] =
    'My photos';
$string['publishedtab'] =
    'Published ({$a})';
$string['remainingphotos'] = '+{$a}';
$string['remainingphotosaccessible'] =
    '{$a} more photographs are available in this viewer.';
$string['requireapproval'] =
    'Require teacher approval';
$string['requireapproval_help'] =
    'When enabled, student photos are only shown to the class after a teacher approves them. If a student changes the text or replaces an approved photo, it is hidden again until it is approved.';
$string['resetsubmissions'] =
    'Delete photos added by students';
$string['returnedstatus'] =
    'Returned for changes';
$string['returnedtab'] =
    'Returned ({$a})';
$string['returntoauthor'] =
    'Return to the student with a comment';
$string['savemetadata'] =
    'Save captions and accessibility';
$string['savephotos'] =
    'Save photo changes';
$string['sendagain'] =
    'Send again';
$string['sendback'] =
    'Return photo';
$string['studentphotoalt'] =
    'Photo by {$a}';
$string['submissionalttext'] =
    'Description for screen readers';
$string['submissionalttext_help'] =
    'Describe what the photo shows for people who cannot see it, for example "Three students planting a tree in the school garden". Screen readers read this text aloud.';
$string['submissionapprovalnotice'] =
    'Your photo will be shown to the class after a teacher approves it.';
$string['submissioncaption'] =
    'Text';
$string['submissioncaption_help'] =
    'A few words shown with your photo, for example who is in it or what it shows. Up to 500 characters.';
$string['submissionchanged'] =
    'This photo changed after the page was opened. Look at it again before deciding.';
$string['submissioncount'] =
    'You have added {$a->count} of {$a->max} photos.';
$string['submissioncreated'] =
    'Your photo has been added to the gallery.';
$string['submissiondeleted'] =
    'The photo has been deleted.';
$string['submissionlimitinfo'] =
    'You can add up to {$a->max} photos to this gallery. You have added {$a->count}.';
$string['submissionlimitreached'] =
    'You have already added the maximum number of photos allowed in this gallery.';
$string['submissionpending'] =
    'Your photo has been sent. It will be shown to the class after a teacher approves it.';
$string['submissionphoto'] =
    'Photo';
$string['submissionphotorequired'] =
    'Add exactly one photo.';
$string['submissionreapprovalnotice'] =
    'If you change the photo or its text, it is hidden from the class until a teacher approves it again.';
$string['submissionresendapprovalnotice'] =
    'When you send it again, a teacher reviews it before the class sees it.';
$string['submissionresendnotice'] =
    'When you send it again, the photo goes back to the class.';
$string['submissionschangednotapproved'] =
    '{$a} photo(s) changed after the page was opened and were not approved. Look at them again.';
$string['submissionsdisabled'] =
    'This gallery does not accept photos from students.';
$string['submissionssettings'] =
    'Student contributions';
$string['submissionupdated'] =
    'Your photo has been updated.';
$string['submissionupdatedpending'] =
    'Your photo has been updated and is waiting for approval again.';
$string['submitphoto'] =
    'Add my photo';
$string['targetposition'] =
    'New position';
$string['targetposition_help'] =
    'Enter the position where the photograph should appear and click “Move”. The other photographs will be reorganised automatically.';
$string['targetpositionforphoto'] =
    'New position for photo {$a}';
$string['taskcleanupdownloads'] =
    'Delete old gallery downloads';
$string['taskgeneratepreviews'] = 'Generate Photo gallery previews';
$string['teacherphotos'] =
    'Teacher photos';
$string['thumbnailpending'] =
    'Preview being prepared';
$string['toomanyimages'] =
    'The gallery can contain no more than {$a} photographs.';
$string['totalphotos'] = '{$a} photographs';
$string['unpublishedmedia'] =
    '{$a} photo(s) are hidden from the gallery until they are processed. Photos restored from a backup or kept from an older version are cleaned in the background (this needs cron). A photo that cannot be processed stays hidden: replace it in the activity settings.';
$string['unreadystudentphotos'] =
    '{$a} student photo(s) restored from a backup are hidden until they are checked in the background (this needs cron). A photo that keeps failing stays hidden; its author can replace it.';
$string['viewmorephotos'] = 'View more photos';
$string['zipareatoolarge'] =
    'The imported photographs would exceed the gallery storage limit of {$a}.';
$string['zipcaptionsfile'] =
    'captions.csv';
$string['zipcolumnalttext'] =
    'Alternative text';
$string['zipcolumnauthor'] =
    'Author';
$string['zipcolumncaption'] =
    'Caption';
$string['zipcolumnfile'] =
    'File';
$string['zipcompressionratio'] =
    'The compressed entry "{$a}" has an unsafe compression ratio.';
$string['zipcreatefailed'] =
    'The ZIP file could not be created. Try again later.';
$string['zipfolderclass'] =
    'class';
$string['zipfolderteacher'] =
    'teacher';
$string['zipimagetoolarge'] =
    'The photograph "{$a}" exceeds the allowed file size.';
$string['zipinvalidpath'] =
    'The ZIP entry "{$a}" has an invalid or unsafe path.';
$string['zipnoimages'] =
    'The ZIP archive does not contain compatible photographs.';
$string['zipnothing'] =
    'There are no photos to download yet.';
$string['ziptoolarge'] =
    'This gallery is too large to download in one file (limit {$a->files} photos or {$a->size}). Pick a group, or ask the site administrator.';
$string['ziptoomanyentries'] =
    'The ZIP archive contains more than {$a} entries.';
