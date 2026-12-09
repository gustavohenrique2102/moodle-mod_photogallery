// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// any later version.

/**
 * Photo gallery lightbox.
 *
 * The page only holds the photos it shows. The viewer knows how many photos
 * the gallery has and asks the server for the others, a page at a time,
 * when the user moves to them.
 *
 * @module     mod_photogallery/lightbox
 * @copyright  2026 Gustavo Soares
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Modal from 'core/modal';
import * as Notification from 'core/notification';
import {getStrings} from 'core/str';

/** Photos asked for in one request. */
const PAGE_SIZE = 30;

const Selectors = {
    gallery: '[data-region="photogallery"]',
    imageTrigger: '[data-action="open-image"]',
    newWindowNotice: '[data-region="new-window-notice"]',
    remainingPhotosNotice: '[data-region="remaining-photos-notice"]',
    lightboxImage: '[data-region="lightbox-image"]',
    lightboxCaption: '[data-region="lightbox-caption"]',
    lightboxAuthor: '[data-region="lightbox-author"]',
    lightboxThumb: '[data-action="show-image"]',
    lightboxCounter: '[data-region="lightbox-counter"]',
    previousButton: '[data-action="previous-image"]',
    nextButton: '[data-action="next-image"]',
};

let initialised = false;

/**
 * Loads translated labels. The position label is loaded once with markers
 * and filled in for each photo.
 *
 * @param {number} total Total number of images.
 * @returns {Promise<Object>}
 */
const getLabels = async total => {
    const strings = await getStrings([
        {key: 'previousimage', component: 'mod_photogallery'},
        {key: 'nextimage', component: 'mod_photogallery'},
        {key: 'lightboxtitle', component: 'mod_photogallery'},
        {key: 'photostrip', component: 'mod_photogallery'},
        {key: 'imageposition', component: 'mod_photogallery', param: {current: '%current%', total: String(total)}},
    ]);
    return {
        previous: strings[0],
        next: strings[1],
        title: strings[2],
        strip: strings[3],
        position: index => strings[4].replace('%current%', String(index + 1)),
    };
};

/**
 * Reads one photo link of the page.
 *
 * @param {HTMLElement} element Photo link.
 * @returns {Object}
 */
const imageFromTrigger = element => ({
    url: element.dataset.imageUrl || element.href,
    alt: element.dataset.imageAlt || '',
    caption: element.dataset.imageCaption || '',
    author: element.dataset.imageAuthor || '',
    // Never fall back to the original: the strip would download every full photo.
    thumb: element.querySelector('img')?.src || element.dataset.thumbnailUrl || '',
    trigger: element,
});

/**
 * Lists the photos of a gallery: those on the page, and empty places for the others.
 *
 * @param {HTMLElement} gallery Gallery container.
 * @returns {Array} Photo data, or null where a photo is not loaded yet.
 */
const getGalleryImages = gallery => {
    const triggers = Array.from(gallery.querySelectorAll(Selectors.imageTrigger))
        .filter(element => element.dataset.imageUrl || element.href);
    const offset = parseInt(gallery.dataset.sourceOffset || '0', 10);
    const total = Math.max(parseInt(gallery.dataset.sourceTotal || '0', 10), offset + triggers.length);
    const images = new Array(total).fill(null);
    triggers.forEach((element, position) => {
        const index = element.dataset.index !== undefined ? parseInt(element.dataset.index, 10) : offset + position;
        images[Number.isNaN(index) ? offset + position : index] = imageFromTrigger(element);
    });
    return images;
};

/**
 * Loads the photos around a position that are not on the page.
 *
 * @param {HTMLElement} gallery Gallery container with the data-source-* attributes.
 * @param {Array} images Photo list, filled in place.
 * @param {Map} requests Pages already asked for.
 * @param {number} index Wanted position.
 * @returns {Promise<Array<number>>} Positions filled.
 */
const loadAround = (gallery, images, requests, index) => {
    const source = gallery.dataset;
    if (!source.sourceCmid || images[index]) {
        return Promise.resolve([]);
    }
    const offset = Math.floor(index / PAGE_SIZE) * PAGE_SIZE;
    if (!requests.has(offset)) {
        requests.set(offset, Ajax.call([{
            methodname: 'mod_photogallery_get_photos',
            args: {
                cmid: parseInt(source.sourceCmid, 10),
                scope: source.sourceScope || 'gallery',
                filter: source.sourceFilter || 'all',
                groupid: parseInt(source.sourceGroupid || '0', 10),
                offset,
                limit: PAGE_SIZE,
            },
        }])[0].then(result => {
            const filled = [];
            result.photos.forEach(photo => {
                if (photo.index < images.length && !images[photo.index]) {
                    images[photo.index] = {
                        url: photo.url,
                        alt: photo.alt,
                        caption: photo.caption,
                        author: photo.author,
                        thumb: photo.thumbnailurl,
                        trigger: null,
                    };
                    filled.push(photo.index);
                }
            });
            return filled;
        }).catch(error => {
            // Allow a later attempt.
            requests.delete(offset);
            throw error;
        }));
    }
    return requests.get(offset);
};

/**
 * Marks a link as enhanced while preserving its normal href fallback.
 *
 * @param {HTMLElement} trigger Image link.
 */
const enhanceTrigger = trigger => {
    trigger.removeAttribute('target');
    trigger.setAttribute('aria-haspopup', 'dialog');
    trigger.querySelector(Selectors.newWindowNotice)?.remove();
    trigger.querySelector(Selectors.remainingPhotosNotice)?.removeAttribute('hidden');
};

/**
 * Builds the persistent lightbox DOM.
 *
 * @param {Array} images Gallery images.
 * @param {number} currentIndex Current image index.
 * @param {Object} labels Translated labels.
 * @returns {string}
 */
const buildLightboxBody = (images, currentIndex, labels) => {
    const image = images[currentIndex];
    const total = images.length;
    const container = document.createElement('div');
    container.className = 'mod-photogallery-lightbox';
    container.dataset.region = 'photogallery-lightbox';

    const figure = document.createElement('figure');
    figure.className = 'mod-photogallery-lightbox-figure';

    const stage = document.createElement('div');
    stage.className = 'mod-photogallery-lightbox-stage';

    if (total > 1) {
        const previousButton = document.createElement('button');
        previousButton.type = 'button';
        previousButton.className = 'mod-photogallery-lightbox-control mod-photogallery-lightbox-previous';
        previousButton.dataset.action = 'previous-image';
        previousButton.setAttribute('aria-label', labels.previous);
        previousButton.title = labels.previous;
        previousButton.textContent = '\u2039';
        stage.append(previousButton);
    }

    const photo = document.createElement('img');
    photo.className = 'mod-photogallery-lightbox-image';
    photo.dataset.region = 'lightbox-image';
    photo.src = image.url;
    photo.alt = image.alt;
    photo.decoding = 'async';
    stage.append(photo);

    if (total > 1) {
        const nextButton = document.createElement('button');
        nextButton.type = 'button';
        nextButton.className = 'mod-photogallery-lightbox-control mod-photogallery-lightbox-next';
        nextButton.dataset.action = 'next-image';
        nextButton.setAttribute('aria-label', labels.next);
        nextButton.title = labels.next;
        nextButton.textContent = '\u203a';
        stage.append(nextButton);
    }

    figure.append(stage);

    const details = document.createElement('figcaption');
    details.className = 'mod-photogallery-lightbox-details';

    const author = document.createElement('strong');
    author.className = 'mod-photogallery-lightbox-author';
    author.dataset.region = 'lightbox-author';
    author.textContent = image.author;
    author.hidden = !image.author;
    details.append(author);

    const caption = document.createElement('span');
    caption.className = 'mod-photogallery-lightbox-caption';
    caption.dataset.region = 'lightbox-caption';
    caption.textContent = image.caption;
    caption.hidden = !image.caption;
    details.append(caption);

    figure.append(details);
    container.append(figure);

    const counter = document.createElement('div');
    counter.className = 'mod-photogallery-lightbox-counter';
    counter.dataset.region = 'lightbox-counter';
    counter.setAttribute('role', 'status');
    counter.setAttribute('aria-live', 'polite');
    counter.setAttribute('aria-atomic', 'true');
    counter.textContent = labels.position(currentIndex);
    container.append(counter);

    if (total > 1) {
        const strip = document.createElement('div');
        strip.className = 'mod-photogallery-lightbox-strip';
        strip.setAttribute('role', 'group');
        strip.setAttribute('aria-label', labels.strip);
        images.forEach((item, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.action = 'show-image';
            button.dataset.index = String(index);
            button.setAttribute('aria-label', labels.position(index));
            if (index === currentIndex) {
                button.setAttribute('aria-current', 'true');
            }
            if (item?.thumb) {
                const thumb = document.createElement('img');
                thumb.src = item.thumb;
                thumb.alt = '';
                thumb.loading = 'lazy';
                button.append(thumb);
            } else {
                const placeholder = document.createElement('span');
                placeholder.className = 'mod-photogallery-placeholder';
                button.append(placeholder);
            }
            strip.append(button);
        });
        container.append(strip);
    }

    return container.outerHTML;
};

/**
 * Shows a photo's preview in its strip button, or keeps the placeholder.
 *
 * @param {HTMLElement} button Strip button.
 * @param {Object|null} image Photo data.
 */
const fillThumb = (button, image) => {
    if (!button || !image?.thumb || button.querySelector('img')) {
        return;
    }
    const thumb = document.createElement('img');
    thumb.src = image.thumb;
    thumb.alt = '';
    thumb.loading = 'lazy';
    button.replaceChildren(thumb);
};

/**
 * Opens a gallery image inside a Moodle modal.
 *
 * @param {HTMLElement} trigger Link that opened the modal.
 * @param {HTMLElement} gallery Gallery container.
 * @param {Array} images Gallery images, null where not loaded yet.
 * @param {number} initialIndex Initially selected image.
 * @returns {Promise<void>}
 */
const openLightbox = async(trigger, gallery, images, initialIndex) => {
    const labels = await getLabels(images.length);
    const requests = new Map();
    let currentIndex = initialIndex;

    const modal = await Modal.create({
        title: labels.title,
        body: buildLightboxBody(images, currentIndex, labels),
        large: true,
        isVerticallyCentered: true,
        scrollable: false,
        removeOnClose: true,
        returnElement: trigger,
    });

    const modalRoot = modal.getRoot()[0];
    modalRoot.classList.add('mod-photogallery-lightbox-modal');
    const photo = modalRoot.querySelector(Selectors.lightboxImage);
    const caption = modalRoot.querySelector(Selectors.lightboxCaption);
    const author = modalRoot.querySelector(Selectors.lightboxAuthor);
    const thumbs = Array.from(modalRoot.querySelectorAll(Selectors.lightboxThumb));
    const counter = modalRoot.querySelector(Selectors.lightboxCounter);

    /**
     * Loads the page of photos around a position and shows their previews in the strip.
     *
     * @param {number} index Position.
     * @returns {Promise}
     */
    const load = index => loadAround(gallery, images, requests, index).then(filled => {
        filled.forEach(position => fillThumb(thumbs[position], images[position]));
        return filled;
    });

    /**
     * Shows the loaded photo at the current position.
     */
    const showCurrent = () => {
        const image = images[currentIndex];
        if (!image) {
            return;
        }
        photo.src = image.url;
        photo.alt = image.alt;
        photo.hidden = false;
        photo.parentElement.removeAttribute('aria-busy');
        caption.textContent = image.caption;
        caption.hidden = !image.caption;
        author.textContent = image.author;
        author.hidden = !image.author;
    };

    /**
     * Updates stable nodes so keyboard focus and the live region survive navigation.
     *
     * @param {number} index Requested image index.
     */
    const displayImage = index => {
        currentIndex = (index + images.length) % images.length;
        const wanted = currentIndex;

        counter.textContent = labels.position(currentIndex);
        thumbs.forEach((thumb, thumbindex) => {
            if (thumbindex === currentIndex) {
                thumb.setAttribute('aria-current', 'true');
                thumb.scrollIntoView({block: 'nearest', inline: 'center'});
            } else {
                thumb.removeAttribute('aria-current');
            }
        });

        if (images[currentIndex]) {
            showCurrent();
        } else {
            // The previous photo must not stay on screen under the new position.
            photo.hidden = true;
            photo.parentElement.setAttribute('aria-busy', 'true');
            caption.hidden = true;
            author.hidden = true;
            load(currentIndex).then(() => {
                if (currentIndex === wanted) {
                    showCurrent();
                }
                return null;
            }).catch(Notification.exception);
        }

        // Neighbours are fetched ahead, so moving on is instant.
        [currentIndex + 1, currentIndex - 1].forEach(neighbour => {
            const position = (neighbour + images.length) % images.length;
            if (!images[position]) {
                load(position).catch(() => null);
            }
        });
    };

    // Previews scrolled into view in the strip are loaded as they appear.
    if (thumbs.length && 'IntersectionObserver' in window) {
        const observer = new IntersectionObserver(entries => {
            entries.forEach(entry => {
                const position = parseInt(entry.target.dataset.index, 10);
                if (entry.isIntersecting && !images[position]) {
                    load(position).catch(() => null);
                }
            });
        }, {root: thumbs[0].parentElement, rootMargin: '0px 200px'});
        thumbs.forEach(thumb => observer.observe(thumb));
        modal.getRoot().on('hidden.bs.modal', () => observer.disconnect());
    }

    modalRoot.addEventListener('click', event => {
        if (!(event.target instanceof Element)) {
            return;
        }

        if (event.target.closest(Selectors.previousButton)) {
            event.preventDefault();
            displayImage(currentIndex - 1);
        } else if (event.target.closest(Selectors.nextButton)) {
            event.preventDefault();
            displayImage(currentIndex + 1);
        } else if (event.target.closest(Selectors.lightboxThumb)) {
            event.preventDefault();
            displayImage(parseInt(event.target.closest(Selectors.lightboxThumb).dataset.index, 10));
        }
    });

    modalRoot.addEventListener('keydown', event => {
        if (images.length <= 1 || event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey) {
            return;
        }

        if (event.key === 'ArrowLeft') {
            event.preventDefault();
            displayImage(currentIndex - 1);
        } else if (event.key === 'ArrowRight') {
            event.preventDefault();
            displayImage(currentIndex + 1);
        }
    });

    modal.show();
    displayImage(currentIndex);
};

/**
 * Initialises the lightbox click listener.
 */
export const init = () => {
    if (initialised) {
        return;
    }
    initialised = true;

    document.querySelectorAll(Selectors.gallery).forEach(gallery => {
        gallery.querySelectorAll(Selectors.imageTrigger).forEach(trigger => {
            enhanceTrigger(trigger);
        });
        gallery.classList.add('is-lightbox-enhanced');
    });

    document.addEventListener('click', event => {
        if (
            event.defaultPrevented
            || event.button !== 0
            || event.altKey
            || event.ctrlKey
            || event.metaKey
            || event.shiftKey
            || !(event.target instanceof Element)
        ) {
            return;
        }

        const trigger = event.target.closest(Selectors.imageTrigger);
        if (!trigger) {
            return;
        }

        const gallery = trigger.closest(Selectors.gallery);
        if (!gallery) {
            return;
        }

        enhanceTrigger(trigger);
        gallery.classList.add('is-lightbox-enhanced');
        const images = getGalleryImages(gallery);
        const initialIndex = images.findIndex(image => image?.trigger === trigger);
        if (initialIndex === -1) {
            return;
        }

        event.preventDefault();
        openLightbox(trigger, gallery, images, initialIndex).catch(async error => {
            try {
                await Notification.exception(error);
            } finally {
                window.location.assign(trigger.href);
            }
        });
    });
};
