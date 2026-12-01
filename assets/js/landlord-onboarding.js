'use strict';

(function initLandlordOnboardingTabs() {
    const tablist = document.querySelector('[data-guide-tablist]');
    if (!tablist) return;

    const tabs = Array.from(tablist.querySelectorAll('[role="tab"]'));
    const panels = tabs
        .map((tab) => document.getElementById(tab.getAttribute('aria-controls') || ''))
        .filter(Boolean);

    const activate = (targetTab, moveFocus) => {
        tabs.forEach((tab, index) => {
            const selected = tab === targetTab;
            tab.setAttribute('aria-selected', String(selected));
            tab.tabIndex = selected ? 0 : -1;
            const panel = panels[index];
            if (panel) {
                panel.hidden = !selected;
            }
        });
        if (moveFocus) {
            targetTab.focus();
        }
    };

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => activate(tab, false));
        tab.addEventListener('keydown', (event) => {
            let nextIndex = null;
            if (event.key === 'ArrowRight') nextIndex = (index + 1) % tabs.length;
            if (event.key === 'ArrowLeft') nextIndex = (index - 1 + tabs.length) % tabs.length;
            if (event.key === 'Home') nextIndex = 0;
            if (event.key === 'End') nextIndex = tabs.length - 1;
            if (nextIndex !== null) {
                event.preventDefault();
                activate(tabs[nextIndex], true);
            }
        });
    });

    // Support direct hash jump like #step-upload
    const hash = window.location.hash.slice(1);
    if (hash) {
        const matchingTab = tabs.find((tab) => tab.getAttribute('aria-controls') === hash);
        if (matchingTab) {
            activate(matchingTab, false);
        }
    }
})();
