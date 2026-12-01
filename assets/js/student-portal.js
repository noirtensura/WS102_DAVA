'use strict';

(function initStudentPortalFinder() {
    const form = document.querySelector('[data-student-finder-form]');
    if (!form) return;

    const gpsBtn = form.querySelector('[data-student-gps]');
    const statusEl = form.querySelector('[data-student-gps-status]');
    const latInput = form.querySelector('input[name="lat"]');
    const lngInput = form.querySelector('input[name="lng"]');
    const radiusInput = form.querySelector('input[name="radius"]');
    const qInput = form.querySelector('input[name="q"]');

    const setStatus = (text) => {
        if (!statusEl) return;
        statusEl.textContent = text;
        statusEl.hidden = !text;
    };

    gpsBtn?.addEventListener('click', () => {
        if (!navigator.geolocation) {
            setStatus('Location services are unavailable in this browser. Type your town or campus instead.');
            qInput?.focus();
            return;
        }
        gpsBtn.disabled = true;
        setStatus('Detecting your current location in Antique…');
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                if (latInput) latInput.value = pos.coords.latitude.toFixed(6);
                if (lngInput) lngInput.value = pos.coords.longitude.toFixed(6);
                if (radiusInput) radiusInput.value = '5000';
                setStatus('Location detected! Loading nearest boarding houses and apartments…');
                form.submit();
            },
            () => {
                gpsBtn.disabled = false;
                setStatus('Could not access GPS permission. Enter a campus or municipality (e.g., San Jose, Sibalom).');
                qInput?.focus();
            },
            { enableHighAccuracy: false, timeout: 8000, maximumAge: 180000 }
        );
    });
})();
