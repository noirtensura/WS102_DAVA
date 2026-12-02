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
                const url = new URL(gpsButton.dataset.finderUrl || location.pathname, location.href);
                url.searchParams.set('lat', pos.coords.latitude.toFixed(6));
                url.searchParams.set('lng', pos.coords.longitude.toFixed(6));
                url.searchParams.set('radius', '5000');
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

    const mobileSheetQuery = window.matchMedia('(max-width: 639px)');
    const moreFilterCountBadge = filterMenu?.querySelector('[data-more-filter-count]');

    function syncMoreFilterCount() {
        if (!filterMenu || !moreFilterCountBadge) return;
        const checkedCount = filterMenu.querySelectorAll('input[type="checkbox"]:checked').length;
        moreFilterCountBadge.textContent = String(checkedCount);
        moreFilterCountBadge.hidden = checkedCount === 0;
    }

    function syncFilterSheet() {
        const open = Boolean(filterMenu?.open);
        const showMobileSheet = open && mobileSheetQuery.matches;
        if (filterScrim) filterScrim.hidden = !showMobileSheet;
        document.body.classList.toggle('has-sheet-open', showMobileSheet);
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
    filterMenu?.addEventListener('change', syncMoreFilterCount);
    mobileSheetQuery.addEventListener?.('change', syncFilterSheet);
    syncMoreFilterCount();
    syncFilterSheet();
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
        syncMoreFilterCount();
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
            document.dispatchEvent(new CustomEvent('dayon:sync-notices'));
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
            if (filterMenu) filterMenu.open = false;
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

// 3. Interactive Google Maps Nearby Accommodations & Live Route Directions Controller
const ROUTE_STATES = new WeakMap();
const ROUTE_SVG_NS = 'http://www.w3.org/2000/svg';
let cachedUserGps = null;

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

function haversineMetersJS(lat1, lng1, lat2, lng2) {
    const rad = Math.PI / 180;
    const dLat = (lat2 - lat1) * rad;
    const dLng = (lng2 - lng1) * rad;
    const a = Math.sin(dLat / 2) ** 2 + Math.cos(lat1 * rad) * Math.cos(lat2 * rad) * Math.sin(dLng / 2) ** 2;
    return Math.round(6371000 * 2 * Math.asin(Math.min(1, Math.sqrt(a))));
}

function formatDistanceLabel(meters) {
    if (meters < 1000) return `${meters} m`;
    const km = (meters / 1000).toFixed(1).replace(/\.0$/, '');
    return `${km} km`;
}

function formatDurationLabel(minutes) {
    if (minutes < 60) return `~${minutes} min`;
    const hrs = Math.floor(minutes / 60);
    const rem = minutes % 60;
    return rem ? `~${hrs} hr ${rem} min` : `~${hrs} hr`;
}

function formatArrivalClock(minutes) {
    const arrival = new Date(Date.now() + minutes * 60000);
    return arrival.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
}

function buildFallbackRoute(origLat, origLng, destLat, destLng) {
    const straight = haversineMetersJS(origLat, origLng, destLat, destLng);
    const dist = straight > 50 ? Math.round(straight * 1.2) : straight;
    return {
        ok: true,
        source: 'direct',
        distance_m: dist,
        distance_label: formatDistanceLabel(dist),
        available_modes: dist >= 2500 ? ['walk', 'tric', 'jeep'] : ['walk', 'tric'],
        coordinates: [
            [origLat, origLng],
            [destLat, destLng],
        ],
        modes: {
            walk: { label: 'Walk', minutes: Math.max(1, Math.round(dist / 78)), note: 'On foot (~4.7 km/h)' },
            tric: { label: 'Tricycle', minutes: Math.max(2, Math.round(dist / 350) + 1), note: 'Local tric (~21 km/h)' },
            jeep: { label: 'Jeepney', minutes: Math.max(4, Math.round(dist / 450) + 3), note: 'Highway jeep + stops' },
        },
    };
}

function latLngToWorld(lat, lng, zoom) {
    const scale = 256 * (2 ** zoom);
    const x = ((lng + 180) / 360) * scale;
    const sinLat = Math.max(-0.9999, Math.min(0.9999, Math.sin((lat * Math.PI) / 180)));
    const y = (0.5 - Math.log((1 + sinLat) / (1 - sinLat)) / (4 * Math.PI)) * scale;
    return { x, y };
}

function createSvgNode(tag, attrs = {}) {
    const el = document.createElementNS(ROUTE_SVG_NS, tag);
    for (const [key, val] of Object.entries(attrs)) {
        el.setAttribute(key, String(val));
    }
    return el;
}

function getRouteState(mapRoot) {
    let state = ROUTE_STATES.get(mapRoot);
    if (!state) {
        state = {
            active: false,
            origin: null,
            dest: null,
            data: null,
            mode: 'walk',
            zoom: 15,
            centerLat: 10.7453,
            centerLng: 121.941,
            animateNext: false,
            abortController: null,
        };
        ROUTE_STATES.set(mapRoot, state);
    }
    return state;
}

function fitRouteViewport(mapRoot, state) {
    const view = mapRoot.querySelector('[data-route-view]');
    if (!view || !state.data?.coordinates?.length) return;
    const width = Math.max(280, view.clientWidth || 640);
    const height = Math.max(240, view.clientHeight || 360);
    const coords = state.data.coordinates;

    let minLat = Infinity;
    let maxLat = -Infinity;
    let minLng = Infinity;
    let maxLng = -Infinity;
    for (const [lat, lng] of coords) {
        if (lat < minLat) minLat = lat;
        if (lat > maxLat) maxLat = lat;
        if (lng < minLng) minLng = lng;
        if (lng > maxLng) maxLng = lng;
    }

    const padX = Math.min(120, Math.round(width * 0.22));
    const padY = Math.min(100, Math.round(height * 0.24));
    let bestZoom = 11;
    for (let z = 17; z >= 10; z -= 1) {
        const nw = latLngToWorld(maxLat, minLng, z);
        const se = latLngToWorld(minLat, maxLng, z);
        if ((se.x - nw.x) <= (width - padX) && (se.y - nw.y) <= (height - padY)) {
            bestZoom = z;
            break;
        }
    }
    state.zoom = bestZoom;
    state.centerLat = (minLat + maxLat) / 2;
    state.centerLng = (minLng + maxLng) / 2;
}

function updateRouteEtaUI(mapRoot, state) {
    const etaBar = mapRoot.querySelector('[data-route-eta]');
    if (!etaBar || !state.data || !state.origin || !state.dest) return;
    etaBar.hidden = false;

    const endpointsEl = etaBar.querySelector('[data-route-endpoints]');
    if (endpointsEl) {
        endpointsEl.textContent = `${state.origin.label} → ${state.dest.name}`;
    }
    const distEl = etaBar.querySelector('[data-route-distance]');
    if (distEl) {
        const kindLabel = state.data.source === 'road' ? 'road route' : 'direct est.';
        distEl.textContent = `${state.data.distance_label} · ${kindLabel}`;
    }

    const availableModes = Array.isArray(state.data.available_modes) && state.data.available_modes.length
        ? state.data.available_modes
        : (state.data.distance_m >= 2500 ? ['walk', 'tric', 'jeep'] : ['walk', 'tric']);
    if (!availableModes.includes(state.mode)) {
        state.mode = state.data.distance_m <= 900 ? 'walk' : 'tric';
    }

    ['walk', 'tric', 'jeep'].forEach((modeKey) => {
        const info = state.data.modes?.[modeKey];
        const tabBtn = etaBar.querySelector(`[data-route-mode="${modeKey}"]`);
        const isShown = availableModes.includes(modeKey) && Boolean(info);
        if (tabBtn) tabBtn.hidden = !isShown;
        if (!isShown) return;
        const durEl = etaBar.querySelector(`[data-mode-duration="${modeKey}"]`);
        const arrEl = etaBar.querySelector(`[data-mode-eta="${modeKey}"]`);
        if (durEl) durEl.textContent = formatDurationLabel(info.minutes);
        if (arrEl) arrEl.textContent = `Est. arrival ${formatArrivalClock(info.minutes)}`;
        if (tabBtn) {
            const selected = state.mode === modeKey;
            tabBtn.classList.toggle('is-active', selected);
            tabBtn.setAttribute('aria-selected', String(selected));
        }
    });

    const pill = mapRoot.querySelector('[data-route-pill]');
    const activeInfo = state.data.modes?.[state.mode];
    if (pill && activeInfo) {
        const shortMode = state.mode === 'walk' ? 'walk' : (state.mode === 'tric' ? 'by tricycle' : 'by jeep');
        pill.textContent = `${state.data.distance_label} · ${formatDurationLabel(activeInfo.minutes)} ${shortMode} · ETA ${formatArrivalClock(activeInfo.minutes)}`;
        pill.hidden = false;
    }
}

function renderRouteCanvas(mapRoot, state) {
    const view = mapRoot.querySelector('[data-route-view]');
    const tileLayer = mapRoot.querySelector('[data-route-tiles]');
    const svg = mapRoot.querySelector('[data-route-svg]');
    if (!view || !tileLayer || !svg || !state.active || !state.data?.coordinates?.length) return;

    const width = Math.max(280, view.clientWidth || 640);
    const height = Math.max(240, view.clientHeight || 360);
    const z = state.zoom;
    const center = latLngToWorld(state.centerLat, state.centerLng, z);
    const originX = center.x - width / 2;
    const originY = center.y - height / 2;
    const maxTile = (2 ** z) - 1;
    const lyrs = mapRoot.dataset.mapLayerActive === 'k' ? 'y' : 'm';

    const minTx = Math.max(0, Math.floor(originX / 256));
    const maxTx = Math.min(maxTile, Math.floor((originX + width) / 256));
    const minTy = Math.max(0, Math.floor(originY / 256));
    const maxTy = Math.min(maxTile, Math.floor((originY + height) / 256));

    const tileFrag = document.createDocumentFragment();
    for (let tx = minTx; tx <= maxTx; tx += 1) {
        for (let ty = minTy; ty <= maxTy; ty += 1) {
            const img = document.createElement('img');
            const shard = (tx + ty) & 3;
            img.src = `https://mt${shard}.google.com/vt/lyrs=${lyrs}&hl=en&x=${tx}&y=${ty}&z=${z}`;
            img.alt = '';
            img.draggable = false;
            img.referrerPolicy = 'no-referrer';
            img.className = 'route-tile-img';
            img.style.left = `${Math.round(tx * 256 - originX)}px`;
            img.style.top = `${Math.round(ty * 256 - originY)}px`;
            tileFrag.append(img);
        }
    }
    tileLayer.replaceChildren(tileFrag);

    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
    const projected = state.data.coordinates.map(([lat, lng]) => {
        const pt = latLngToWorld(lat, lng, z);
        return { x: pt.x - originX, y: pt.y - originY };
    });
    const pointsAttr = projected.map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' ');

    const svgFrag = document.createDocumentFragment();

    // High-contrast casing behind the drawn route line
    svgFrag.append(createSvgNode('polyline', {
        points: pointsAttr,
        class: 'route-line-casing',
        fill: 'none',
    }));

    // Vivid mode-colored route line (Walk = dashed teal, Tric = solid blue, Jeep = solid amber)
    const routeLine = createSvgNode('polyline', {
        points: pointsAttr,
        class: `route-line is-mode-${state.mode}${state.animateNext ? ' is-animating' : ''}`,
        fill: 'none',
    });
    svgFrag.append(routeLine);

    const startPt = projected[0];
    const endPt = projected[projected.length - 1];

    // Origin marker ("My location")
    const startGroup = createSvgNode('g', { class: 'route-pin-origin' });
    startGroup.append(createSvgNode('circle', { cx: startPt.x.toFixed(1), cy: startPt.y.toFixed(1), r: 14, class: 'route-origin-halo' }));
    startGroup.append(createSvgNode('circle', { cx: startPt.x.toFixed(1), cy: startPt.y.toFixed(1), r: 7, class: 'route-origin-dot' }));

    const originText = state.origin?.label || 'My location';
    const originBoxW = Math.min(180, Math.max(76, originText.length * 7 + 18));
    const originLabelY = startPt.y < 42 ? startPt.y + 18 : startPt.y - 36;
    const originLabelX = Math.max(8, Math.min(width - originBoxW - 8, startPt.x - originBoxW / 2));
    startGroup.append(createSvgNode('rect', {
        x: originLabelX.toFixed(1),
        y: originLabelY.toFixed(1),
        width: originBoxW,
        height: 22,
        rx: 11,
        class: 'route-label-bg is-origin',
    }));
    const originLabelEl = createSvgNode('text', {
        x: (originLabelX + originBoxW / 2).toFixed(1),
        y: (originLabelY + 15).toFixed(1),
        'text-anchor': 'middle',
        class: 'route-label-text',
    });
    originLabelEl.textContent = originText.length > 24 ? `${originText.slice(0, 23)}…` : originText;
    startGroup.append(originLabelEl);
    svgFrag.append(startGroup);

    // Destination marker (clicked boarding house / apartment)
    const endGroup = createSvgNode('g', { class: 'route-pin-dest' });
    endGroup.append(createSvgNode('circle', { cx: endPt.x.toFixed(1), cy: endPt.y.toFixed(1), r: 10, class: 'route-dest-dot' }));
    endGroup.append(createSvgNode('circle', { cx: endPt.x.toFixed(1), cy: endPt.y.toFixed(1), r: 3.5, class: 'route-dest-core' }));

    const destText = state.dest?.name || 'Destination';
    const trimmedDest = destText.length > 24 ? `${destText.slice(0, 23)}…` : destText;
    const destBoxW = Math.min(200, Math.max(84, trimmedDest.length * 7 + 18));
    const preferBelow = endPt.y < 42 || (Math.abs(endPt.y - startPt.y) < 34 && endPt.y >= startPt.y);
    const destLabelY = preferBelow ? endPt.y + 16 : endPt.y - 36;
    const destLabelX = Math.max(8, Math.min(width - destBoxW - 8, endPt.x - destBoxW / 2));
    endGroup.append(createSvgNode('rect', {
        x: destLabelX.toFixed(1),
        y: destLabelY.toFixed(1),
        width: destBoxW,
        height: 22,
        rx: 11,
        class: 'route-label-bg is-dest',
    }));
    const destLabelEl = createSvgNode('text', {
        x: (destLabelX + destBoxW / 2).toFixed(1),
        y: (destLabelY + 15).toFixed(1),
        'text-anchor': 'middle',
        class: 'route-label-text',
    });
    destLabelEl.textContent = trimmedDest;
    endGroup.append(destLabelEl);
    svgFrag.append(endGroup);

    svg.replaceChildren(svgFrag);

    if (state.animateNext && typeof routeLine.getTotalLength === 'function') {
        const len = Math.max(1, Math.ceil(routeLine.getTotalLength()));
        if (state.mode !== 'walk') {
            routeLine.style.strokeDasharray = `${len}`;
            routeLine.style.strokeDashoffset = `${len}`;
            routeLine.getBoundingClientRect();
            routeLine.style.transition = 'stroke-dashoffset 560ms cubic-bezier(0.22, 1, 0.36, 1)';
            routeLine.style.strokeDashoffset = '0';
        }
        state.animateNext = false;
    }
}

function closeRouteMode(mapRoot) {
    const state = getRouteState(mapRoot);
    state.abortController?.abort();
    state.active = false;
    const frame = mapRoot.querySelector('[data-google-map-frame]');
    const view = mapRoot.querySelector('[data-route-view]');
    const etaBar = mapRoot.querySelector('[data-route-eta]');
    const dirBtn = mapRoot.querySelector('[data-get-directions]');
    if (frame) frame.hidden = false;
    if (view) view.hidden = true;
    if (etaBar) etaBar.hidden = true;
    if (dirBtn) dirBtn.classList.remove('is-active');
}

function setRouteNote(mapRoot, message) {
    const noteEl = mapRoot.querySelector('[data-route-note]');
    if (!noteEl) return;
    if (!message) {
        noteEl.hidden = true;
        noteEl.textContent = '';
    } else {
        noteEl.hidden = false;
        noteEl.textContent = message;
    }
}

function resolveUserOrigin(mapRoot, { forceGps = false } = {}) {
    if (!forceGps && cachedUserGps) {
        return Promise.resolve({ origin: cachedUserGps, note: '' });
    }
    const datasetLat = Number(mapRoot.dataset.originLat);
    const datasetLng = Number(mapRoot.dataset.originLng);
    const hasDatasetOrigin = Number.isFinite(datasetLat) && Number.isFinite(datasetLng)
        && mapRoot.dataset.originLat !== undefined && mapRoot.dataset.originLat !== '';

    if (!forceGps && mapRoot.dataset.originMode === 'gps' && hasDatasetOrigin) {
        cachedUserGps = { lat: datasetLat, lng: datasetLng, label: 'My location', isGps: true };
        return Promise.resolve({ origin: cachedUserGps, note: '' });
    }

    const fallbackOrigin = hasDatasetOrigin
        ? {
            lat: datasetLat,
            lng: datasetLng,
            label: mapRoot.dataset.originLabel || 'Selected area',
            isGps: false,
        }
        : null;

    if (!navigator.geolocation) {
        if (fallbackOrigin) {
            return Promise.resolve({
                origin: fallbackOrigin,
                note: `Geolocation is unavailable in this browser — showing route from ${fallbackOrigin.label}.`,
            });
        }
        return Promise.reject(new Error('Geolocation is not supported by this browser.'));
    }

    return new Promise((resolve, reject) => {
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                cachedUserGps = {
                    lat: Number(pos.coords.latitude.toFixed(6)),
                    lng: Number(pos.coords.longitude.toFixed(6)),
                    label: 'My location',
                    isGps: true,
                };
                resolve({ origin: cachedUserGps, note: '' });
            },
            () => {
                if (fallbackOrigin) {
                    resolve({
                        origin: fallbackOrigin,
                        note: `Using ${fallbackOrigin.label} as start point. Allow browser location permission and click "Use my GPS" for live GPS routing.`,
                    });
                } else {
                    reject(new Error('Location permission was declined. Enable location access or choose a campus/town first.'));
                }
            },
            { enableHighAccuracy: true, timeout: 8000 }
        );
    });
}

async function openDirectionsOnMap(mapRoot, destLat, destLng, destName, { forceGps = false } = {}) {
    const state = getRouteState(mapRoot);
    const frame = mapRoot.querySelector('[data-google-map-frame]');
    const view = mapRoot.querySelector('[data-route-view]');
    const etaBar = mapRoot.querySelector('[data-route-eta]');
    const dirBtn = mapRoot.querySelector('[data-get-directions]');
    if (!view || !etaBar || !Number.isFinite(destLat) || !Number.isFinite(destLng)) return;

    state.abortController?.abort();
    const controller = new AbortController();
    state.abortController = controller;

    state.dest = { lat: destLat, lng: destLng, name: destName || 'Selected location' };
    etaBar.hidden = false;
    const endpointsEl = etaBar.querySelector('[data-route-endpoints]');
    if (endpointsEl) endpointsEl.textContent = `Calculating route to ${state.dest.name}...`;
    const distEl = etaBar.querySelector('[data-route-distance]');
    if (distEl) distEl.textContent = 'Locating…';
    setRouteNote(mapRoot, '');

    let originResult;
    try {
        originResult = await resolveUserOrigin(mapRoot, { forceGps });
    } catch (err) {
        if (controller.signal.aborted) return;
        setRouteNote(mapRoot, err.message);
        if (distEl) distEl.textContent = 'Location needed';
        return;
    }
    if (controller.signal.aborted) return;

    state.origin = originResult.origin;
    setRouteNote(mapRoot, originResult.note);

    const apiBase = mapRoot.dataset.routeApi || 'api/route.php';
    const routeUrl = new URL(apiBase, location.href);
    routeUrl.searchParams.set('orig_lat', String(state.origin.lat));
    routeUrl.searchParams.set('orig_lng', String(state.origin.lng));
    routeUrl.searchParams.set('dest_lat', String(destLat));
    routeUrl.searchParams.set('dest_lng', String(destLng));

    let routeData;
    try {
        const res = await fetch(routeUrl, { signal: controller.signal, headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error('Route request failed');
        routeData = await res.json();
        if (!routeData?.ok || !Array.isArray(routeData.coordinates) || routeData.coordinates.length < 2) {
            throw new Error('Invalid route payload');
        }
    } catch (err) {
        if (err.name === 'AbortError' || controller.signal.aborted) return;
        routeData = buildFallbackRoute(state.origin.lat, state.origin.lng, destLat, destLng);
    }

    state.data = routeData;
    state.mode = routeData.distance_m <= 900 ? 'walk' : 'tric';
    state.active = true;
    state.animateNext = true;

    if (frame) frame.hidden = true;
    view.hidden = false;
    if (dirBtn) dirBtn.classList.add('is-active');

    fitRouteViewport(mapRoot, state);
    updateRouteEtaUI(mapRoot, state);
    renderRouteCanvas(mapRoot, state);
}

// Drag-to-pan support on the interactive route map canvas
let activeRouteDrag = null;
document.addEventListener('pointerdown', (event) => {
    const view = event.target.closest('[data-route-view]');
    if (!view || event.target.closest('button')) return;
    const mapRoot = view.closest('[data-nearby-map]');
    if (!mapRoot) return;
    const state = getRouteState(mapRoot);
    if (!state.active) return;
    const center = latLngToWorld(state.centerLat, state.centerLng, state.zoom);
    activeRouteDrag = {
        mapRoot,
        view,
        pointerId: event.pointerId,
        startX: event.clientX,
        startY: event.clientY,
        centerX: center.x,
        centerY: center.y,
    };
    view.classList.add('is-dragging');
    view.setPointerCapture?.(event.pointerId);
});

document.addEventListener('pointermove', (event) => {
    if (!activeRouteDrag || event.pointerId !== activeRouteDrag.pointerId) return;
    const state = getRouteState(activeRouteDrag.mapRoot);
    if (!state.active) return;
    const dx = event.clientX - activeRouteDrag.startX;
    const dy = event.clientY - activeRouteDrag.startY;
    const scale = 256 * (2 ** state.zoom);
    const nextX = activeRouteDrag.centerX - dx;
    const nextY = activeRouteDrag.centerY - dy;
    state.centerLng = (nextX / scale) * 360 - 180;
    const n = Math.PI - (2 * Math.PI * nextY) / scale;
    state.centerLat = (180 / Math.PI) * Math.atan(0.5 * (Math.exp(n) - Math.exp(-n)));
    renderRouteCanvas(activeRouteDrag.mapRoot, state);
});

const endRouteDrag = () => {
    if (!activeRouteDrag) return;
    activeRouteDrag.view.classList.remove('is-dragging');
    activeRouteDrag = null;
};
document.addEventListener('pointerup', endRouteDrag);
document.addEventListener('pointercancel', endRouteDrag);

window.addEventListener('resize', () => {
    document.querySelectorAll('[data-nearby-map]').forEach((mapRoot) => {
        const state = ROUTE_STATES.get(mapRoot);
        if (state?.active) renderRouteCanvas(mapRoot, state);
    });
});

document.addEventListener('click', (event) => {
    // Open / draw live directions route from user's location to clicked accommodation
    const dirBtn = event.target.closest('[data-get-directions]');
    if (dirBtn) {
        const mapRoot = dirBtn.closest('[data-nearby-map]');
        if (!mapRoot) return;
        const destLat = Number(dirBtn.dataset.destLat);
        const destLng = Number(dirBtn.dataset.destLng);
        const destName = dirBtn.dataset.destName || mapRoot.querySelector('[data-preview-name]')?.textContent?.trim() || 'Destination';
        openDirectionsOnMap(mapRoot, destLat, destLng, destName);
        return;
    }

    // Refresh GPS start location for active route
    const gpsRefreshBtn = event.target.closest('[data-route-refresh-gps]');
    if (gpsRefreshBtn) {
        const mapRoot = gpsRefreshBtn.closest('[data-nearby-map]');
        if (!mapRoot) return;
        const state = getRouteState(mapRoot);
        if (state.dest) {
            openDirectionsOnMap(mapRoot, state.dest.lat, state.dest.lng, state.dest.name, { forceGps: true });
        }
        return;
    }

    // Switch transport mode (Walk / Tricycle / Jeepney)
    const modeBtn = event.target.closest('[data-route-mode]');
    if (modeBtn) {
        const mapRoot = modeBtn.closest('[data-nearby-map]');
        if (!mapRoot) return;
        const state = getRouteState(mapRoot);
        if (!state.active) return;
        const mode = modeBtn.dataset.routeMode;
        if (['walk', 'tric', 'jeep'].includes(mode)) {
            state.mode = mode;
            updateRouteEtaUI(mapRoot, state);
            renderRouteCanvas(mapRoot, state);
        }
        return;
    }

    // Route map zoom / fit / close controls
    const zoomBtn = event.target.closest('[data-route-zoom]');
    if (zoomBtn) {
        const mapRoot = zoomBtn.closest('[data-nearby-map]');
        if (!mapRoot) return;
        const state = getRouteState(mapRoot);
        if (!state.active) return;
        state.zoom = Math.max(10, Math.min(18, state.zoom + (zoomBtn.dataset.routeZoom === 'in' ? 1 : -1)));
        renderRouteCanvas(mapRoot, state);
        return;
    }
    const fitBtn = event.target.closest('[data-route-fit]');
    if (fitBtn) {
        const mapRoot = fitBtn.closest('[data-nearby-map]');
        if (!mapRoot) return;
        const state = getRouteState(mapRoot);
        if (!state.active) return;
        fitRouteViewport(mapRoot, state);
        renderRouteCanvas(mapRoot, state);
        return;
    }
    const closeBtn = event.target.closest('[data-route-close]');
    if (closeBtn) {
        const mapRoot = closeBtn.closest('[data-nearby-map]');
        if (mapRoot) closeRouteMode(mapRoot);
        return;
    }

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
        const state = getRouteState(mapRoot);
        if (state.active) {
            renderRouteCanvas(mapRoot, state);
        }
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
        closeRouteMode(mapRoot);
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

    // Focus a specific boarding house / apartment on Google Maps + update preview card (and redraw route if active!)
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
    if (preview) {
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

        const dirAction = preview.querySelector('[data-get-directions]');
        if (dirAction) {
            dirAction.dataset.destLat = pin.dataset.pinLat || '';
            dirAction.dataset.destLng = pin.dataset.pinLng || '';
            dirAction.dataset.destName = pin.dataset.pinName || '';
        }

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
    }

    const state = getRouteState(mapRoot);
    if (state.active) {
        openDirectionsOnMap(mapRoot, Number(pin.dataset.pinLat), Number(pin.dataset.pinLng), pin.dataset.pinName || 'Destination');
    }
});
