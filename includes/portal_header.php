<?php
declare(strict_types=1);
$portalRole = $user['role_name'];
$navBadges = [];
if ($portalRole === 'admin') {
    $navBadges['admin/verifications.php'] = (int) scalar("SELECT (SELECT COUNT(*) FROM landlord_profiles WHERE verification_status = 'pending') + (SELECT COUNT(*) FROM landlord_permits WHERE verification_status = 'submitted')");
    $navBadges['admin/properties.php'] = (int) scalar("SELECT COUNT(*) FROM properties WHERE approval_status = 'pending'");
    $navBadges['admin/reports.php'] = (int) scalar("SELECT COUNT(*) FROM reports WHERE status IN ('open', 'reviewed')");
    $reviewCount = $navBadges['admin/verifications.php'] + $navBadges['admin/properties.php'];
} elseif ($portalRole === 'landlord') {
    $navBadges['landlord/reservations.php'] = (int) scalar("SELECT COUNT(*) FROM reservations q JOIN rooms r ON r.room_id = q.room_id JOIN properties p ON p.property_id = r.property_id WHERE p.landlord_id = ? AND q.status = 'pending'", [$user['user_id']]);
    $navBadges['landlord/maintenance.php'] = (int) scalar("SELECT COUNT(*) FROM maintenance_requests t JOIN leases l ON l.lease_id = t.lease_id JOIN rooms r ON r.room_id = l.room_id JOIN properties p ON p.property_id = r.property_id WHERE p.landlord_id = ? AND t.ticket_status IN ('open', 'in_progress')", [$user['user_id']]);
} elseif ($portalRole === 'student') {
    $navBadges['student/bookmarks.php'] = student_bookmark_count($user);
}

$portalLease = $portalRole === 'student' ? ($lease ?? active_lease((int) $user['user_id'])) : null;
$menuGroups = [
    'student' => $portalLease
        ? [
            'My stay' => [
                ['student/dashboard.php', 'Overview', 'home'],
                ['student/billing.php', 'Rent & receipts', 'wallet'],
                ['student/maintenance.php', 'Maintenance', 'tool'],
            ],
            'Account' => [
                ['student/profile.php', 'My profile', 'user'],
            ],
        ]
        : [
            'Discover' => [
                ['student/dashboard.php', 'Overview', 'home'],
                ['student/find_housing.php', 'Find housing', 'search'],
                ['student/bookmarks.php', 'Saved housing', 'bookmark'],
                ['student/reservations.php', 'My requests', 'calendar'],
            ],
            'Account' => [
                ['student/profile.php', 'My profile', 'user'],
            ],
        ],
    'landlord' => [
        'Workspace' => [
            ['landlord/dashboard.php', 'Dashboard', 'grid'],
            ['landlord/properties.php', 'My property & rooms', 'building'],
            ['landlord/rooms.php', 'Room vacancies & photos', 'bed'],
        ],
        'Tenants & billing' => [
            ['landlord/reservations.php', 'Visit & bed requests', 'calendar'],
            ['landlord/leases.php', 'Tenant leases', 'users'],
            ['landlord/billing.php', 'Billing & utilities', 'wallet'],
            ['landlord/maintenance.php', 'Maintenance & notices', 'tool'],
        ],
        'Trust & guide' => [
            ['landlord/verification.php', 'Permits & trust', 'shield'],
            ['landlord/onboarding.php', 'Upload & app guide', 'book'],
        ],
        'Account' => [
            ['landlord/profile.php', 'My account', 'user'],
        ],
    ],
    'admin' => [
        'Moderation' => [
            ['admin/dashboard.php', 'Platform overview', 'grid'],
            ['admin/verifications.php', 'Landlords & permits', 'shield'],
            ['admin/properties.php', 'Property approvals', 'building'],
            ['admin/reports.php', 'Flagged reports', 'report'],
        ],
        'Directory' => [
            ['admin/users.php', 'User accounts', 'users'],
            ['admin/operations.php', 'Housing operations', 'bed'],
            ['admin/audit_logs.php', 'Audit logs', 'file'],
        ],
    ],
];
$portalRoute = $portalActiveRoute ?? ($portalRole . '/' . basename($_SERVER['SCRIPT_NAME']));
$portalGroups = $menuGroups[$portalRole] ?? [];
require __DIR__ . '/document_head.php';
?>
<body class="portal-body portal-<?= e($portalRole) ?>">
<a class="skip-link" href="#main">Skip to content</a>
<div class="portal-layout">
    <aside class="portal-sidebar" aria-label="<?= e(ucfirst($portalRole)) ?> workspace">
        <div class="portal-brand"><?php require __DIR__ . '/brand.php'; ?></div>
        <details class="portal-navigation navigation-disclosure" data-navigation="860" open>
            <summary><?= icon('menu') ?> <span>Menu</span> <?= icon('chevron', 'menu-chevron') ?></summary>
            <div class="portal-navigation-content">
                <nav class="portal-menu" aria-label="Workspace pages">
                    <?php foreach ($portalGroups as $groupName => $groupLinks): ?>
                        <span class="portal-nav-group-label"><?= e($groupName) ?></span>
                        <?php foreach ($groupLinks as [$route, $label, $glyph]):
                            $count = $navBadges[$route] ?? 0;
                        ?>
                            <a href="<?= e(url($route)) ?>"<?= $portalRoute === $route ? ' aria-current="page"' : '' ?>><?= icon($glyph) ?><span><?= e($label) ?></span>
                                <?php if ($route === 'student/bookmarks.php'): ?>
                                    <span class="menu-count" data-nav-bookmark-count<?= $count > 0 ? '' : ' hidden' ?>><?= $count ?></span>
                                <?php elseif ($count > 0): ?>
                                    <span class="menu-count"><?= $count ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </nav>
                <div class="portal-sidebar-bottom">
                    <?= theme_toggle_button('theme-toggle-portal', 'Dark mode', 'Light mode') ?>
                    <div class="portal-identity">
                        <span class="avatar" aria-hidden="true"><?= e(user_initials($user)) ?></span>
                        <div><strong><?= e($user['full_name']) ?></strong><span><?= e(ucfirst($portalRole)) ?> workspace</span></div>
                    </div>
                    <form method="post" action="<?= e(url('actions/auth_logout.php')) ?>" class="portal-logout">
                        <?= csrf_field() ?>
                        <button type="submit"
                            data-confirm="Are you sure you want to sign out of your <?= e(ucfirst($portalRole)) ?> workspace?"
                            data-confirm-title="Sign out of Dayon?"
                            data-confirm-label="Sign out"
                            data-confirm-cancel="Stay signed in"
                            data-confirm-tone="danger"><?= icon('logout') ?> Sign out</button>
                    </form>
                </div>
            </div>
        </details>
    </aside>
    <main id="main" class="portal-main">
        <?php require __DIR__ . '/flash.php'; ?>
        <?php if (empty($hidePortalHeading)): ?>
        <header class="portal-page-heading<?= !empty($pageHeaderClass) ? ' ' . e($pageHeaderClass) : '' ?>">
            <div>
                <h1><?= e($pageTitle) ?></h1>
                <?php if (!empty($pageDescription)): ?><p><?= e($pageDescription) ?></p><?php endif; ?>
            </div>
            <?php if (isset($pageActions)): ?><div class="portal-page-actions"><?php $pageActions(); ?></div><?php endif; ?>
        </header>
        <?php endif; ?>
