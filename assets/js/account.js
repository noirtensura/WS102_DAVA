'use strict';

document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const input = document.getElementById(button.getAttribute('aria-controls'));
    if (!input) return;
    button.hidden = false;
    button.addEventListener('click', () => {
        const reveal = input.type === 'password';
        input.type = reveal ? 'text' : 'password';
        button.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
        button.setAttribute('aria-pressed', String(reveal));
        button.querySelector('[data-password-hidden]').hidden = reveal;
        button.querySelector('[data-password-visible]').hidden = !reveal;
    });
});

document.querySelectorAll('[data-login-form]').forEach((loginForm) => {
    const email = loginForm.elements.namedItem('email');
    const remember = loginForm.elements.namedItem('remember_email');
    const rememberWrap = loginForm.querySelector('[data-remember-option]');
    const getStorageKey = () => {
        const portalInput = loginForm.querySelector('input[name="portal"]');
        const isAdmin = Boolean(portalInput && !portalInput.disabled && portalInput.value === 'admin');
        return 'dayon:' + new URL('.', loginForm.action).pathname + ':remembered-email:' + (isAdmin ? 'admin' : 'public');
    };

    const syncRemembered = () => {
        try {
            const storedEmail = localStorage.getItem(getStorageKey());
            if (storedEmail && email && !email.value) {
                email.value = storedEmail;
                if (remember) remember.checked = true;
            }
            if (rememberWrap) rememberWrap.hidden = false;
        } catch {
            // Login is independent of optional email storage.
        }
    };

    syncRemembered();
    loginForm.addEventListener('dayon:sync-remember', syncRemembered);

    try {
        remember?.addEventListener('change', () => {
            if (!remember.checked) localStorage.removeItem(getStorageKey());
        });
        loginForm.addEventListener('submit', () => {
            if (remember?.checked && email) localStorage.setItem(getStorageKey(), email.value.trim());
        });
    } catch {
        // Optional email storage unavailable.
    }
});

// Pop-up Log In / Create Account Modal Controller on index.php
const authModal = document.querySelector('[data-auth-modal]');
if (authModal && typeof authModal.showModal === 'function') {
    const loginPanel = authModal.querySelector('[data-auth-panel="login"]');
    const registerPanel = authModal.querySelector('[data-auth-panel="register"]');
    const tabsWrap = authModal.querySelector('[data-auth-tabs]');
    const tabButtons = authModal.querySelectorAll('[data-auth-tab]');
    const loginHeading = authModal.querySelector('[data-login-heading]');
    const loginIntro = authModal.querySelector('[data-login-intro]');
    const loginForm = authModal.querySelector('[data-modal-login-form]');
    const portalInput = authModal.querySelector('[data-auth-portal]');
    const loginRegSwitch = authModal.querySelector('[data-login-register-switch]');
    const adminToggleLabel = authModal.querySelector('[data-admin-toggle-label]');
    const nextInputs = authModal.querySelectorAll('[data-auth-next]');

    const roleButtons = authModal.querySelectorAll('[data-register-role]');
    const roleInput = authModal.querySelector('[data-register-role-input]');
    const studentFields = authModal.querySelector('[data-student-fields]');
    const registerIntro = authModal.querySelector('[data-register-intro]');
    const registerHint = authModal.querySelector('[data-register-hint]');
    const registerSubmit = authModal.querySelector('[data-register-submit]');

    let modalMode = 'login';
    let modalAdmin = false;
    let modalRole = 'student';

    function setNextUrl(nextVal) {
        const clean = modalAdmin ? '' : (nextVal || '');
        nextInputs.forEach((input) => {
            input.value = clean;
        });
    }

    function applyRegisterRole(role) {
        modalRole = role === 'landlord' ? 'landlord' : 'student';
        if (roleInput) roleInput.value = modalRole;
        roleButtons.forEach((btn) => {
            const active = btn.dataset.registerRole === modalRole;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', String(active));
            const check = btn.querySelector('.role-check');
            if (check) check.hidden = !active;
        });
        if (studentFields) {
            const isStudent = modalRole === 'student';
            studentFields.hidden = !isStudent;
            studentFields.querySelectorAll('input, select').forEach((ctrl) => {
                ctrl.disabled = !isStudent;
                ctrl.required = isStudent;
            });
        }
        if (registerIntro) {
            registerIntro.textContent = modalRole === 'landlord'
                ? 'Set up your boarding house or apartment, room vacancies, and photos across Antique.'
                : 'Bookmark boarding houses & apartments, compare options, and request rooms across Antique.';
        }
        if (registerHint) {
            registerHint.textContent = modalRole === 'landlord'
                ? 'Use at least 8 characters. You can immediately add your boarding house or apartment after signing up.'
                : 'Use at least 8 characters.';
        }
        if (registerSubmit) {
            registerSubmit.textContent = modalRole === 'landlord' ? 'Create landlord account' : 'Create student account';
        }
    }

    function applyModalState({ mode = 'login', admin = false, role = modalRole, next = null } = {}) {
        modalAdmin = Boolean(admin) && mode === 'login';
        modalMode = modalAdmin ? 'login' : (mode === 'register' ? 'register' : 'login');

        authModal.classList.toggle('is-register', modalMode === 'register');
        if (loginPanel) loginPanel.hidden = modalMode !== 'login';
        if (registerPanel) registerPanel.hidden = modalMode !== 'register';
        if (tabsWrap) tabsWrap.hidden = modalAdmin;

        tabButtons.forEach((btn) => {
            const active = btn.dataset.authTab === modalMode;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-selected', String(active));
        });

        if (portalInput) {
            portalInput.disabled = !modalAdmin;
            portalInput.value = modalAdmin ? 'admin' : '';
        }
        if (loginHeading) {
            loginHeading.textContent = modalAdmin ? 'Sign in to the admin portal' : 'Sign in to Dayon';
        }
        if (loginIntro) {
            loginIntro.textContent = modalAdmin
                ? 'Manage landlords, listings, optional permits, and reports.'
                : 'Students, tenants, and landlords can sign in here.';
        }
        if (loginRegSwitch) loginRegSwitch.hidden = modalAdmin;
        if (adminToggleLabel) {
            adminToggleLabel.textContent = modalAdmin ? 'Student and landlord sign-in' : 'Admin sign-in';
        }

        applyRegisterRole(role);
        if (next !== null) setNextUrl(next);
        loginForm?.dispatchEvent(new Event('dayon:sync-remember'));
    }

    function openAuthModal(opts = {}) {
        applyModalState(opts);
        if (!authModal.open) {
            authModal.showModal();
        }
        const activePanel = modalMode === 'register' ? registerPanel : loginPanel;
        const firstInput = activePanel?.querySelector('input:not([type="hidden"]):not([disabled])');
        firstInput?.focus({ preventScroll: true });
    }

    tabButtons.forEach((btn) => {
        btn.addEventListener('click', () => openAuthModal({ mode: btn.dataset.authTab, admin: false }));
    });
    authModal.querySelectorAll('[data-auth-switch]').forEach((btn) => {
        btn.addEventListener('click', () => openAuthModal({ mode: btn.dataset.authSwitch, admin: false }));
    });
    roleButtons.forEach((btn) => {
        btn.addEventListener('click', () => applyRegisterRole(btn.dataset.registerRole));
    });
    authModal.querySelector('[data-auth-toggle-admin]')?.addEventListener('click', () => {
        openAuthModal({ mode: 'login', admin: !modalAdmin, next: modalAdmin ? '' : '' });
    });
    authModal.querySelector('[data-auth-close]')?.addEventListener('click', () => authModal.close());
    authModal.addEventListener('click', (event) => {
        if (event.target === authModal) authModal.close();
    });

    // Intercept login.php and register.php links on index.php so they open in the pop-up modal
    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest('a[href]');
        if (!link || link.target === '_blank' || link.closest('[data-auth-modal]')) return;
        let parsed;
        try {
            parsed = new URL(link.href, location.href);
        } catch {
            return;
        }
        if (parsed.origin !== location.origin) return;
        const isLoginLink = /\/login\.php$/i.test(parsed.pathname);
        const isRegisterLink = /\/register\.php$/i.test(parsed.pathname);
        if (!isLoginLink && !isRegisterLink) return;

        event.preventDefault();
        const isAdmin = isLoginLink && parsed.searchParams.get('portal') === 'admin';
        const role = parsed.searchParams.get('role') === 'landlord' ? 'landlord' : 'student';
        const next = parsed.searchParams.get('next') || '';
        openAuthModal({
            mode: isRegisterLink ? 'register' : 'login',
            admin: isAdmin,
            role,
            next,
        });
    });

    // Auto-open modal after a validation error redirect (?auth=login or ?auth=register)
    const initialMode = authModal.dataset.initialMode;
    if (initialMode === 'login' || initialMode === 'register') {
        openAuthModal({
            mode: initialMode,
            admin: authModal.dataset.initialAdmin === '1',
            role: authModal.dataset.initialRole || 'student',
            next: authModal.dataset.initialNext || '',
        });
        try {
            const cleaned = new URL(location.href);
            ['auth', 'portal', 'role', 'next'].forEach((k) => cleaned.searchParams.delete(k));
            history.replaceState(null, '', cleaned);
        } catch {
            // Ignore history cleanup failure.
        }
    }
}
