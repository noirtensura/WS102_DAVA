'use strict';

(function initThemeToggle() {
    const STORAGE_KEY = 'dayon-theme';
    const root = document.documentElement;
    const mediaQuery = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    const getSavedTheme = () => {
        try {
            const value = window.localStorage.getItem(STORAGE_KEY);
            return value === 'light' || value === 'dark' ? value : null;
        } catch (_error) {
            return null;
        }
    };

    const currentTheme = () => (root.dataset.theme === 'dark' ? 'dark' : 'light');

    const applyTheme = (theme) => {
        const resolved = theme === 'dark' ? 'dark' : 'light';
        root.dataset.theme = resolved;
        const meta = document.querySelector('meta[name="theme-color"]');
        if (meta) {
            meta.setAttribute('content', resolved === 'dark' ? '#0c1a13' : '#f7f5ef');
        }
        const isDark = resolved === 'dark';
        document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
            button.setAttribute('aria-pressed', String(isDark));
            button.setAttribute('aria-label', isDark ? 'Switch to light mode' : 'Switch to dark mode');
            const label = button.querySelector('[data-theme-label]');
            if (label) {
                label.textContent = isDark
                    ? (button.dataset.labelLight || 'Light')
                    : (button.dataset.labelDark || 'Dark');
            }
        });
    };

    applyTheme(getSavedTheme() || (mediaQuery?.matches ? 'dark' : 'light'));

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-theme-toggle]');
        if (!button) return;
        const next = currentTheme() === 'dark' ? 'light' : 'dark';
        try {
            window.localStorage.setItem(STORAGE_KEY, next);
        } catch (_error) {
            // Storage may be unavailable in private browsing modes.
        }
        applyTheme(next);
    });

    mediaQuery?.addEventListener('change', (event) => {
        if (!getSavedTheme()) {
            applyTheme(event.matches ? 'dark' : 'light');
        }
    });

    window.addEventListener('storage', (event) => {
        if (event.key === STORAGE_KEY && (event.newValue === 'light' || event.newValue === 'dark')) {
            applyTheme(event.newValue);
        }
    });
})();

document.querySelectorAll('[data-navigation]').forEach((menu) => {
    const viewport = matchMedia('(max-width: ' + menu.dataset.navigation + 'px)');
    const sync = () => { menu.open = !viewport.matches; };
    sync();
    viewport.addEventListener('change', sync);
    menu.addEventListener('keydown', (event) => {
        if (viewport.matches && menu.open && event.key === 'Escape') {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
    menu.querySelectorAll('nav a').forEach((link) => {
        link.addEventListener('click', () => {
            if (viewport.matches && link.hash && new URL(link.href).pathname === location.pathname) {
                menu.open = false;
            }
        });
    });
});

function revealLocationTarget() {
    const target = document.getElementById(location.hash.slice(1));
    let disclosure = target?.closest('details');
    let revealed = false;
    while (disclosure) {
        revealed ||= !disclosure.open;
        disclosure.open = true;
        disclosure = disclosure.parentElement.closest('details');
    }
    if (revealed) target.scrollIntoView({ block: 'start' });
    return target;
}

const locationTarget = revealLocationTarget();
window.addEventListener('hashchange', revealLocationTarget);

let activeScrollAnimId = 0;

function smoothScrollToTop() {
    if (activeScrollAnimId) {
        window.cancelAnimationFrame(activeScrollAnimId);
        activeScrollAnimId = 0;
    }
    const startY = window.scrollY || document.documentElement.scrollTop || 0;
    if (startY <= 0) return;

    const duration = Math.min(720, Math.max(420, Math.round(startY * 0.38)));
    let startTime = 0;

    const cleanup = () => {
        window.removeEventListener('wheel', cancelOnUserInput);
        window.removeEventListener('touchstart', cancelOnUserInput);
        window.removeEventListener('keydown', cancelOnUserInput);
    };

    const cancelOnUserInput = () => {
        if (activeScrollAnimId) {
            window.cancelAnimationFrame(activeScrollAnimId);
            activeScrollAnimId = 0;
        }
        cleanup();
    };

    window.addEventListener('wheel', cancelOnUserInput, { passive: true, once: true });
    window.addEventListener('touchstart', cancelOnUserInput, { passive: true, once: true });
    window.addEventListener('keydown', cancelOnUserInput, { once: true });

    const step = (now) => {
        if (!startTime) startTime = now;
        const progress = Math.min(1, (now - startTime) / duration);
        const eased = 1 - Math.pow(1 - progress, 3);
        const nextY = Math.round(startY * (1 - eased));
        window.scrollTo({ top: nextY, left: 0, behavior: 'instant' });
        if (progress < 1) {
            activeScrollAnimId = window.requestAnimationFrame(step);
        } else {
            activeScrollAnimId = 0;
            cleanup();
        }
    };

    activeScrollAnimId = window.requestAnimationFrame(step);
}

(function initPublicNavActiveState() {
    if (!document.body.classList.contains('home-landing')) return;
    const navLinks = Array.from(document.querySelectorAll('.public-nav a[data-nav-section]'));
    if (!navLinks.length) return;

    const sectionIds = ['about', 'why-choose-dayon'];
    const sections = sectionIds
        .map((id) => ({ id, el: document.getElementById(id) }))
        .filter((item) => item.el);

    let activeKey = 'home';
    let lockUntil = 0;
    let rafId = 0;

    const setActive = (key) => {
        if (activeKey === key) return;
        activeKey = key;
        navLinks.forEach((link) => {
            if (link.dataset.navSection === key) {
                link.setAttribute('aria-current', 'page');
            } else {
                link.removeAttribute('aria-current');
            }
        });
    };

    const resolveFromHash = () => {
        const hashId = location.hash.replace(/^#/, '');
        return sectionIds.includes(hashId) ? hashId : null;
    };

    const resolveFromScroll = () => {
        const doc = document.documentElement;
        if (window.innerHeight + window.scrollY >= doc.scrollHeight - 40 && sections.length) {
            return sections[sections.length - 1].id;
        }
        const threshold = Math.max(120, Math.round(window.innerHeight * 0.4));
        let matched = 'home';
        for (const section of sections) {
            if (section.el.getBoundingClientRect().top <= threshold) {
                matched = section.id;
            }
        }
        return matched;
    };

    const syncFromScroll = () => {
        rafId = 0;
        if (Date.now() < lockUntil) return;
        setActive(resolveFromScroll());
    };

    const initialHash = resolveFromHash();
    if (initialHash) {
        lockUntil = Date.now() + 700;
        setActive(initialHash);
    }

    navLinks.forEach((link) => {
        const key = link.dataset.navSection;
        if (key === 'home' || sectionIds.includes(key)) {
            link.addEventListener('click', (event) => {
                lockUntil = Date.now() + 700;
                setActive(key);
                if (key === 'home' && location.pathname === new URL(link.href).pathname && !location.search) {
                    event.preventDefault();
                    smoothScrollToTop();
                    if (location.hash) {
                        history.replaceState(null, '', location.pathname);
                    }
                }
            });
        }
    });

    window.addEventListener('hashchange', () => {
        const hashKey = resolveFromHash();
        lockUntil = Date.now() + 700;
        setActive(hashKey || 'home');
    });

    window.addEventListener('scroll', () => {
        if (!rafId) rafId = window.requestAnimationFrame(syncFromScroll);
    }, { passive: true });
})();

(function initBackToTop() {
    const button = document.querySelector('[data-back-to-top]');
    if (!button) return;

    const SHOW_THRESHOLD_PX = 320;
    let visible = false;
    let rafId = 0;

    const sync = () => {
        rafId = 0;
        const shouldShow = window.scrollY > SHOW_THRESHOLD_PX;
        if (shouldShow === visible) return;
        visible = shouldShow;
        button.classList.toggle('is-visible', visible);
        button.setAttribute('aria-hidden', String(!visible));
        button.tabIndex = visible ? 0 : -1;
    };

    sync();
    window.addEventListener('scroll', () => {
        if (!rafId) rafId = window.requestAnimationFrame(sync);
    }, { passive: true });

    button.addEventListener('click', () => {
        smoothScrollToTop();
        if (document.body.classList.contains('home-landing') && location.hash) {
            history.replaceState(null, '', location.pathname + location.search);
        }
        button.blur();
    });
})();
// Unified Top-Right Single-Line Notification Stack (5s Auto-Dismiss, Zero Duplicates)
const NOTICE_LIFETIME_MS = 5000;

function getNotificationCorner() {
    let corner = document.getElementById('dayon-notification-corner');
    if (!corner) {
        corner = document.createElement('div');
        corner.id = 'dayon-notification-corner';
        corner.className = 'notification-corner';
        corner.setAttribute('aria-live', 'polite');
        document.body.append(corner);
    }
    return corner;
}

function noticeFingerprint(node) {
    const key = node.dataset?.cornerNotice || '';
    const text = (node.textContent || '').replace(/\s+/g, ' ').trim().toLowerCase();
    return key ? ('key:' + key) : ('text:' + text);
}

function scheduleAutoDismiss(node, delayMs = NOTICE_LIFETIME_MS) {
    if (node.dataset.autoDismissBound === '1') return;
    node.dataset.autoDismissBound = '1';
    const dismissNow = () => {
        if (!node.isConnected) return;
        node.classList.add('is-leaving');
        setTimeout(() => node.remove(), 220);
    };
    let timer = setTimeout(dismissNow, delayMs);
    const pause = () => clearTimeout(timer);
    const resume = () => {
        clearTimeout(timer);
        timer = setTimeout(dismissNow, delayMs);
    };
    node.addEventListener('mouseenter', pause);
    node.addEventListener('focusin', pause);
    node.addEventListener('mouseleave', resume);
    node.addEventListener('focusout', resume);
}

function mountCornerNotice(node, delayMs = NOTICE_LIFETIME_MS) {
    const corner = getNotificationCorner();
    const fp = noticeFingerprint(node);
    const existing = Array.from(corner.children).find((child) => noticeFingerprint(child) === fp);
    if (existing) {
        if (node !== existing) node.remove();
        return;
    }
    corner.append(node);
    scheduleAutoDismiss(node, delayMs);
}

function syncCornerNotifications() {
    document.querySelectorAll('.flash-stack').forEach((stack) => {
        if (stack.closest('.auth-modal-flash')) return;
        stack.querySelectorAll(':scope > .flash').forEach((flashEl) => {
            mountCornerNotice(flashEl, NOTICE_LIFETIME_MS);
        });
        if (!stack.children.length) stack.remove();
    });

    document.querySelectorAll('[data-corner-notice]').forEach((notice) => {
        if (notice.closest('#dayon-notification-corner')) return;
        const key = notice.dataset.cornerNotice || '';
        if (key === 'guest-preview') {
            try {
                if (sessionStorage.getItem('dayon:seen-notice:' + key) === '1') {
                    notice.remove();
                    return;
                }
                sessionStorage.setItem('dayon:seen-notice:' + key, '1');
            } catch {
                // Session storage optional.
            }
        }
        mountCornerNotice(notice, NOTICE_LIFETIME_MS);
    });
}

syncCornerNotifications();
document.addEventListener('dayon:sync-notices', syncCornerNotifications);

document.querySelectorAll('.table-wrap').forEach((container) => {
    const table = container.querySelector('table');
    if (!table) return;

    const panel = container.closest('.panel');
    const heading = container.previousElementSibling?.matches('h2, h3') ? container.previousElementSibling
        : (panel?.querySelector('h2, h3') ?? container.closest('main')?.querySelector('h1'));
    const hint = document.createElement('p');
    hint.className = 'table-scroll-hint';
    hint.textContent = 'Scroll horizontally to see all columns.';
    hint.hidden = true;
    container.before(hint);

    const sync = () => {
        const overflow = container.scrollWidth > container.clientWidth + 1;
        hint.hidden = !overflow;
        if (overflow) {
            container.tabIndex = 0;
            container.setAttribute('role', 'region');
            container.setAttribute('aria-label', (heading?.textContent.trim() || 'Data') + ' table, scroll for more columns');
        } else {
            container.removeAttribute('tabindex');
            container.removeAttribute('role');
            container.removeAttribute('aria-label');
        }
    };

    if ('ResizeObserver' in window) new ResizeObserver(sync).observe(container);
    sync();
});

const confirmDialog = document.querySelector('[data-confirm-dialog]');
const confirmDialogForm = confirmDialog?.querySelector('[data-confirm-form]');
const confirmCancelBtn = confirmDialog?.querySelector('[data-confirm-cancel]');
const confirmReasonWrap = confirmDialog?.querySelector('[data-confirm-reason-wrap]');
const confirmReasonInput = confirmDialog?.querySelector('#confirm-reason-input');
const confirmReasonLabel = confirmDialog?.querySelector('[data-confirm-reason-label]');
const confirmRecipientEl = confirmDialog?.querySelector('[data-confirm-recipient]');
const confirmReasonError = confirmDialog?.querySelector('[data-confirm-reason-error]');
let pendingForm;
let pendingButton;
let pendingRequiresReason = false;
let confirmingSubmission = false;

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (form === confirmDialogForm) return;
    const submitter = event.submitter || (form instanceof HTMLFormElement ? form.querySelector('button[type="submit"], button:not([type])') : null);
    const message = submitter?.dataset.confirm;
    if (!message || confirmingSubmission || event.defaultPrevented) return;
    const requiresReason = submitter.dataset.confirmRequireReason === '1';

    if (!confirmDialog?.showModal) {
        if (requiresReason) {
            const entered = window.prompt(message + '\n\nEnter the reason for rejection:');
            const clean = String(entered || '').trim();
            if (clean.length < 3) {
                event.preventDefault();
                return;
            }
            let noteField = form.querySelector('input[name="note"], textarea[name="note"]');
            if (!noteField) {
                noteField = document.createElement('input');
                noteField.type = 'hidden';
                noteField.name = 'note';
                form.append(noteField);
            }
            noteField.value = clean;
            return;
        }
        if (!window.confirm(message)) event.preventDefault();
        return;
    }

    event.preventDefault();
    pendingForm = form;
    pendingButton = submitter;
    pendingRequiresReason = requiresReason;

    const titleEl = confirmDialog.querySelector('#confirm-title');
    const messageEl = confirmDialog.querySelector('#confirm-message');
    const submitBtn = confirmDialog.querySelector('[data-confirm-submit]');

    if (titleEl) {
        titleEl.textContent = submitter.dataset.confirmTitle || 'Confirm this action';
    }
    if (messageEl) {
        messageEl.textContent = message;
    }
    if (confirmCancelBtn) {
        confirmCancelBtn.textContent = submitter.dataset.confirmCancel || 'Keep unchanged';
    }
    if (submitBtn) {
        submitBtn.textContent = submitter.dataset.confirmLabel || submitter.textContent.trim();
        const isPrimary = submitter.dataset.confirmTone === 'primary';
        submitBtn.classList.toggle('danger', !isPrimary);
    }
    if (confirmReasonWrap && confirmReasonInput) {
        confirmReasonWrap.hidden = !requiresReason;
        confirmReasonInput.value = '';
        confirmReasonInput.required = requiresReason;
        if (confirmReasonLabel) {
            confirmReasonLabel.textContent = submitter.dataset.confirmReasonLabel || 'Reason for rejection';
        }
        if (confirmRecipientEl) {
            const recipient = submitter.dataset.confirmRecipient || '';
            confirmRecipientEl.textContent = recipient ? ('This reason will be emailed directly to ' + recipient + '.') : '';
            confirmRecipientEl.hidden = !requiresReason || recipient === '';
        }
        if (confirmReasonError) {
            confirmReasonError.textContent = '';
            confirmReasonError.hidden = true;
        }
    }
    confirmDialog.returnValue = '';
    confirmDialog.showModal();
    if (requiresReason && confirmReasonInput) {
        confirmReasonInput.focus();
    } else if (confirmCancelBtn) {
        confirmCancelBtn.focus();
    }
});

confirmCancelBtn?.addEventListener('click', () => {
    confirmDialog?.close('cancel');
});

confirmDialogForm?.addEventListener('submit', (event) => {
    if (!pendingRequiresReason || !confirmReasonInput) return;
    const reason = confirmReasonInput.value.trim();
    if (reason.length < 3) {
        event.preventDefault();
        if (confirmReasonError) {
            confirmReasonError.textContent = 'Please enter a rejection reason (at least 3 characters) to email the landlord.';
            confirmReasonError.hidden = false;
        }
        confirmReasonInput.focus();
        return;
    }
    if (confirmReasonError) {
        confirmReasonError.textContent = '';
        confirmReasonError.hidden = true;
    }
});

confirmDialog?.addEventListener('click', (event) => {
    if (event.target === confirmDialog) {
        confirmDialog.close('cancel');
    }
});

confirmDialog?.addEventListener('close', () => {
    const form = pendingForm;
    const button = pendingButton;
    const requiresReason = pendingRequiresReason;
    const reason = confirmReasonInput ? confirmReasonInput.value.trim() : '';
    pendingForm = null;
    pendingButton = null;
    pendingRequiresReason = false;
    if (confirmDialog.returnValue !== 'confirm' || !form?.isConnected || button?.form !== form) return;

    if (requiresReason) {
        if (reason.length < 3) return;
        let noteField = form.querySelector('input[name="note"], textarea[name="note"]');
        if (!noteField) {
            noteField = document.createElement('input');
            noteField.type = 'hidden';
            noteField.name = 'note';
            form.append(noteField);
        }
        noteField.value = reason;
    }

    confirmingSubmission = true;
    try {
        form.requestSubmit(button);
    } finally {
        confirmingSubmission = false;
    }
});

// Unsaved Changes Confirmation Guard for Portal Forms
(() => {
    const portalMain = document.querySelector('.portal-main');
    if (!portalMain) return;

    const unsavedDialog = document.querySelector('[data-unsaved-dialog]');
    const unsavedMessage = unsavedDialog?.querySelector('#unsaved-message');
    const unsavedStayBtn = unsavedDialog?.querySelector('[data-unsaved-stay]');
    const unsavedDiscardBtn = unsavedDialog?.querySelector('[data-unsaved-discard]');
    const unsavedSaveBtn = unsavedDialog?.querySelector('[data-unsaved-save]');

    const EDITABLE_SELECTOR = 'input[name]:not([type="hidden"]):not([type="submit"]):not([type="button"]):not([type="reset"]):not([readonly]), textarea[name]:not([readonly]), select[name]';

    const trackedForms = Array.from(portalMain.querySelectorAll('form')).filter((form) => {
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return false;
        if (form.closest('dialog') || form.hasAttribute('data-no-unsaved-guard')) return false;
        return Boolean(form.querySelector(EDITABLE_SELECTOR));
    });

    if (!trackedForms.length) return;

    const serializeForm = (form) => {
        const parts = [];
        const fields = form.querySelectorAll(EDITABLE_SELECTOR);
        fields.forEach((el, idx) => {
            if (el.disabled) return;
            const key = el.name || `idx_${idx}`;
            if (el.type === 'checkbox' || el.type === 'radio') {
                parts.push(`${key}=${el.value}:${el.checked ? '1' : '0'}`);
            } else if (el.type === 'file') {
                const names = Array.from(el.files || [], (f) => `${f.name}:${f.size}`).join('|');
                parts.push(`${key}=file:${names}`);
            } else if (el instanceof HTMLSelectElement && el.multiple) {
                const vals = Array.from(el.selectedOptions, (o) => o.value).join('|');
                parts.push(`${key}=${vals}`);
            } else {
                parts.push(`${key}=${el.value}`);
            }
        });
        return parts.join('\u001f');
    };

    const initialSnapshots = new WeakMap();
    const userTouched = new WeakSet();
    let lastDirtyForm = null;
    let allowUnload = false;

    const captureBaselines = (onlyUntouched = false) => {
        trackedForms.forEach((form) => {
            if (onlyUntouched && userTouched.has(form)) return;
            initialSnapshots.set(form, serializeForm(form));
        });
    };

    captureBaselines(false);
    window.addEventListener('load', () => captureBaselines(true), { once: true });

    const isFormDirty = (form) => {
        if (!form?.isConnected) return false;
        return serializeForm(form) !== initialSnapshots.get(form);
    };

    const getActiveDirtyForm = () => {
        if (lastDirtyForm && isFormDirty(lastDirtyForm)) return lastDirtyForm;
        return trackedForms.find((form) => isFormDirty(form)) || null;
    };

    const findSaveSubmitButton = (form) => {
        if (!form) return null;
        const buttons = Array.from(form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]'));
        const nonDestructive = buttons.find((btn) => !btn.classList.contains('danger') && !btn.disabled && !btn.hasAttribute('data-confirm'));
        return nonDestructive || null;
    };

    trackedForms.forEach((form) => {
        const markTouched = () => {
            userTouched.add(form);
            if (isFormDirty(form)) {
                lastDirtyForm = form;
            }
        };
        form.addEventListener('input', markTouched);
        form.addEventListener('change', markTouched);
        form.addEventListener('submit', (event) => {
            if (!event.defaultPrevented) {
                allowUnload = true;
            }
        });
    });

    let pendingNavUrl = null;
    let pendingDirtyForm = null;

    const openUnsavedPrompt = (targetUrl, targetLabel, dirtyForm) => {
        const saveBtn = findSaveSubmitButton(dirtyForm);
        const destText = targetLabel ? ` before opening "${targetLabel}"` : ' before leaving this page';

        if (!unsavedDialog?.showModal) {
            if (window.confirm(`You have unsaved changes${destText}. Discard your unsaved changes and continue?`)) {
                allowUnload = true;
                window.location.assign(targetUrl);
            }
            return;
        }

        pendingNavUrl = targetUrl;
        pendingDirtyForm = dirtyForm;

        if (unsavedMessage) {
            unsavedMessage.textContent = saveBtn
                ? `You have unsaved input on this page. Would you like to save your changes or discard them${destText}?`
                : `You have unsaved input on this page. Do you want to discard your changes${destText}?`;
        }
        if (unsavedSaveBtn) {
            unsavedSaveBtn.hidden = !saveBtn;
            if (saveBtn) {
                const rawLabel = (saveBtn.textContent || saveBtn.value || '').trim();
                unsavedSaveBtn.textContent = rawLabel && rawLabel.length <= 26 ? rawLabel : 'Save changes';
            }
        }

        unsavedDialog.returnValue = '';
        unsavedDialog.showModal();
        (unsavedSaveBtn && !unsavedSaveBtn.hidden ? unsavedSaveBtn : unsavedStayBtn)?.focus();
    };

    unsavedStayBtn?.addEventListener('click', () => {
        unsavedDialog?.close('stay');
    });

    unsavedDiscardBtn?.addEventListener('click', () => {
        const urlToOpen = pendingNavUrl;
        unsavedDialog?.close('discard');
        if (urlToOpen) {
            allowUnload = true;
            window.location.assign(urlToOpen);
        }
    });

    unsavedSaveBtn?.addEventListener('click', () => {
        const dirtyForm = pendingDirtyForm;
        unsavedDialog?.close('save');
        if (!dirtyForm?.isConnected) return;
        const saveBtn = findSaveSubmitButton(dirtyForm);
        if (typeof dirtyForm.reportValidity === 'function' && !dirtyForm.reportValidity()) {
            allowUnload = false;
            return;
        }
        allowUnload = true;
        if (typeof dirtyForm.requestSubmit === 'function') {
            dirtyForm.requestSubmit(saveBtn || undefined);
        } else {
            dirtyForm.submit();
        }
    });

    unsavedDialog?.addEventListener('click', (event) => {
        if (event.target === unsavedDialog) {
            unsavedDialog.close('stay');
        }
    });

    unsavedDialog?.addEventListener('close', () => {
        pendingNavUrl = null;
        pendingDirtyForm = null;
    });

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest('a[href]');
        if (!link) return;
        if (link.target === '_blank' || link.hasAttribute('download') || link.hasAttribute('data-bypass-unsaved')) return;

        const rawHref = (link.getAttribute('href') || '').trim();
        if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('mailto:') || rawHref.startsWith('tel:') || rawHref.startsWith('javascript:')) return;

        let targetUrl;
        try {
            targetUrl = new URL(link.href, window.location.href);
        } catch {
            return;
        }
        // Ignore pure same-page hash changes
        if (targetUrl.origin === window.location.origin && targetUrl.pathname === window.location.pathname && targetUrl.search === window.location.search && targetUrl.hash) {
            return;
        }

        const dirtyForm = getActiveDirtyForm();
        if (!dirtyForm) return;

        event.preventDefault();
        const label = (link.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 48);
        openUnsavedPrompt(targetUrl.href, label, dirtyForm);
    });

    window.addEventListener('beforeunload', (event) => {
        if (allowUnload) return;
        if (!getActiveDirtyForm()) return;
        event.preventDefault();
        event.returnValue = '';
    });
})();

function buildFlashIcon(type) {
    const svgNs = 'http://www.w3.org/2000/svg';
    const wrap = document.createElement('span');
    wrap.className = 'flash-icon';
    wrap.setAttribute('aria-hidden', 'true');
    const svg = document.createElementNS(svgNs, 'svg');
    svg.setAttribute('class', 'icon');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '1.5');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    const circle = document.createElementNS(svgNs, 'circle');
    circle.setAttribute('cx', '12');
    circle.setAttribute('cy', '12');
    circle.setAttribute('r', '9');
    const path = document.createElementNS(svgNs, 'path');
    if (type === 'error') {
        path.setAttribute('d', 'M12 8v4m0 4h.01');
    } else if (type === 'info') {
        path.setAttribute('d', 'M12 16v-4m0-4h.01');
    } else {
        path.setAttribute('d', 'm8.5 12.2 2.4 2.4 4.8-4.8');
    }
    svg.append(circle, path);
    wrap.append(svg);
    return wrap;
}

function showDayonMessage(message, type = 'success') {
    const clean = String(message || '').trim();
    if (!clean) return;
    const kind = type === 'error' ? 'error' : (type === 'info' ? 'info' : 'success');
    const corner = getNotificationCorner();
    const fp = 'text:' + clean.replace(/\s+/g, ' ').toLowerCase();
    corner.querySelectorAll('.toast').forEach((old) => {
        if (noticeFingerprint(old) === fp) old.remove();
    });
    const toast = document.createElement('div');
    toast.className = 'toast flash flash-' + kind;
    toast.setAttribute('role', kind === 'error' ? 'alert' : 'status');
    const text = document.createElement('span');
    text.className = 'flash-message';
    text.textContent = clean;
    toast.append(buildFlashIcon(kind), text);
    mountCornerNotice(toast, NOTICE_LIFETIME_MS);
}

document.addEventListener('submit', async (event) => {
    const form = event.target.closest('form[data-bookmark]');
    if (!form || !window.fetch) return;
    event.preventDefault();
    const button = form.querySelector('button');
    if (button.getAttribute('aria-busy') === 'true') return;
    const card = form.closest('.listing-card, .booking-card');
    card?.querySelector('.bookmark-error')?.remove();
    button.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { Accept: 'application/json' },
        });
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error(data.message);
        button.classList.toggle('is-saved', data.saved);
        button.setAttribute('aria-pressed', String(data.saved));
        const label = button.querySelector('[data-bookmark-label]');
        if (label) label.textContent = data.saved ? 'Bookmarked' : 'Bookmark This Property';
        if (typeof data.count === 'number') {
            document.querySelectorAll('[data-nav-bookmark-count]').forEach((badge) => {
                badge.textContent = String(data.count);
                badge.hidden = data.count === 0;
            });
        }
        showDayonMessage(data.message);
    } catch (error) {
        const feedback = document.createElement('p');
        feedback.setAttribute('role', 'alert');
        feedback.className = 'bookmark-error';
        feedback.textContent = error instanceof SyntaxError
            ? 'Sign in again to update your bookmarked houses.'
            : (error instanceof TypeError ? 'Dayon could not update the bookmark. Try again.' : error.message);
        if (card) {
            card.append(feedback);
        } else {
            form.after(feedback);
        }
    } finally {
        button.removeAttribute('aria-busy');
    }
});

// Optional Antique Permit form helper (moved from inline script for strict script-src 'self' CSP)
const permitTypeSelect = document.querySelector('[data-permit-type]');
if (permitTypeSelect) {
    const customWrap = document.querySelector('[data-custom-permit-wrap]');
    const officeInput = document.querySelector('[data-permit-office]');
    const syncPermitFields = () => {
        const opt = permitTypeSelect.selectedOptions[0];
        if (customWrap) customWrap.hidden = permitTypeSelect.value !== 'other_local_permit';
        if (officeInput && opt?.dataset.office) officeInput.placeholder = opt.dataset.office;
    };
    permitTypeSelect.addEventListener('change', syncPermitFields);
    syncPermitFields();
}

// Duplicate-submission protection for standard POST forms on mobile & slow connections
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;
    if (form.method.toLowerCase() !== 'post' || form.hasAttribute('data-bookmark')) return;
    if (form.dataset.submitting === 'true') {
        event.preventDefault();
        return;
    }
    form.dataset.submitting = 'true';
    window.addEventListener('pageshow', () => { delete form.dataset.submitting; }, { once: true });
});
