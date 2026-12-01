'use strict';

// 1. Step-1 Location Picker (Municipality -> Barangay cascading, GPS, Change Location drawer)
const stepForm = document.querySelector('[data-location-step-form]');
if (stepForm) {
    const mun = stepForm.querySelector('[data-step-municipality]');
    const brgy = stepForm.querySelector('[data-step-barangay]');
    if (mun && brgy) {
        const allOptions = Array.from(brgy.options, (opt) => opt.cloneNode(true));
        const syncStepBarangays = (keepValue = true) => {
            const selectedMun = mun.value;
            const current = keepValue ? brgy.value : '';
            brgy.replaceChildren(
                ...allOptions
                    .filter((opt) => !opt.value || !selectedMun || opt.dataset.municipality === selectedMun)
                    .map((opt) => opt.cloneNode(true))
            );
            if (current && Array.from(brgy.options).some((o) => o.value === current)) {
                brgy.value = current;
            } else {
                brgy.value = '';
            }
        };
        syncStepBarangays(true);
        mun.addEventListener('change', () => syncStepBarangays(false));
    }
}

const toggleLocationBtn = document.querySelector('[data-toggle-location-panel]');
const locationCard = document.getElementById('location-selector-card');
if (toggleLocationBtn && locationCard) {
    toggleLocationBtn.addEventListener('click', () => {
        const opening = locationCard.hidden;
        locationCard.hidden = !opening;
        toggleLocationBtn.setAttribute('aria-expanded', String(opening));
        if (opening) locationCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });
}

const gpsButton = document.querySelector('[data-use-gps]');
const gpsStatus = document.querySelector('[data-gps-status]');
if (gpsButton) {
    gpsButton.addEventListener('click', () => {
        if (!navigator.geolocation) {
            if (gpsStatus) {
                gpsStatus.hidden = false;
                gpsStatus.textContent = 'Geolocation is not supported by this browser. Please select a campus or town below.';
            }
            return;
        }
        gpsButton.disabled = true;
        if (gpsStatus) {
            gpsStatus.hidden = false;
            gpsStatus.textContent = 'Detecting your location to find the nearest boarding houses & apartments...';
        }
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                const url = new URL('index.php', location.href);
                url.searchParams.set('lat', pos.coords.latitude.toFixed(6));
                url.searchParams.set('lng', pos.coords.longitude.toFixed(6));
                url.searchParams.set('radius', '5000');
                url.hash = '#listings';
                window.location.assign(url);
            },
            () => {
                gpsButton.disabled = false;
                if (gpsStatus) {
                    gpsStatus.hidden = false;
                    gpsStatus.textContent = 'Location permission was declined or unavailable. Choose a campus or Antique town below instead.';
                }
            },
            { enableHighAccuracy: true, timeout: 10000 }
        );
    });
}

// 2. Step-2 Refine Nearest Results (AJAX live filtering & sorting)
const finderForm = document.querySelector('#finder-form');
const finderResults = document.querySelector('[data-finder-results]');

if (finderForm && finderResults && window.fetch && window.AbortController) {
    const status = document.getElementById('finder-status');
    const filterMenu = finderForm.querySelector('.filter-menu');
    const filterScrim = document.querySelector('[data-filter-scrim]');
    const closeFilterSheetBtn = finderForm.querySelector('[data-close-filter-sheet]');
    let latestRequest;
    let searchTimer;
    let activeViewMode = 'split';

    function syncFilterSheet() {
        const open = Boolean(filterMenu?.open);
        if (filterScrim) filterScrim.hidden = !open;
        document.body.classList.toggle('has-sheet-open', open);
    }

    function applyViewMode(mode) {
        activeViewMode = ['split', 'list', 'map'].includes(mode) ? mode : 'split';
        finderResults.dataset.viewMode = activeViewMode;
        const mapPanel = finderResults.querySelector('[data-nearby-map]');
        if (mapPanel) {
            if (activeViewMode === 'map' || activeViewMode === 'split') mapPanel.open = true;
        }
        finderResults.querySelectorAll('[data-view-toggle]').forEach((btn) => {
            const isCurrent = btn.dataset.viewToggle === activeViewMode;
            btn.classList.toggle('is-active', isCurrent);
            btn.setAttribute('aria-pressed', String(isCurrent));
        });
    }

    filterMenu?.addEventListener('toggle', syncFilterSheet);
    filterScrim?.addEventListener('click', () => {
        if (filterMenu) filterMenu.open = false;
    });
    closeFilterSheetBtn?.addEventListener('click', () => {
        if (filterMenu) {
            filterMenu.open = false;
            filterMenu.querySelector('summary')?.focus();
        }
    });

    function locationForFilters() {
        const url = new URL(finderForm.action);
        for (const [key, value] of new FormData(finderForm)) {
            const trimmed = typeof value === 'string' ? value.trim() : '';
            if (trimmed !== '') url.searchParams.append(key, trimmed);
        }
        return url;
    }

    function restoreFilters(params) {
        for (const control of finderForm.elements) {
            if (control.type === 'hidden') continue;
            if (control instanceof HTMLSelectElement) {
                if (params.has(control.name)) {
                    control.value = params.get(control.name);
                } else if (control.name === 'budget' || control.name === 'room_type' || control.name === 'gender') {
                    control.value = '';
                }
            } else if (control.type === 'checkbox') {
                control.checked = params.getAll(control.name).includes(control.value);
            } else if (control.type === 'radio') {
                control.checked = (params.get(control.name) ?? '') === control.value;
            } else if (control.type === 'search' || control.type === 'text') {
                control.value = params.get(control.name) ?? '';
            }
        }
    }

    async function refreshFinder({ scroll = false, updateHistory = true } = {}) {
        latestRequest?.abort();
        const request = new AbortController();
        latestRequest = request;
        const url = updateHistory ? locationForFilters() : new URL(location.href);
        const fragment = new URL(url);
        fragment.hash = '';
        fragment.searchParams.set('fragment', 'listings');
        finderResults.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(fragment, { signal: request.signal });
            if (!response.ok) throw new Error('Could not load listings');
            const content = await response.text();
            if (request.signal.aborted) return;

            const restoreSortFocus = document.activeElement?.matches('[data-finder-sort]');
            finderResults.innerHTML = content;
            applyViewMode(activeViewMode);
            if (status) status.textContent = finderResults.querySelector('[data-finder-count]')?.textContent.trim() ?? '';
            if (updateHistory && url.href !== location.href) history.pushState(null, '', url);
            if (restoreSortFocus) finderResults.querySelector('[data-finder-sort]')?.focus({ preventScroll: true });
            if (scroll) {
                if (filterMenu) filterMenu.open = false;
                finderResults.querySelector('#results-title')?.focus({ preventScroll: true });
                finderResults.scrollIntoView({ block: 'start' });
            }
        } catch (error) {
            if (error.name !== 'AbortError') window.location.assign(url);
        } finally {
            if (latestRequest === request) finderResults.removeAttribute('aria-busy');
        }
    }

    finderForm.addEventListener('submit', (event) => {
        event.preventDefault();
        refreshFinder({ scroll: true });
    });

    ['budget', 'room_type', 'gender'].forEach((name) => {
        finderForm.elements.namedItem(name)?.addEventListener('change', () => refreshFinder());
    });
    finderForm.elements.namedItem('q')?.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => refreshFinder(), 300);
    });

    document.addEventListener('change', (event) => {
        if (event.target.matches('[data-finder-sort], [data-quick-filter]')) refreshFinder();
    });
    document.addEventListener('click', (event) => {
        const viewBtn = event.target.closest('[data-view-toggle]');
        if (viewBtn) {
            applyViewMode(viewBtn.dataset.viewToggle);
            if (viewBtn.dataset.viewToggle === 'map') {
                finderResults.querySelector('[data-nearby-map]')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            return;
        }
        if (event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const clearRefine = event.target.closest('[data-clear-refine]');
        if (clearRefine) {
            event.preventDefault();
            restoreFilters(new URL(clearRefine.href).searchParams);
            refreshFinder({ scroll: true });
        } else if (filterMenu?.open && !filterMenu.contains(event.target)) {
            filterMenu.open = false;
        }
    });
    filterMenu?.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !filterMenu.open) return;
        filterMenu.open = false;
        filterMenu.querySelector('summary').focus();
    });
    window.addEventListener('popstate', () => {
        restoreFilters(new URL(location.href).searchParams);
        refreshFinder({ updateHistory: false });
    });
}

// 3. Interactive Google Maps Nearby Accommodations Controller (works across AJAX fragment reloads)
function buildGoogleMapsEmbedUrl(lat, lng, zoom = 16, layer = 'm') {
    const safeLayer = layer === 'k' ? 'k' : 'm';
    const params = new URLSearchParams({
        q: `${lat},${lng}`,
        hl: 'en',
        z: String(zoom),
        t: safeLayer,
        output: 'embed',
    });
    return `https://maps.google.com/maps?${params.toString()}`;
}

function updateGoogleMapFrame(mapRoot, lat, lng, label, zoom = 16) {
    const frame = mapRoot.querySelector('[data-google-map-frame]');
    if (!frame || !lat || !lng) return;
    const layer = mapRoot.dataset.mapLayerActive === 'k' ? 'k' : 'm';
    frame.dataset.currentLat = lat;
    frame.dataset.currentLng = lng;
    frame.dataset.currentZoom = String(zoom);
    frame.src = buildGoogleMapsEmbedUrl(lat, lng, zoom, layer);
    frame.title = label ? `Google Maps location of ${label}` : 'Google Maps location';

    const titleEl = mapRoot.querySelector('[data-map-active-title]');
    if (titleEl && label) titleEl.textContent = label;
    const coordsEl = mapRoot.querySelector('[data-map-active-coords]');
    if (coordsEl) coordsEl.textContent = `${Number(lat).toFixed(5)}, ${Number(lng).toFixed(5)}`;
}

document.addEventListener('click', (event) => {
    // Switch Map / Satellite layer
    const layerBtn = event.target.closest('[data-map-layer]');
    if (layerBtn) {
        const mapRoot = layerBtn.closest('[data-nearby-map]');
        if (!mapRoot) return;
        const nextLayer = layerBtn.dataset.mapLayer === 'k' ? 'k' : 'm';
        mapRoot.dataset.mapLayerActive = nextLayer;
        mapRoot.querySelectorAll('[data-map-layer]').forEach((btn) => {
            const active = btn.dataset.mapLayer === nextLayer;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', String(active));
        });
        const frame = mapRoot.querySelector('[data-google-map-frame]');
        if (frame?.dataset.currentLat && frame?.dataset.currentLng) {
            const currentTitle = mapRoot.querySelector('[data-map-active-title]')?.textContent?.trim() || '';
            updateGoogleMapFrame(
                mapRoot,
                frame.dataset.currentLat,
                frame.dataset.currentLng,
                currentTitle,
                Number(frame.dataset.currentZoom || 16)
            );
        }
        return;
    }

    // Center Google Maps back on the searched target campus / GPS location
    const targetBtn = event.target.closest('[data-map-target]');
    if (targetBtn) {
        const mapRoot = targetBtn.closest('[data-nearby-map]');
        if (!mapRoot) return;
        targetBtn.classList.add('is-active');
        targetBtn.setAttribute('aria-pressed', 'true');
        mapRoot.querySelectorAll('[data-map-pin]').forEach((btn) => {
            btn.classList.remove('is-active');
            btn.setAttribute('aria-pressed', 'false');
        });
        updateGoogleMapFrame(
            mapRoot,
            targetBtn.dataset.targetLat,
            targetBtn.dataset.targetLng,
            targetBtn.dataset.targetLabel || 'Selected location',
            15
        );
        return;
    }

    // Focus a specific boarding house / apartment on Google Maps + update preview card
    const pin = event.target.closest('[data-map-pin]');
    if (!pin) return;
    const mapRoot = pin.closest('[data-nearby-map]');
    if (!mapRoot) return;

    const targetControl = mapRoot.querySelector('[data-map-target]');
    if (targetControl) {
        targetControl.classList.remove('is-active');
        targetControl.setAttribute('aria-pressed', 'false');
    }

    mapRoot.querySelectorAll('[data-map-pin]').forEach((btn) => {
        const active = btn === pin;
        btn.classList.toggle('is-active', active);
        btn.setAttribute('aria-pressed', String(active));
    });

    updateGoogleMapFrame(mapRoot, pin.dataset.pinLat, pin.dataset.pinLng, pin.dataset.pinName, 16);

    const preview = mapRoot.querySelector('[data-map-preview]');
    if (!preview) return;
    const setText = (sel, val) => {
        const el = preview.querySelector(sel);
        if (el) el.textContent = val || '';
    };
    setText('[data-preview-name]', pin.dataset.pinName);
    setText('[data-preview-type]', pin.dataset.pinType);
    setText('[data-preview-area]', pin.dataset.pinArea);
    setText('[data-preview-rate]', pin.dataset.pinRate);

    const availEl = preview.querySelector('[data-preview-avail]');
    if (availEl) {
        availEl.textContent = pin.dataset.pinAvail || '';
        availEl.className = 'vacancy-chip' + (pin.dataset.pinAvailClass ? ' ' + pin.dataset.pinAvailClass : '');
    }
    const distWrap = preview.querySelector('[data-preview-distance] span');
    if (distWrap) distWrap.textContent = pin.dataset.pinDistance || '';
    const link = preview.querySelector('[data-preview-link]');
    if (link && pin.dataset.pinUrl) link.href = pin.dataset.pinUrl;
    const gmapsLink = preview.querySelector('[data-preview-gmaps]');
    if (gmapsLink && pin.dataset.pinGmaps) gmapsLink.href = pin.dataset.pinGmaps;
    const dirLink = preview.querySelector('[data-preview-directions]');
    if (dirLink && pin.dataset.pinDirections) dirLink.href = pin.dataset.pinDirections;

    const img = preview.querySelector('[data-preview-img]');
    if (img) {
        if (pin.dataset.pinImage) {
            img.src = pin.dataset.pinImage;
            img.alt = pin.dataset.pinName || '';
            img.hidden = false;
        } else {
            img.hidden = true;
        }
    }
});
