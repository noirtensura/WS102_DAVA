'use strict';

const locationForm = document.querySelector('[data-location-form]');

if (locationForm) {
    const municipality = locationForm.querySelector('[data-municipality]');
    const barangay = locationForm.querySelector('[data-barangay]');
    const allOptions = Array.from(barangay.options, option => option.cloneNode(true));
    let request = 0;

    const localOptions = (place, selected = '') => {
        barangay.replaceChildren(...allOptions
            .filter(option => !option.value || !place || option.dataset.municipality === place)
            .map(option => option.cloneNode(true)));
        barangay.value = selected;
    };

    localOptions(municipality.value, barangay.value);
    municipality.addEventListener('change', async () => {
        const place = municipality.value;
        const change = ++request;
        localOptions(place);
        if (!place) return;
        try {
            const response = await fetch(`${locationForm.dataset.barangayUrl}?municipality_id=${encodeURIComponent(place)}`);
            if (!response.ok) return;
            const items = await response.json();
            if (change !== request || barangay.value) return;
            const fetched = items.map((item) => {
                const opt = new Option(item.barangay_name, item.barangay_id);
                opt.dataset.municipality = place;
                if (item.latitude !== null && item.latitude !== undefined && item.latitude !== '') opt.dataset.lat = String(item.latitude);
                if (item.longitude !== null && item.longitude !== undefined && item.longitude !== '') opt.dataset.lng = String(item.longitude);
                return opt;
            });
            barangay.replaceChildren(new Option('Choose a barangay', ''), ...fetched);
        } catch {
            // Embedded options remain usable if request fails.
        }
    });
}

// Interactive Google Maps Pinpoint Picker (zero third-party JS, strict CSP compliant)
const ANTIQUE_CAMPUS_PLACES = [
    { label: "St. Anthony's College (San Jose)", lat: 10.7453, lng: 121.9410 },
    { label: 'University of Antique – Main Campus (Sibalom)', lat: 10.7885, lng: 122.0169 },
    { label: 'University of Antique – Hamtic Campus', lat: 10.7029, lng: 121.9818 },
    { label: 'University of Antique – Tario-Lim Campus (Tibiao)', lat: 11.2921, lng: 122.0378 },
    { label: 'Advance Central College (San Jose)', lat: 10.7426, lng: 121.9441 },
    { label: 'Antique National School (San Jose)', lat: 10.7468, lng: 121.9428 },
    { label: 'San Jose Proper / Robinsons Antique', lat: 10.7495, lng: 121.9462 },
];

function pickerLatLngToWorld(lat, lng, zoom) {
    const scale = 256 * (2 ** zoom);
    const x = ((lng + 180) / 360) * scale;
    const sinLat = Math.max(-0.9999, Math.min(0.9999, Math.sin((lat * Math.PI) / 180)));
    const y = (0.5 - Math.log((1 + sinLat) / (1 - sinLat)) / (4 * Math.PI)) * scale;
    return { x, y };
}

function pickerWorldToLatLng(x, y, zoom) {
    const scale = 256 * (2 ** zoom);
    const clampedX = Math.max(0, Math.min(scale, x));
    const clampedY = Math.max(0, Math.min(scale, y));
    const lng = (clampedX / scale) * 360 - 180;
    const n = Math.PI - (2 * Math.PI * clampedY) / scale;
    const lat = (180 / Math.PI) * Math.atan(0.5 * (Math.exp(n) - Math.exp(-n)));
    return {
        lat: Math.max(-85.0511, Math.min(85.0511, lat)),
        lng: Math.max(-180, Math.min(180, lng)),
    };
}

function parseCoordinateOrMapLink(rawText) {
    const text = String(rawText || '').trim();
    if (!text) return null;

    const patterns = [
        /!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/i,
        /[?&](?:q|query|ll|destination)=(-?\d{1,2}\.\d+)(?:%2C|\s*,\s*)(-?\d{1,3}\.\d+)/i,
        /@(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/,
        /^\s*(-?\d{1,2}(?:\.\d+)?)\s*[,;\s]\s*(-?\d{1,3}(?:\.\d+)?)\s*$/,
    ];

    for (const regex of patterns) {
        const match = text.match(regex);
        if (!match) continue;
        const lat = Number.parseFloat(match[1]);
        const lng = Number.parseFloat(match[2]);
        if (Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 85.05 && Math.abs(lng) <= 180) {
            return { lat, lng };
        }
    }
    return null;
}

document.querySelectorAll('[data-map-picker]').forEach((picker) => {
    const form = picker.closest('form');
    const stage = picker.querySelector('[data-picker-stage]');
    const tileLayer = picker.querySelector('[data-picker-tiles]');
    const pinEl = picker.querySelector('[data-picker-pin]');
    const latInput = picker.querySelector('[data-picker-lat]');
    const lngInput = picker.querySelector('[data-picker-lng]');
    const statusBadge = picker.querySelector('[data-pin-status]');
    const zoomLabel = picker.querySelector('[data-picker-zoom-label]');
    const clearBtn = picker.querySelector('[data-picker-clear]');
    const externalLink = picker.querySelector('[data-picker-external]');
    const gpsBtn = picker.querySelector('[data-picker-gps]');
    const jumpAreaBtn = picker.querySelector('[data-picker-jump-area]');
    const pasteInput = picker.querySelector('[data-picker-paste]');
    const parseBtn = picker.querySelector('[data-picker-parse]');
    const feedbackEl = picker.querySelector('[data-picker-feedback]');
    const layerBtns = picker.querySelectorAll('[data-picker-layer]');
    const municipalitySel = form?.querySelector('[data-municipality]');
    const barangaySel = form?.querySelector('[data-barangay]');

    if (!stage || !tileLayer || !pinEl || !latInput || !lngInput) return;

    const MIN_ZOOM = 11;
    const MAX_ZOOM = 19;
    const defaultLat = Number.parseFloat(picker.dataset.defaultLat || '10.7453') || 10.7453;
    const defaultLng = Number.parseFloat(picker.dataset.defaultLng || '121.9410') || 121.9410;

    const state = {
        centerLat: defaultLat,
        centerLng: defaultLng,
        zoom: 15,
        layer: 'm',
        hasPin: false,
        pinLat: defaultLat,
        pinLng: defaultLng,
    };

    const tileCache = new Map();
    const MAX_CACHED_TILES = 160;
    let syncingInputs = false;

    const showFeedback = (message, tone = 'muted') => {
        if (!feedbackEl) return;
        if (!message) {
            feedbackEl.textContent = '';
            feedbackEl.hidden = true;
            feedbackEl.classList.remove('is-error', 'is-ok');
            return;
        }
        feedbackEl.textContent = message;
        feedbackEl.hidden = false;
        feedbackEl.classList.toggle('is-error', tone === 'error');
        feedbackEl.classList.toggle('is-ok', tone === 'ok');
    };

    const selectedAreaCoords = () => {
        const brgyOpt = barangaySel?.selectedOptions?.[0];
        if (brgyOpt && brgyOpt.value) {
            const bLat = Number.parseFloat(brgyOpt.dataset.lat || '');
            const bLng = Number.parseFloat(brgyOpt.dataset.lng || '');
            if (Number.isFinite(bLat) && Number.isFinite(bLng)) {
                return { lat: bLat, lng: bLng, zoom: 16, label: brgyOpt.textContent.trim() };
            }
        }
        const munOpt = municipalitySel?.selectedOptions?.[0];
        if (munOpt && munOpt.value) {
            const mLat = Number.parseFloat(munOpt.dataset.lat || '');
            const mLng = Number.parseFloat(munOpt.dataset.lng || '');
            if (Number.isFinite(mLat) && Number.isFinite(mLng)) {
                return { lat: mLat, lng: mLng, zoom: 14, label: munOpt.textContent.trim() };
            }
        }
        return { lat: defaultLat, lng: defaultLng, zoom: 15, label: 'San Jose de Buenavista, Antique' };
    };

    const updateReadout = () => {
        if (zoomLabel) zoomLabel.textContent = `${state.zoom}x`;
        if (state.hasPin) {
            const latStr = state.pinLat.toFixed(6);
            const lngStr = state.pinLng.toFixed(6);
            if (statusBadge) {
                statusBadge.textContent = `Pinned: ${latStr}, ${lngStr}`;
                statusBadge.classList.add('verified');
            }
            if (clearBtn) clearBtn.hidden = false;
            if (externalLink) {
                externalLink.href = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${latStr},${lngStr}`)}`;
            }
        } else {
            if (statusBadge) {
                statusBadge.textContent = 'Click map to drop pin';
                statusBadge.classList.remove('verified');
            }
            if (clearBtn) clearBtn.hidden = true;
            if (externalLink) {
                externalLink.href = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${state.centerLat.toFixed(6)},${state.centerLng.toFixed(6)}`)}`;
            }
        }
    };

    const getTileImg = (key, url) => {
        let img = tileCache.get(key);
        if (img) {
            tileCache.delete(key);
            tileCache.set(key, img);
            return img;
        }
        img = document.createElement('img');
        img.src = url;
        img.alt = '';
        img.draggable = false;
        img.referrerPolicy = 'no-referrer';
        img.className = 'map-picker-tile';
        tileCache.set(key, img);
        if (tileCache.size > MAX_CACHED_TILES) {
            const oldestKey = tileCache.keys().next().value;
            if (oldestKey !== undefined) {
                const oldestEl = tileCache.get(oldestKey);
                oldestEl?.remove();
                tileCache.delete(oldestKey);
            }
        }
        return img;
    };

    const render = () => {
        const width = Math.max(260, stage.clientWidth || 640);
        const height = Math.max(240, stage.clientHeight || 380);
        const z = state.zoom;
        const center = pickerLatLngToWorld(state.centerLat, state.centerLng, z);
        const originX = center.x - width / 2;
        const originY = center.y - height / 2;
        const maxTile = (2 ** z) - 1;

        const minTx = Math.max(0, Math.floor(originX / 256));
        const maxTx = Math.min(maxTile, Math.floor((originX + width) / 256));
        const minTy = Math.max(0, Math.floor(originY / 256));
        const maxTy = Math.min(maxTile, Math.floor((originY + height) / 256));

        const visibleKeys = new Set();
        for (let tx = minTx; tx <= maxTx; tx += 1) {
            for (let ty = minTy; ty <= maxTy; ty += 1) {
                const key = `${state.layer}/${z}/${tx}/${ty}`;
                visibleKeys.add(key);
                const shard = (tx + ty) & 3;
                const url = `https://mt${shard}.google.com/vt/lyrs=${state.layer}&hl=en&x=${tx}&y=${ty}&z=${z}`;
                const img = getTileImg(key, url);
                img.dataset.tileKey = key;
                img.style.left = `${Math.round(tx * 256 - originX)}px`;
                img.style.top = `${Math.round(ty * 256 - originY)}px`;
                if (img.parentNode !== tileLayer) {
                    tileLayer.append(img);
                }
            }
        }

        Array.from(tileLayer.children).forEach((child) => {
            if (!visibleKeys.has(child.dataset.tileKey)) {
                child.remove();
            }
        });

        if (state.hasPin) {
            const pinWorld = pickerLatLngToWorld(state.pinLat, state.pinLng, z);
            const px = pinWorld.x - originX;
            const py = pinWorld.y - originY;
            pinEl.hidden = false;
            pinEl.style.left = `${px.toFixed(1)}px`;
            pinEl.style.top = `${py.toFixed(1)}px`;
        } else {
            pinEl.hidden = true;
        }

        updateReadout();
    };

    const setPin = (lat, lng, { recenter = false, zoom = null, writeInputs = true } = {}) => {
        const clampedLat = Math.max(-85.0511, Math.min(85.0511, lat));
        const clampedLng = Math.max(-180, Math.min(180, lng));
        state.hasPin = true;
        state.pinLat = clampedLat;
        state.pinLng = clampedLng;
        if (recenter) {
            state.centerLat = clampedLat;
            state.centerLng = clampedLng;
        }
        if (typeof zoom === 'number') {
            state.zoom = Math.max(MIN_ZOOM, Math.min(MAX_ZOOM, zoom));
        }
        if (writeInputs) {
            syncingInputs = true;
            latInput.value = clampedLat.toFixed(6);
            lngInput.value = clampedLng.toFixed(6);
            syncingInputs = false;
            form?.dispatchEvent(new Event('change', { bubbles: true }));
        }
        render();
    };

    const clearPin = () => {
        state.hasPin = false;
        syncingInputs = true;
        latInput.value = '';
        lngInput.value = '';
        syncingInputs = false;
        form?.dispatchEvent(new Event('change', { bubbles: true }));
        showFeedback('Pin cleared. Click anywhere on the map to pinpoint your property again.');
        render();
    };

    const setZoom = (nextZoom, anchorX = null, anchorY = null) => {
        const clamped = Math.max(MIN_ZOOM, Math.min(MAX_ZOOM, nextZoom));
        if (clamped === state.zoom) return;
        const width = Math.max(260, stage.clientWidth || 640);
        const height = Math.max(240, stage.clientHeight || 380);
        const ax = anchorX === null ? width / 2 : anchorX;
        const ay = anchorY === null ? height / 2 : anchorY;

        const oldCenter = pickerLatLngToWorld(state.centerLat, state.centerLng, state.zoom);
        const anchorWorldOld = {
            x: oldCenter.x - width / 2 + ax,
            y: oldCenter.y - height / 2 + ay,
        };
        const anchorGeo = pickerWorldToLatLng(anchorWorldOld.x, anchorWorldOld.y, state.zoom);

        state.zoom = clamped;
        const anchorWorldNew = pickerLatLngToWorld(anchorGeo.lat, anchorGeo.lng, state.zoom);
        const newCenterWorld = {
            x: anchorWorldNew.x + width / 2 - ax,
            y: anchorWorldNew.y + height / 2 - ay,
        };
        const newCenterGeo = pickerWorldToLatLng(newCenterWorld.x, newCenterWorld.y, state.zoom);
        state.centerLat = newCenterGeo.lat;
        state.centerLng = newCenterGeo.lng;
        render();
    };

    // Initialize starting coordinates from saved property or selected area
    const initialLat = Number.parseFloat(latInput.value);
    const initialLng = Number.parseFloat(lngInput.value);
    if (Number.isFinite(initialLat) && Number.isFinite(initialLng) && Math.abs(initialLat) <= 85.05 && Math.abs(initialLng) <= 180) {
        state.hasPin = true;
        state.pinLat = initialLat;
        state.pinLng = initialLng;
        state.centerLat = initialLat;
        state.centerLng = initialLng;
        state.zoom = 17;
    } else {
        const area = selectedAreaCoords();
        state.centerLat = area.lat;
        state.centerLng = area.lng;
        state.zoom = area.zoom;
    }

    // Stage pointer pan + click-to-pin
    let panSession = null;
    stage.addEventListener('pointerdown', (event) => {
        if (event.button !== 0 && event.pointerType === 'mouse') return;
        if (event.target.closest('.map-picker-zoom') || event.target.closest('[data-picker-pin]')) return;
        stage.setPointerCapture(event.pointerId);
        panSession = {
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            startWorld: pickerLatLngToWorld(state.centerLat, state.centerLng, state.zoom),
            moved: false,
        };
    });

    stage.addEventListener('pointermove', (event) => {
        if (!panSession || event.pointerId !== panSession.pointerId) return;
        const dx = event.clientX - panSession.startX;
        const dy = event.clientY - panSession.startY;
        if (!panSession.moved && Math.hypot(dx, dy) >= 5) {
            panSession.moved = true;
            stage.classList.add('is-dragging');
        }
        if (!panSession.moved) return;
        const nextCenter = pickerWorldToLatLng(panSession.startWorld.x - dx, panSession.startWorld.y - dy, state.zoom);
        state.centerLat = nextCenter.lat;
        state.centerLng = nextCenter.lng;
        render();
    });

    const endPan = (event, cancelled = false) => {
        if (!panSession || event.pointerId !== panSession.pointerId) return;
        const wasDrag = panSession.moved;
        panSession = null;
        stage.classList.remove('is-dragging');
        if (stage.hasPointerCapture(event.pointerId)) {
            stage.releasePointerCapture(event.pointerId);
        }
        if (!cancelled && !wasDrag) {
            const rect = stage.getBoundingClientRect();
            const localX = event.clientX - rect.left;
            const localY = event.clientY - rect.top;
            const centerWorld = pickerLatLngToWorld(state.centerLat, state.centerLng, state.zoom);
            const clickedGeo = pickerWorldToLatLng(
                centerWorld.x - rect.width / 2 + localX,
                centerWorld.y - rect.height / 2 + localY,
                state.zoom
            );
            setPin(clickedGeo.lat, clickedGeo.lng);
            showFeedback(`Exact property pin set to ${clickedGeo.lat.toFixed(6)}, ${clickedGeo.lng.toFixed(6)}. Drag the pin to fine-tune.`, 'ok');
        }
    };

    stage.addEventListener('pointerup', (event) => endPan(event, false));
    stage.addEventListener('pointercancel', (event) => endPan(event, true));

    // Direct pin dragging
    let pinDragId = null;
    pinEl.addEventListener('pointerdown', (event) => {
        if (event.button !== 0 && event.pointerType === 'mouse') return;
        event.stopPropagation();
        pinDragId = event.pointerId;
        pinEl.setPointerCapture(event.pointerId);
        pinEl.classList.add('is-dragging');
    });

    pinEl.addEventListener('pointermove', (event) => {
        if (pinDragId !== event.pointerId) return;
        const rect = stage.getBoundingClientRect();
        const localX = Math.max(0, Math.min(rect.width, event.clientX - rect.left));
        const localY = Math.max(0, Math.min(rect.height, event.clientY - rect.top));
        const centerWorld = pickerLatLngToWorld(state.centerLat, state.centerLng, state.zoom);
        const geo = pickerWorldToLatLng(
            centerWorld.x - rect.width / 2 + localX,
            centerWorld.y - rect.height / 2 + localY,
            state.zoom
        );
        setPin(geo.lat, geo.lng);
    });

    const endPinDrag = (event) => {
        if (pinDragId !== event.pointerId) return;
        pinDragId = null;
        pinEl.classList.remove('is-dragging');
        if (pinEl.hasPointerCapture(event.pointerId)) {
            pinEl.releasePointerCapture(event.pointerId);
        }
        showFeedback(`Updated property pin to ${state.pinLat.toFixed(6)}, ${state.pinLng.toFixed(6)}.`, 'ok');
    };
    pinEl.addEventListener('pointerup', endPinDrag);
    pinEl.addEventListener('pointercancel', endPinDrag);

    // Wheel zoom anchored at cursor
    stage.addEventListener('wheel', (event) => {
        event.preventDefault();
        const rect = stage.getBoundingClientRect();
        const delta = event.deltaY < 0 ? 1 : -1;
        setZoom(state.zoom + delta, event.clientX - rect.left, event.clientY - rect.top);
    }, { passive: false });

    // Keyboard accessibility (arrows nudge pin, +/- zoom)
    stage.addEventListener('keydown', (event) => {
        if (event.key === '+' || event.key === '=') {
            event.preventDefault();
            setZoom(state.zoom + 1);
            return;
        }
        if (event.key === '-' || event.key === '_') {
            event.preventDefault();
            setZoom(state.zoom - 1);
            return;
        }
        const stepPx = event.shiftKey ? 16 : 4;
        const deltas = {
            ArrowUp: [0, -stepPx],
            ArrowDown: [0, stepPx],
            ArrowLeft: [-stepPx, 0],
            ArrowRight: [stepPx, 0],
        }[event.key];
        if (!deltas) return;
        event.preventDefault();
        const baseLat = state.hasPin ? state.pinLat : state.centerLat;
        const baseLng = state.hasPin ? state.pinLng : state.centerLng;
        const world = pickerLatLngToWorld(baseLat, baseLng, state.zoom);
        const next = pickerWorldToLatLng(world.x + deltas[0], world.y + deltas[1], state.zoom);
        setPin(next.lat, next.lng, { recenter: true });
    });

    // Zoom buttons
    picker.querySelectorAll('[data-picker-zoom]').forEach((btn) => {
        btn.addEventListener('click', () => {
            setZoom(state.zoom + (btn.dataset.pickerZoom === 'in' ? 1 : -1));
        });
    });

    // Layer switch (Roadmap / Satellite)
    layerBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const nextLayer = btn.dataset.pickerLayer === 'y' ? 'y' : 'm';
            if (state.layer === nextLayer) return;
            state.layer = nextLayer;
            layerBtns.forEach((b) => {
                const active = b.dataset.pickerLayer === nextLayer;
                b.classList.toggle('is-active', active);
                b.setAttribute('aria-pressed', String(active));
            });
            render();
        });
    });

    // Clear pin
    clearBtn?.addEventListener('click', clearPin);

    // Center on selected municipality / barangay
    const panToSelectedArea = (announce = false) => {
        const area = selectedAreaCoords();
        state.centerLat = area.lat;
        state.centerLng = area.lng;
        state.zoom = area.zoom;
        render();
        if (announce) {
            showFeedback(`Centered map on ${area.label}. Click your exact building to drop or move the pin.`);
        }
    };

    jumpAreaBtn?.addEventListener('click', () => panToSelectedArea(true));
    municipalitySel?.addEventListener('change', () => {
        if (!state.hasPin) panToSelectedArea(false);
    });
    barangaySel?.addEventListener('change', () => {
        if (!state.hasPin) panToSelectedArea(false);
    });

    // Use current GPS location
    gpsBtn?.addEventListener('click', () => {
        if (!navigator.geolocation) {
            showFeedback('Geolocation is not supported in this browser. Click directly on the map instead.', 'error');
            return;
        }
        gpsBtn.disabled = true;
        showFeedback('Detecting your current GPS location...');
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                gpsBtn.disabled = false;
                const accuracy = Math.round(pos.coords.accuracy || 0);
                setPin(pos.coords.latitude, pos.coords.longitude, { recenter: true, zoom: 18 });
                showFeedback(
                    `Pinned your current GPS location${accuracy ? ` (~${accuracy} m accuracy)` : ''}. Drag the red pin to fine-tune your exact entrance.`,
                    'ok'
                );
            },
            () => {
                gpsBtn.disabled = false;
                showFeedback('Location permission was declined or unavailable. Click directly on the Google Map to drop your pin.', 'error');
            },
            { enableHighAccuracy: true, timeout: 12000 }
        );
    });

    // Locate from pasted Google Maps URL, coordinates, or local Antique town/barangay/campus
    const handleLocateInput = () => {
        if (!pasteInput) return;
        const query = pasteInput.value.trim();
        if (!query) {
            showFeedback('Paste a Google Maps link, coordinates (e.g. 10.7453, 121.9410), or an Antique town/campus name.', 'error');
            return;
        }
        const parsed = parseCoordinateOrMapLink(query);
        if (parsed) {
            setPin(parsed.lat, parsed.lng, { recenter: true, zoom: 18 });
            showFeedback(`Located and pinned ${parsed.lat.toFixed(6)}, ${parsed.lng.toFixed(6)} on Google Maps.`, 'ok');
            return;
        }

        const needle = query.toLowerCase();
        const campusMatch = ANTIQUE_CAMPUS_PLACES.find((place) => place.label.toLowerCase().includes(needle));
        if (campusMatch) {
            state.centerLat = campusMatch.lat;
            state.centerLng = campusMatch.lng;
            state.zoom = 17;
            render();
            showFeedback(`Centered near ${campusMatch.label}. Click your exact building on the map to drop the pin.`, 'ok');
            return;
        }

        const optionPool = [
            ...Array.from(barangaySel?.options || []),
            ...Array.from(municipalitySel?.options || []),
        ];
        const areaMatch = optionPool.find((opt) => {
            const lat = Number.parseFloat(opt.dataset.lat || '');
            const lng = Number.parseFloat(opt.dataset.lng || '');
            return opt.value && Number.isFinite(lat) && Number.isFinite(lng) && opt.textContent.toLowerCase().includes(needle);
        });
        if (areaMatch) {
            state.centerLat = Number.parseFloat(areaMatch.dataset.lat);
            state.centerLng = Number.parseFloat(areaMatch.dataset.lng);
            state.zoom = areaMatch.parentElement === barangaySel ? 16 : 14;
            render();
            showFeedback(`Centered on ${areaMatch.textContent.trim()}. Click your exact building on the map to drop the pin.`, 'ok');
            return;
        }

        showFeedback('No coordinates or Antique place matched. Try pasting a Google Maps link (with @lat,lng), typing coordinates like 10.7453, 121.9410, or clicking directly on the map.', 'error');
    };

    parseBtn?.addEventListener('click', handleLocateInput);
    pasteInput?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            handleLocateInput();
        }
    });

    // Two-way sync when typing coordinates directly into Latitude / Longitude fields
    const handleManualCoords = () => {
        if (syncingInputs) return;
        const latRaw = latInput.value.trim();
        const lngRaw = lngInput.value.trim();
        if (latRaw === '' && lngRaw === '') {
            state.hasPin = false;
            render();
            return;
        }
        const lat = Number.parseFloat(latRaw);
        const lng = Number.parseFloat(lngRaw);
        if (Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 85.05 && Math.abs(lng) <= 180) {
            setPin(lat, lng, { recenter: true, zoom: Math.max(state.zoom, 17), writeInputs: false });
        }
    };
    latInput.addEventListener('change', handleManualCoords);
    lngInput.addEventListener('change', handleManualCoords);

    if ('ResizeObserver' in window) {
        new ResizeObserver(() => render()).observe(stage);
    }
    render();
});

// Multi-photo drag & drop + thumbnail previews
document.querySelectorAll('[data-multi-dropzone]').forEach((zone) => {
    const input = zone.querySelector('[data-multi-photo-input]');
    const grid = zone.querySelector('[data-multi-photo-preview]');
    if (!input || !grid) return;
    let previewUrls = [];

    const renderPreviews = () => {
        previewUrls.forEach((u) => URL.revokeObjectURL(u));
        previewUrls = [];
        grid.replaceChildren();
        const files = Array.from(input.files || []).filter((f) => f.type.startsWith('image/'));
        if (!files.length) {
            grid.hidden = true;
            return;
        }
        grid.hidden = false;
        files.slice(0, 12).forEach((file, index) => {
            const url = URL.createObjectURL(file);
            previewUrls.push(url);
            const item = document.createElement('figure');
            item.className = 'preview-thumb';
            const img = document.createElement('img');
            img.src = url;
            img.alt = file.name;
            const cap = document.createElement('figcaption');
            cap.textContent = (index === 0 ? '1st · ' : '') + file.name;
            item.append(img, cap);
            grid.append(item);
        });
    };

    input.addEventListener('change', renderPreviews);
    ['dragenter', 'dragover'].forEach((ev) => {
        zone.addEventListener(ev, (e) => {
            e.preventDefault();
            zone.classList.add('is-dragging');
        });
    });
    ['dragleave', 'drop'].forEach((ev) => {
        zone.addEventListener(ev, (e) => {
            e.preventDefault();
            zone.classList.remove('is-dragging');
        });
    });
    zone.addEventListener('drop', (e) => {
        if (!e.dataTransfer?.files?.length) return;
        const dt = new DataTransfer();
        Array.from(e.dataTransfer.files).slice(0, 12).forEach((file) => {
            if (file.type.startsWith('image/')) dt.items.add(file);
        });
        input.files = dt.files;
        renderPreviews();
    });
});

// Dynamic Custom Necessities / Extra Details builder
document.querySelectorAll('[data-custom-details]').forEach((builder) => {
    const rowsWrap = builder.querySelector('[data-custom-rows]');
    const addBtn = builder.querySelector('[data-add-custom-row]');
    if (!rowsWrap || !addBtn) return;

    const createRow = () => {
        const div = document.createElement('div');
        div.className = 'custom-detail-row';
        div.setAttribute('data-custom-row', '');
        div.innerHTML =
            '<input type="text" name="custom_label[]" maxlength="80" aria-label="Custom detail label" placeholder="Label (e.g. Appliance Fee)">' +
            '<input type="text" name="custom_value[]" maxlength="240" aria-label="Custom detail value" placeholder="Detail (e.g. ₱150/mo for rice cooker)">' +
            '<button type="button" class="button small secondary icon-only" data-remove-custom-row aria-label="Remove row"><svg class="icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2m-9 0h10l-1 14a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2L6 6Z"/></svg></button>';
        return div;
    };

    addBtn.addEventListener('click', () => {
        if (rowsWrap.children.length >= 20) return;
        const row = createRow();
        rowsWrap.append(row);
        row.querySelector('input')?.focus();
    });

    rowsWrap.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-remove-custom-row]');
        if (!remove) return;
        const row = remove.closest('[data-custom-row]');
        if (rowsWrap.children.length > 1) {
            row.remove();
        } else {
            row.querySelectorAll('input').forEach((inp) => { inp.value = ''; });
        }
    });
});

// No-curfew toggle helper
const noCurfewBox = document.querySelector('input[name="no_curfew"]');
const curfewInput = document.querySelector('input[name="curfew_time"]');
if (noCurfewBox && curfewInput) {
    const syncCurfew = () => {
        if (noCurfewBox.checked) curfewInput.value = '';
        curfewInput.disabled = noCurfewBox.checked;
    };
    noCurfewBox.addEventListener('change', syncCurfew);
    syncCurfew();
}

// Multi-Room Builder (new landlord setup: specify how many rooms, types, capacity & rates)
document.querySelectorAll('[data-rooms-builder]').forEach((builder) => {
    const rowsWrap = builder.querySelector('[data-room-rows]');
    const countInput = builder.querySelector('[data-room-count-input]');
    const generateBtn = builder.querySelector('[data-generate-rooms]');
    const addBtn = builder.querySelector('[data-add-room-row]');
    if (!rowsWrap) return;

    const createRoomRow = (index) => {
        const div = document.createElement('div');
        div.className = 'room-builder-row';
        div.setAttribute('data-room-row', '');
        const labelNumber = 100 + index;
        div.innerHTML =
            '<div class="room-builder-row-head">' +
                `<strong data-room-row-title>Room #${index}</strong>` +
                '<button type="button" class="button small secondary icon-only" data-remove-room-row aria-label="Remove room row"><svg class="icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2m-9 0h10l-1 14a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2L6 6Z"/></svg></button>' +
            '</div>' +
            '<div class="room-builder-fields">' +
                `<label class="form-field">Room / Unit name<input type="text" name="rooms_number[]" maxlength="30" value="Room ${labelNumber}" placeholder="e.g. Room ${labelNumber}, Unit A"></label>` +
                '<label class="form-field">Room type<select name="rooms_type[]"><option value="solo">Solo Room</option><option value="shared" selected>Shared Room</option><option value="studio">Studio / Apartment Unit</option></select></label>' +
                '<label class="form-field">Can accommodate (persons / beds)<input type="number" name="rooms_capacity[]" min="1" max="255" value="2" placeholder="e.g. 2"></label>' +
                '<label class="form-field">Monthly rent per bed / unit (₱)<input type="number" name="rooms_rate[]" min="0.01" step="0.01" max="99999999.99" placeholder="e.g. 2500"></label>' +
                '<label class="form-field">Floor<input type="number" name="rooms_floor[]" min="1" max="50" value="1"></label>' +
                '<label class="form-field span-2">Room notes / inclusions (optional)<input type="text" name="rooms_description[]" maxlength="500" placeholder="e.g. Own CR, study desk, electric fan, good ventilation"></label>' +
            '</div>';
        return div;
    };

    const renumberRows = () => {
        const rows = rowsWrap.querySelectorAll('[data-room-row]');
        rows.forEach((row, idx) => {
            const title = row.querySelector('[data-room-row-title]');
            if (title) title.textContent = `Room #${idx + 1}`;
        });
        if (countInput) countInput.value = String(rows.length);
    };

    const syncCount = (targetCount) => {
        const clamped = Math.max(1, Math.min(30, Number.parseInt(String(targetCount), 10) || 1));
        while (rowsWrap.querySelectorAll('[data-room-row]').length < clamped) {
            const nextIdx = rowsWrap.querySelectorAll('[data-room-row]').length + 1;
            rowsWrap.append(createRoomRow(nextIdx));
        }
        while (rowsWrap.querySelectorAll('[data-room-row]').length > clamped) {
            rowsWrap.lastElementChild?.remove();
        }
        renumberRows();
    };

    generateBtn?.addEventListener('click', () => {
        syncCount(countInput?.value || 1);
    });

    addBtn?.addEventListener('click', () => {
        const current = rowsWrap.querySelectorAll('[data-room-row]').length;
        if (current >= 30) return;
        const row = createRoomRow(current + 1);
        rowsWrap.append(row);
        renumberRows();
        row.querySelector('input')?.focus();
    });

    rowsWrap.addEventListener('click', (event) => {
        const removeBtn = event.target.closest('[data-remove-room-row]');
        if (!removeBtn) return;
        const row = removeBtn.closest('[data-room-row]');
        const rows = rowsWrap.querySelectorAll('[data-room-row]');
        if (rows.length > 1) {
            row?.remove();
            renumberRows();
        } else if (row) {
            row.querySelectorAll('input').forEach((inp) => {
                if (inp.name === 'rooms_capacity[]') inp.value = '1';
                else if (inp.name === 'rooms_floor[]') inp.value = '1';
                else inp.value = '';
            });
        }
        builder.closest('form')?.dispatchEvent(new Event('change', { bubbles: true }));
    });
});

// Manual Custom Amenity Adder (Property & Room forms)
document.querySelectorAll('[data-custom-amenities]').forEach((fieldset) => {
    const grid = fieldset.querySelector('[data-amenity-grid]');
    const input = fieldset.querySelector('[data-custom-amenity-input]');
    const addBtn = fieldset.querySelector('[data-add-custom-amenity]');
    const feedback = fieldset.querySelector('[data-custom-amenity-feedback]');
    if (!grid || !input || !addBtn) return;

    const existingLabels = () => {
        const map = new Map();
        grid.querySelectorAll('label.amenity-pill-option').forEach((lbl) => {
            const text = (lbl.querySelector('span')?.textContent || '').trim().replace(/\s+/g, ' ');
            const box = lbl.querySelector('input[type="checkbox"]');
            if (text && box) {
                map.set(text.toLowerCase(), box);
            }
        });
        return map;
    };

    const addFromInput = () => {
        const raw = input.value.trim();
        if (!raw) {
            input.focus();
            return;
        }
        const parts = raw.split(/[,\r\n]+/).map((p) => p.trim().replace(/\s+/g, ' ')).filter(Boolean);
        if (!parts.length) {
            input.value = '';
            input.focus();
            return;
        }

        const known = existingLabels();
        const addedNames = [];
        const checkedExisting = [];

        for (const labelText of parts) {
            if (labelText.length > 80) {
                if (feedback) {
                    feedback.textContent = `"${labelText.slice(0, 30)}..." is too long (max 80 characters per amenity).`;
                }
                return;
            }
            const key = labelText.toLowerCase();
            if (known.has(key)) {
                const box = known.get(key);
                if (!box.checked) {
                    box.checked = true;
                    box.dispatchEvent(new Event('change', { bubbles: true }));
                }
                checkedExisting.push(labelText);
                continue;
            }

            const pill = document.createElement('label');
            pill.className = 'amenity-pill-option is-custom-amenity';
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.name = 'custom_amenities[]';
            checkbox.value = labelText;
            checkbox.checked = true;
            const span = document.createElement('span');
            span.textContent = labelText;
            pill.append(checkbox, span);
            grid.append(pill);
            known.set(key, checkbox);
            addedNames.push(labelText);
        }

        input.value = '';
        fieldset.closest('form')?.dispatchEvent(new Event('change', { bubbles: true }));

        if (feedback) {
            const notes = [];
            if (addedNames.length) notes.push(`Added: ${addedNames.join(', ')}`);
            if (checkedExisting.length) notes.push(`Selected existing: ${checkedExisting.join(', ')}`);
            feedback.textContent = notes.length
                ? `${notes.join(' · ')}. Click Save to store with your listing.`
                : 'Type custom amenities and press Enter or click Add Amenity (comma-separated supported).';
        }
        input.focus();
    };

    addBtn.addEventListener('click', addFromInput);
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            addFromInput();
        }
    });
});
