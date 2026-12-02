<?php
declare(strict_types=1);
$savedTotal = student_bookmark_count($user);
$listingsHref = ($user['role_name'] ?? '') === 'student' ? 'student/find_housing.php' : 'index.php?browse=all';
$bodyClasses = ['public-body'];
if (!empty($isPropertyPage)) {
    $bodyClasses[] = 'detail-page';
}
if (!empty($isHomeLanding)) {
    $bodyClasses[] = 'home-landing';
}
require __DIR__ . '/document_head.php';
?>
<body class="<?= e(implode(' ', $bodyClasses)) ?>">
<a class="skip-link" href="#main">Skip to content</a>
<header class="site-header">
    <div class="site-nav">
        <div class="nav-brand">
            <?php require __DIR__ . '/brand.php'; ?>
            <?php if (!empty($isPropertyPage)): ?>
                <a class="nav-back" href="<?= e(url($listingsHref)) ?>"><?= icon('arrow-left') ?> Back to search</a>
            <?php endif; ?>
        </div>
        <details class="site-menu navigation-disclosure" data-navigation="860" open>
            <summary><?= icon('menu') ?> <span>Menu</span> <?= icon('chevron', 'menu-chevron') ?></summary>
            <nav class="public-nav" aria-label="Main navigation">
                <a href="<?= e(url('index.php')) ?>" data-nav-section="home"<?= !empty($isHomeLanding) ? ' aria-current="page"' : '' ?>>Home</a>
                <a href="<?= e(url($listingsHref)) ?>" data-nav-section="listings"<?= !empty($isFinderResults) ? ' aria-current="page"' : '' ?>>Listings</a>
                <a href="<?= e(url('index.php#about')) ?>" data-nav-section="about">About</a>
                <a href="<?= e(url('index.php#why-choose-dayon')) ?>" data-nav-section="why-choose-dayon">How It Works</a>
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
                <a class="nav-pill-login" href="<?= e(url('login.php')) ?>">Log In</a>
                <a class="button button-nav" href="<?= e(url($publicRegistrationPath ?? 'register.php')) ?>">
                    <span class="nav-register-label">Sign Up</span><span class="nav-register-short">Join</span>
                </a>
            <?php endif; ?>
        </div>
    </div>
</header>
<?php if (empty($suppressHeaderFlash)): ?><div class="container"><?php require __DIR__ . '/flash.php'; ?></div><?php endif; ?>
