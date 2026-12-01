'use strict';

const gallery = document.getElementById('property-gallery-view');
if (gallery?.showModal) {
    const propertyPhotos = Array.from(document.querySelectorAll('[data-gallery-photo]'));
    const photo = gallery.querySelector('[data-gallery-preview]');
    const caption = gallery.querySelector('[data-gallery-caption]');
    const heading = gallery.querySelector('[data-gallery-heading]');
    const defaultTitle = heading ? heading.textContent : 'Photos';
    const stepButtons = Array.from(gallery.querySelectorAll('[data-gallery-step]'));
    const galleryButton = document.querySelector('[data-open-gallery]');

    let activeItems = propertyPhotos;
    let index = 0;

    function showPhoto(position) {
        if (!activeItems.length) return;
        index = (position + activeItems.length) % activeItems.length;
        const link = activeItems[index];
        const img = link.querySelector('img');
        photo.alt = img ? img.alt : 'Listing photo';
        photo.src = link.href;
        const label = link.dataset.caption?.trim();
        caption.textContent = 'Photo ' + (index + 1) + ' of ' + activeItems.length + (label ? ' · ' + label : '');
        const multi = activeItems.length > 1;
        stepButtons.forEach((btn) => { btn.hidden = !multi; });
    }

    function openGallery(items, position, title) {
        if (!items.length) return;
        activeItems = items;
        if (heading) heading.textContent = title || defaultTitle;
        showPhoto(position);
        gallery.showModal();
    }

    if (galleryButton && propertyPhotos.length) {
        galleryButton.hidden = false;
        galleryButton.addEventListener('click', () => openGallery(propertyPhotos, 0, defaultTitle));
    }
    const extraPhotos = document.querySelector('[data-extra-photos]');
    if (extraPhotos && propertyPhotos.length) extraPhotos.hidden = true;

    propertyPhotos.forEach((link, position) => {
        link.setAttribute('aria-haspopup', 'dialog');
        link.addEventListener('click', (event) => {
            if (event.button || event.metaKey || event.ctrlKey || event.altKey || event.shiftKey) return;
            event.preventDefault();
            openGallery(propertyPhotos, position, defaultTitle);
        });
    });

    // Per-room photo galleries
    const roomGroups = new Map();
    document.querySelectorAll('[data-room-photo]').forEach((link) => {
        const key = link.dataset.roomPhoto;
        if (!key) return;
        if (!roomGroups.has(key)) roomGroups.set(key, []);
        roomGroups.get(key).push(link);
    });

    roomGroups.forEach((links, key) => {
        const groupTitle = links[0]?.dataset.galleryTitle || 'Room photos';
        links.forEach((link, pos) => {
            link.setAttribute('aria-haspopup', 'dialog');
            link.addEventListener('click', (event) => {
                if (event.button || event.metaKey || event.ctrlKey || event.altKey || event.shiftKey) return;
                event.preventDefault();
                openGallery(links, pos, groupTitle);
            });
        });
        document.querySelectorAll(`[data-open-room-gallery="${CSS.escape(key)}"]`).forEach((btn) => {
            btn.setAttribute('aria-haspopup', 'dialog');
            btn.addEventListener('click', () => openGallery(links, 0, groupTitle));
        });
    });

    stepButtons.forEach((button) => {
        button.addEventListener('click', () => showPhoto(index + Number(button.dataset.galleryStep)));
    });
    gallery.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            showPhoto(index + (event.key === 'ArrowLeft' ? -1 : 1));
        }
    });
}
