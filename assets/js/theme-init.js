'use strict';

(function initDayonTheme() {
    var storageKey = 'dayon-theme';
    var theme = null;
    try {
        var saved = window.localStorage.getItem(storageKey);
        if (saved === 'light' || saved === 'dark') {
            theme = saved;
        }
    } catch (_error) {
        theme = null;
    }
    if (!theme) {
        theme = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches)
            ? 'dark'
            : 'light';
    }
    document.documentElement.dataset.theme = theme;
    var meta = document.querySelector('meta[name="theme-color"]');
    if (meta) {
        meta.setAttribute('content', theme === 'dark' ? '#091e1b' : '#e2f0eb');
    }
})();
