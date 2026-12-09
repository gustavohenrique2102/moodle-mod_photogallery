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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Drag and drop reordering of the gallery photographs.
 *
 * Uses the core sortable list, which also offers a keyboard "Move" dialog
 * when a photograph is activated with Enter or Space. Each drop is saved
 * at once.
 *
 * @module     mod_photogallery/reorder
 * @copyright  2026 Gustavo Soares
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import $ from 'jquery';
import Ajax from 'core/ajax';
import Notification from 'core/notification';
import SortableList from 'core/sortable_list';
import {add as addToast} from 'core/toast';
import {getString} from 'core/str';

/**
 * Photographs in the list. While dragging, the core sortable list adds a
 * floating copy of the moved item to the list, marked with this class.
 *
 * @type {String}
 */
const ITEMS = ':scope > [data-id]:not(.sortable-list-is-dragged)';

/**
 * Updates the position badges after a move.
 *
 * @param {HTMLElement} list Sortable list.
 */
const renumber = (list) => {
    const offset = parseInt(list.dataset.offset || '0', 10);
    list.querySelectorAll(ITEMS).forEach((item, index) => {
        item.querySelector('[data-region="position"]').textContent = String(offset + index + 1);
    });
};

/**
 * Starts reordering on one Order page.
 *
 * Saves run one at a time: a drop made while a save is running is sent when
 * that save ends, with the order the list has then. If a save fails, the list
 * goes back to the last order the server accepted.
 *
 * @param {String} selector Root element selector.
 */
export const init = (selector) => {
    const root = document.querySelector(selector);
    const list = root ? root.querySelector('[data-region="order-list"]') : null;
    if (!list || list.dataset.initialised) {
        return;
    }
    list.dataset.initialised = '1';

    const cmid = parseInt(root.dataset.cmid, 10);
    const sortable = new SortableList(list, {isHorizontal: true});
    let saved = Array.from(list.querySelectorAll(ITEMS));
    let saving = false;
    let pending = false;

    const restore = () => {
        saved.forEach((item) => list.appendChild(item));
        renumber(list);
    };

    const save = () => {
        if (saving) {
            pending = true;
            return;
        }
        saving = true;
        list.setAttribute('aria-busy', 'true');
        const items = Array.from(list.querySelectorAll(ITEMS));
        Ajax.call([{
            methodname: 'mod_photogallery_set_image_order',
            args: {cmid: cmid, imageids: items.map((item) => parseInt(item.dataset.id, 10))},
        }])[0]
            .then(() => {
                saved = items;
                if (!pending) {
                    addToast(getString('ordersaved', 'mod_photogallery'));
                }
                return null;
            })
            .catch((error) => {
                pending = false;
                restore();
                Notification.exception(error);
            })
            .then(() => {
                saving = false;
                list.removeAttribute('aria-busy');
                if (pending) {
                    pending = false;
                    save();
                }
                return null;
            })
            .catch(Notification.exception);
    };

    // Name photographs by their caption or file name in the Move dialog.
    sortable.getElementName = (element) => $.Deferred().resolve(
        element.find('.mod-photogallery-order-label').text().trim()
    );

    $(list).on(SortableList.EVENTS.DROP, '[data-id]', (event, info) => {
        if (!info.positionChanged) {
            return;
        }
        renumber(list);
        save();
    });
};
