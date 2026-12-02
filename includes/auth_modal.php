<?php
declare(strict_types=1);
if ($user) {
    return;
}
$modalAuthParam = is_string($_GET['auth'] ?? null) ? $_GET['auth'] : '';
$modalOpen = in_array($modalAuthParam, ['login', 'register'], true);
$modalAdminMode = $modalAuthParam === 'login' && (($_GET['portal'] ?? '') === 'admin');
$modalRole = ($_GET['role'] ?? '') === 'landlord' ? 'landlord' : 'student';
$modalNext = $modalAdminMode ? '' : post_login_path(is_string($_GET['next'] ?? null) ? $_GET['next'] : '');
$modalOld = $_SESSION['register_values'] ?? [];
unset($_SESSION['register_values']);
?>
<dialog
    class="auth-modal<?= $modalAuthParam === 'register' ? ' is-register' : '' ?>"
    id="auth-modal"
    data-auth-modal
    data-initial-mode="<?= e($modalOpen ? $modalAuthParam : '') ?>"
    data-initial-role="<?= e($modalRole) ?>"
    data-initial-admin="<?= $modalAdminMode ? '1' : '0' ?>"
    data-initial-next="<?= e($modalNext) ?>"
    aria-labelledby="auth-modal-title"
>
    <div class="auth-modal-surface">
        <div class="auth-modal-header">
            <div class="auth-modal-brand">
                <img src="<?= e(url('assets/images/logo.svg')) ?>" width="28" height="28" alt="">
                <span>Dayon</span>
            </div>
            <div class="auth-modal-tabs" role="tablist" aria-label="Account access" data-auth-tabs<?= $modalAdminMode ? ' hidden' : '' ?>>
                <button type="button" role="tab" class="auth-modal-tab<?= $modalAuthParam !== 'register' ? ' is-active' : '' ?>" data-auth-tab="login" aria-selected="<?= $modalAuthParam !== 'register' ? 'true' : 'false' ?>">Log in</button>
                <button type="button" role="tab" class="auth-modal-tab<?= $modalAuthParam === 'register' ? ' is-active' : '' ?>" data-auth-tab="register" aria-selected="<?= $modalAuthParam === 'register' ? 'true' : 'false' ?>">Create account</button>
            </div>
            <button type="button" class="auth-modal-close" data-auth-close aria-label="Close account window"><?= icon('close') ?></button>
        </div>

        <?php if ($modalOpen): ?>
            <div class="auth-modal-flash"><?php require __DIR__ . '/flash.php'; ?></div>
        <?php endif; ?>

        <section class="auth-modal-panel" data-auth-panel="login"<?= $modalAuthParam === 'register' ? ' hidden' : '' ?>>
            <h2 id="auth-modal-title" data-login-heading><?= e($modalAdminMode ? 'Sign in to the admin portal' : 'Sign in to Dayon') ?></h2>
            <p class="account-intro" data-login-intro><?= $modalAdminMode ? 'Manage landlords, listings, optional permits, and reports.' : 'Students, tenants, and landlords can sign in here.' ?></p>
            <form method="post" action="<?= e(url('actions/auth_login.php')) ?>" class="account-form" data-login-form data-modal-login-form>
                <?= csrf_field() ?>
                <input type="hidden" name="auth_modal" value="1">
                <input type="hidden" name="next" value="<?= e($modalNext) ?>" data-auth-next>
                <input type="hidden" name="portal" value="<?= $modalAdminMode ? 'admin' : '' ?>" data-auth-portal<?= $modalAdminMode ? '' : ' disabled' ?>>
                <label>Email address<input name="email" type="email" maxlength="150" autocomplete="username" required placeholder="you@example.com"></label>
                <div class="password-field">
                    <label for="modal-login-password">Password</label>
                    <input id="modal-login-password" name="password" type="password" autocomplete="current-password" required placeholder="Enter your password">
                    <button type="button" class="password-toggle" aria-label="Show password" aria-controls="modal-login-password" aria-pressed="false" data-password-toggle hidden>
                        <span data-password-hidden><?= icon('eye-off') ?></span><span data-password-visible hidden><?= icon('eye') ?></span>
                    </button>
                </div>
                <div class="login-options">
                    <label class="check-label" data-remember-option hidden><input type="checkbox" name="remember_email"> Remember email</label>
                </div>
                <button class="button wide" type="submit">Log in</button>
            </form>
            <div class="auth-modal-foot">
                <p class="account-switch" data-login-register-switch<?= $modalAdminMode ? ' hidden' : '' ?>>New to Dayon? <button type="button" class="text-link-btn" data-auth-switch="register">Create an account</button></p>
                <button type="button" class="auth-portal-toggle" data-auth-toggle-admin>
                    <span data-admin-toggle-label><?= $modalAdminMode ? 'Student and landlord sign-in' : 'Admin sign-in' ?></span> <?= icon('arrow') ?>
                </button>
            </div>
        </section>

        <section class="auth-modal-panel" data-auth-panel="register"<?= $modalAuthParam === 'register' ? '' : ' hidden' ?>>
            <h2 data-register-heading>Create your Dayon account</h2>
            <p class="account-intro" data-register-intro><?= $modalRole === 'landlord'
                ? 'Set up your boarding house or apartment, room vacancies, and photos across ' . e(DAYON_PROVINCE) . '.'
                : 'Bookmark boarding houses &amp; apartments, compare options, and request rooms across ' . e(DAYON_PROVINCE) . '.' ?></p>
            <div class="role-tabs" role="group" aria-label="Choose account type">
                <button type="button" class="role-tab-btn<?= $modalRole === 'student' ? ' is-active' : '' ?>" data-register-role="student" aria-pressed="<?= $modalRole === 'student' ? 'true' : 'false' ?>">
                    <strong>Student or tenant <span class="role-check" aria-hidden="true"<?= $modalRole === 'student' ? '' : ' hidden' ?>><?= icon('check') ?></span></strong>
                    <small>Save listings and request rooms</small>
                </button>
                <button type="button" class="role-tab-btn<?= $modalRole === 'landlord' ? ' is-active' : '' ?>" data-register-role="landlord" aria-pressed="<?= $modalRole === 'landlord' ? 'true' : 'false' ?>">
                    <strong>Landlord or owner <span class="role-check" aria-hidden="true"<?= $modalRole === 'landlord' ? '' : ' hidden' ?>><?= icon('check') ?></span></strong>
                    <small>Post boarding houses and apartments</small>
                </button>
            </div>
            <form method="post" action="<?= e(url('actions/auth_register.php')) ?>" class="account-form" data-modal-register-form>
                <?= csrf_field() ?>
                <input type="hidden" name="auth_modal" value="1">
                <input type="hidden" name="role" value="<?= e($modalRole) ?>" data-register-role-input>
                <input type="hidden" name="next" value="<?= e($modalNext) ?>" data-auth-next>
                <div class="account-field-grid">
                    <label>First name<input name="first_name" value="<?= e($modalOld['first_name'] ?? '') ?>" maxlength="80" autocomplete="given-name" required></label>
                    <label>Last name<input name="last_name" value="<?= e($modalOld['last_name'] ?? '') ?>" maxlength="80" autocomplete="family-name" required></label>
                    <label class="mobile-span-2">Email address<input name="email" value="<?= e($modalOld['email'] ?? '') ?>" type="email" maxlength="150" autocomplete="email" required></label>
                    <label class="mobile-span-2">Mobile number<input name="phone_number" value="<?= e($modalOld['phone_number'] ?? '') ?>" type="tel" maxlength="20" autocomplete="tel" placeholder="09XX XXX XXXX" required></label>
                    <div class="student-meta-row" data-student-fields<?= $modalRole === 'student' ? '' : ' hidden' ?>>
                        <label>Student ID<input name="school_id_number" value="<?= e($modalOld['school_id_number'] ?? '') ?>" maxlength="50"<?= $modalRole === 'student' ? ' required' : ' disabled' ?>></label>
                        <label>Year level
                            <select name="year_level"<?= $modalRole === 'student' ? ' required' : ' disabled' ?>>
                                <option value="">Select year</option>
                                <?php for ($year = 1; $year <= 6; $year++): ?>
                                    <option value="<?= $year ?>"<?= (int) ($modalOld['year_level'] ?? 0) === $year ? ' selected' : '' ?>>Year <?= $year ?></option>
                                <?php endfor; ?>
                            </select>
                        </label>
                        <label>Course or program<input name="course_program" value="<?= e($modalOld['course_program'] ?? '') ?>" maxlength="120" placeholder="e.g. BS Information Technology"<?= $modalRole === 'student' ? ' required' : ' disabled' ?>></label>
                    </div>
                    <?php foreach (['password' => 'Password', 'confirmation' => 'Confirm password'] as $field => $label): ?>
                        <div class="password-field mobile-span-2">
                            <label for="modal-register-<?= e($field) ?>"><?= e($label) ?></label>
                            <input id="modal-register-<?= e($field) ?>" name="<?= e($field) ?>" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
                            <button type="button" class="password-toggle" aria-label="Show password" aria-controls="modal-register-<?= e($field) ?>" aria-pressed="false" data-password-toggle hidden>
                                <span data-password-hidden><?= icon('eye-off') ?></span><span data-password-visible hidden><?= icon('eye') ?></span>
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
                <small class="muted" data-register-hint>Use at least 8 characters.<?= $modalRole === 'landlord' ? ' You can immediately add your boarding house or apartment after signing up.' : '' ?></small>
                <button class="button wide" type="submit" data-register-submit>Create <?= e($modalRole === 'landlord' ? 'landlord' : 'student') ?> account</button>
            </form>
            <p class="account-switch">Already have an account? <button type="button" class="text-link-btn" data-auth-switch="login">Log in</button></p>
        </section>
    </div>
</dialog>
