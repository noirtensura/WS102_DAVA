<?php
declare(strict_types=1);
$activeRole = !empty($portalRole) ? (string) $portalRole : (string) ($user['role_name'] ?? '');
$brandPath = $activeRole !== '' ? (dashboard_path($activeRole) ?: 'index.php') : 'index.php';
$brandHref = url($brandPath);
$brandAria = $activeRole !== '' ? 'Dayon ' . ucfirst($activeRole) . ' home' : 'Dayon home';
?>
<a class="brand" href="<?= e($brandHref) ?>" aria-label="<?= e($brandAria) ?>">
    <img src="<?= e(url('assets/images/logo.svg')) ?>" width="43" height="43" alt="">
    <span>Dayon<?php if (($portalRole ?? '') === 'admin'): ?><small> Admin</small><?php endif; ?></span>
</a>
