<?php
declare(strict_types=1);

require_once __DIR__ . '/_support.php';

$landlordId = landlord_page();
$profile = row('SELECT verification_status, verified_at FROM landlord_profiles WHERE landlord_id = ?', [$landlordId]);
$status = (string) ($profile['verification_status'] ?? 'pending');
$propertyCount = (int) scalar('SELECT COUNT(*) FROM properties WHERE landlord_id = ?', [$landlordId]);
$roomCount = (int) scalar(
    'SELECT COUNT(*) FROM rooms r JOIN properties p ON p.property_id = r.property_id WHERE p.landlord_id = ?',
    [$landlordId]
);
$activeTenantCount = (int) scalar(
    "SELECT COUNT(*) FROM leases l JOIN rooms r ON r.room_id = l.room_id JOIN properties p ON p.property_id = r.property_id WHERE p.landlord_id = ? AND l.lease_status = 'active'",
    [$landlordId]
);

$pageTitle = 'My account';
$pageDescription = 'Manage your landlord contact details, review account status, or permanently delete your account.';
require __DIR__ . '/../includes/portal_header.php';
?>

<div class="grid-2">
    <section class="panel" aria-labelledby="landlord-account-heading">
        <div class="panel-head">
            <h2 id="landlord-account-heading">Landlord information</h2>
            <?= landlord_badge($status) ?>
        </div>
        <form method="post" action="<?= e(url('actions/landlord_profile.php')) ?>">
            <?= csrf_field() ?>
            <div class="form-grid">
                <label class="form-field">Full name<input type="text" value="<?= e($user['full_name']) ?>" readonly></label>
                <label class="form-field">Account email<input type="email" value="<?= e($user['email']) ?>" readonly></label>
                <label class="form-field">Phone number<input type="tel" name="phone_number" value="<?= e($user['phone_number']) ?>" maxlength="20" autocomplete="tel" required></label>
            </div>
            <div class="actions"><button class="button" type="submit">Save contact number</button></div>
        </form>
    </section>

    <section class="panel" aria-labelledby="landlord-account-summary-heading">
        <div class="panel-head">
            <h2 id="landlord-account-summary-heading">Account overview</h2>
            <a class="button secondary small" href="<?= e(url('landlord/verification.php')) ?>"><?= icon('shield') ?> Permits &amp; trust</a>
        </div>
        <dl class="account-overview-stats">
            <div><dt>Properties listed</dt><dd><?= $propertyCount ?></dd></div>
            <div><dt>Rooms configured</dt><dd><?= $roomCount ?></dd></div>
            <div><dt>Active tenant leases</dt><dd><?= $activeTenantCount ?></dd></div>
        </dl>
        <p class="muted">
            <?php if ($status === 'verified'): ?>
                Your landlord account is verified<?= !empty($profile['verified_at']) ? ' (verified ' . e(date('M j, Y', strtotime((string) $profile['verified_at']))) . ')' : '' ?>.
            <?php elseif ($status === 'rejected'): ?>
                Your landlord verification needs review. Visit <a href="<?= e(url('landlord/verification.php')) ?>">Permits &amp; trust</a> to see reviewer notes and request a fresh review.
            <?php else: ?>
                Your landlord account is pending administrator verification.
            <?php endif; ?>
        </p>
    </section>
</div>

<?php require __DIR__ . '/../includes/account_deletion_section.php'; ?>

<?php require __DIR__ . '/../includes/portal_footer.php'; ?>
