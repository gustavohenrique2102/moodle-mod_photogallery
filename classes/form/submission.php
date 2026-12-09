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
 * Form used by students to add or change a photo.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_photogallery\form;

use mod_photogallery\local\metadata_manager;
use mod_photogallery\local\submission_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;

require_once($CFG->libdir . '/formslib.php');

/**
 * Photo, text, alternative text and, when needed, the group.
 *
 * Custom data: gallery (record), fileoptions (array), groups (id => name),
 * isnew (bool), count (int).
 */
class submission extends \moodleform {
    /**
     * Defines the form.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;
        $gallery = $this->_customdata['gallery'];
        $isnew = !empty($this->_customdata['isnew']);
        $groups = $this->_customdata['groups'] ?? [];

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'submissionid');
        $mform->setType('submissionid', PARAM_INT);

        if ($isnew) {
            $mform->addElement(
                'static',
                'submissioncount',
                '',
                get_string('submissioncount', 'mod_photogallery', (object) [
                    'count' => (int) ($this->_customdata['count'] ?? 0),
                    'max' => (int) $gallery->maxpersubmitter,
                ])
            );
        }

        $mform->addElement(
            'filemanager',
            'photo',
            get_string('submissionphoto', 'mod_photogallery'),
            null,
            $this->_customdata['fileoptions']
        );
        $mform->addRule('photo', get_string('required'), 'required', null, 'client');

        $mform->addElement(
            'textarea',
            'caption',
            get_string('submissioncaption', 'mod_photogallery'),
            ['rows' => 4, 'maxlength' => metadata_manager::CAPTION_MAX_LENGTH]
        );
        $mform->setType('caption', PARAM_TEXT);
        $mform->addRule('caption', get_string('required'), 'required', null, 'client');
        $mform->addHelpButton('caption', 'submissioncaption', 'mod_photogallery');

        $mform->addElement(
            'text',
            'alttext',
            get_string('submissionalttext', 'mod_photogallery'),
            ['size' => 60, 'maxlength' => submission_manager::ALTTEXT_MAX_LENGTH]
        );
        $mform->setType('alttext', PARAM_TEXT);
        $mform->addRule('alttext', get_string('required'), 'required', null, 'client');
        $mform->addHelpButton('alttext', 'submissionalttext', 'mod_photogallery');

        if ($isnew && count($groups) > 1) {
            $mform->addElement('select', 'groupid', get_string('group'), $groups);
            $mform->setType('groupid', PARAM_INT);
        }

        if (!empty($this->_customdata['returned'])) {
            // The photo is already hidden; say what sending it again does.
            $notice = empty($gallery->requireapproval) ? 'submissionresendnotice' : 'submissionresendapprovalnotice';
        } else if (!empty($gallery->requireapproval)) {
            $notice = $isnew ? 'submissionapprovalnotice' : 'submissionreapprovalnotice';
        } else {
            $notice = null;
        }
        if ($notice !== null) {
            $mform->addElement('static', 'approvalnotice', '', get_string($notice, 'mod_photogallery'));
        }

        if (!empty($this->_customdata['returned'])) {
            $submitlabel = get_string('sendagain', 'mod_photogallery');
        } else {
            $submitlabel = get_string($isnew ? 'submitphoto' : 'savechanges', $isnew ? 'mod_photogallery' : 'core');
        }
        $this->add_action_buttons(true, $submitlabel);
    }

    /**
     * Validates the photo, the texts and the group on the server.
     *
     * @param array $data Submitted values.
     * @param array $files Submitted files.
     * @return array Field errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $isnew = !empty($this->_customdata['isnew']);

        $caption = trim((string) ($data['caption'] ?? ''));
        if ($caption === '') {
            $errors['caption'] = get_string('required');
        } else if (\core_text::strlen($caption) > metadata_manager::CAPTION_MAX_LENGTH) {
            $errors['caption'] = get_string('captiontoolong', 'mod_photogallery', metadata_manager::CAPTION_MAX_LENGTH);
        }

        $alttext = trim((string) ($data['alttext'] ?? ''));
        if ($alttext === '') {
            $errors['alttext'] = get_string('required');
        } else if (\core_text::strlen($alttext) > submission_manager::ALTTEXT_MAX_LENGTH) {
            $errors['alttext'] = get_string('alttexttoolong', 'mod_photogallery', submission_manager::ALTTEXT_MAX_LENGTH);
        }

        $draftitemid = (int) ($data['photo'] ?? 0);
        try {
            $stats = \mod_photogallery\local\image_validator::get_draft_stats(
                $draftitemid,
                $this->_customdata['fileoptions']
            );
            if ($stats['count'] !== 1) {
                $errors['photo'] = get_string('submissionphotorequired', 'mod_photogallery');
            }
        } catch (\moodle_exception $exception) {
            $errors['photo'] = $exception->getMessage();
        }

        $groups = $this->_customdata['groups'] ?? [];
        if ($isnew && count($groups) > 1 && !isset($groups[(int) ($data['groupid'] ?? 0)])) {
            $errors['groupid'] = get_string('invalidsubmissiongroup', 'mod_photogallery');
        }

        return $errors;
    }
}
