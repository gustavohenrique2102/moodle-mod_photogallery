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
 * Web services of the photo gallery.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_photogallery_set_image_order' => [
        'classname' => \mod_photogallery\external\set_image_order::class,
        'description' => 'Saves the order of the photographs of a gallery.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/photogallery:manage',
    ],
    'mod_photogallery_get_photos' => [
        'classname' => \mod_photogallery\external\get_photos::class,
        'description' => 'Returns one page of the photos a user can see in a gallery.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/photogallery:view',
    ],
];
