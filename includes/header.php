<?php
declare(strict_types=1);
$savedTotal = student_bookmark_count($user);
require __DIR__ . '/document_head.php';
?>
<body class="public-body<?= !empty($isPropertyPage) ? ' detail-page' : '' ?>">
<a class="skip-link" href="#main">Skip to content</a>
<header class="site-header">
    <div class="site-nav">
        <div class="nav-brand">
            <?php require __DIR__ . '/brand.php'; ?>
            <?php if (!empty($isPropertyPage)): ?>
                <a class="nav-back" href="<?= e(url('index.php#listings')) ?>"><?= icon('arrow-left') ?> Back to search</a>
            <?php endif; ?>
        </div>
        <details class="site-menu navigation-disclosure" data-navigation="860" open>
            <summary><?= icon('menu') ?> <span>Menu</span> <?= icon('chevron', 'menu-chevron') ?></summary>
            <nav class="public-nav" aria-label="Main navigation">
                <a href="<?= e(url('index.php#listings')) ?>">Find housing</a>
                <a href="<?= e(url('onboarding.php')) ?>"<?= !empty($onboardingPage) ? ' aria-current="page"' : '' ?>>Getting started</a>
                <a href="<?= e(url(($user['role_name'] ?? '') === 'landlord' ? 'landlord/properties.php' : 'index.php#for-landlords')) ?>">For landlords</a>
                <?php if (($user['role_name'] ?? '') === 'student'): ?>
                    <a class="nav-saved-link" href="<?= e(url('student/bookmarks.php')) ?>">
                        <?= icon('bookmark') ?> Saved <span class="nav-count" data-nav-bookmark-count<?= $savedTotal ? '' : ' hidden' ?>><?= $savedTotal ?></span>
                    </a>
                <?php endif; ?>
            </nav>
        </details>
        <div class="nav-account">
            <?= theme_toggle_button('theme-toggle-nav') ?>
            <?php if ($user): ?>
                <a class="button button-nav" href="<?= e(url(dashboard_path($user['role_name']))) ?>">
                    <?= e(ucfirst($user['role_name'])) ?> Portal <?= icon('arrow') ?>
                </a>
            <?php else: ?>
                <a class="nav-sign-in" href="<?= e(url('login.php')) ?>">Log in</a>
                <a class="button button-nav" href="<?= e(url($publicRegistrationPath ?? 'register.php')) ?>">
                    <span class="nav-register-label">Create account</span><span class="nav-register-short">Sign up</span>
                </a>
            <?php endif; ?>
        </div>
    </div>
</header>
<div class="container"><?php require __DIR__ . '/flash.php'; ?></div>
