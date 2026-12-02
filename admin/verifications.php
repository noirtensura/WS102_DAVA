<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_forms.php';
require_role('admin');

$filterStatus = is_string($_GET['status'] ?? null) && in_array($_GET['status'], ['pending', 'verified', 'rejected'], true) ? $_GET['status'] : '';

$llCounts = ['all' => 0, 'pending' => 0, 'verified' => 0, 'rejected' => 0];
foreach (rows('SELECT verification_status, COUNT(*) AS cnt FROM landlord_profiles GROUP BY verification_status') as $rc) {
    $k = (string) $rc['verification_status'];
    $c = (int) $rc['cnt'];
    $llCounts['all'] += $c;
    if (isset($llCounts[$k])) {
        $llCounts[$k] = $c;
    }
}

$llWhere = $filterStatus !== '' ? 'WHERE lp.verification_status = ?' : '';
$llParams = $filterStatus !== '' ? [$filterStatus] : [];

$accounts = rows(
    "SELECT lp.*, u.email, u.first_name, u.last_name, u.phone_number, u.account_status, u.created_at,
            CONCAT(v.first_name, ' ', v.last_name) AS reviewer,
            (SELECT COUNT(*) FROM properties p WHERE p.landlord_id = lp.landlord_id) AS property_count,
            (SELECT COUNT(*) FROM landlord_permits pm WHERE pm.landlord_id = lp.landlord_id) AS permit_count
     FROM landlord_profiles lp
     JOIN users u ON u.user_id = lp.landlord_id
     LEFT JOIN users v ON v.user_id = lp.verified_by
     {$llWhere}
     ORDER BY FIELD(lp.verification_status, 'pending', 'verified', 'rejected'), u.created_at DESC, lp.landlord_id DESC",
    $llParams
);

$permits = rows("SELECT pm.*, CONCAT(u.first_name, ' ', u.last_name) AS landlord_name, u.email, p.property_name,
        CONCAT(v.first_name, ' ', v.last_name) AS reviewer
    FROM landlord_permits pm
    JOIN users u ON u.user_id = pm.landlord_id
    LEFT JOIN properties p ON p.property_id = pm.property_id
    LEFT JOIN users v ON v.user_id = pm.verified_by
    ORDER BY FIELD(pm.verification_status, 'submitted', 'verified', 'rejected'), pm.created_at DESC, pm.permit_id DESC");

$llTabs = [
    '' => ['All Landlords', $llCounts['all']],
    'pending' => ['Pending', $llCounts['pending']],
    'verified' => ['Approved', $llCounts['verified']],
    'rejected' => ['Rejected', $llCounts['rejected']],
];

$pageTitle = 'Landlords & Optional Antique Permits';
$pageDescription = 'Approve landlord accounts (permits are optional) or reject with a reason emailed directly to the landlord.';
require __DIR__ . '/../includes/portal_header.php';
?>

<section class="panel">
    <div class="panel-head">
        <div>
            <h2>Landlord Accounts</h2>
            <p class="muted">Approve any active landlord account (permits are optional), or reject with a reason emailed directly to their Gmail.</p>
        </div>
    </div>
    <nav class="actions filter-tabs admin-spaced" aria-label="Filter landlords by verification status">
        <?php foreach ($llTabs as $key => [$label, $count]): ?>
            <a class="button small <?= $filterStatus === $key ? '' : 'secondary' ?>" href="<?= e(url('admin/verifications.php' . ($key !== '' ? '?status=' . $key : ''))) ?>"<?= $filterStatus === $key ? ' aria-current="page"' : '' ?>>
                <?= e($label) ?> (<?= $count ?>)
            </a>
        <?php endforeach; ?>
    </nav>
    <?php if ($accounts === []): ?>
        <p class="empty-state">No landlord accounts match this filter.</p>
    <?php else: ?>
        <div class="table-wrap admin-spaced"><table>
            <thead><tr><th scope="col">Landlord</th><th scope="col">Listings &amp; Permits</th><th scope="col">Status</th><th scope="col">Decision</th></tr></thead>
            <tbody>
                <?php foreach ($accounts as $account):
                    $llId = (int) $account['landlord_id'];
                    $llFullName = $account['first_name'] . ' ' . $account['last_name'];
                    $llRecipient = $llFullName . ' (' . $account['email'] . ')';
                    $isSuspended = $account['account_status'] === 'suspended';
                    $isVerified = $account['verification_status'] === 'verified';
                    $isRejected = $account['verification_status'] === 'rejected';
                ?>
                    <tr>
                        <td>
                            <strong><?= e($llFullName) ?></strong>
                            <br><span class="muted"><?= e($account['email']) ?> · <?= e($account['phone_number']) ?></span>
                            <?php if ($isSuspended): ?><br><span class="badge suspended">Account suspended</span><?php endif; ?>
                        </td>
                        <td>
                            <?= (int) $account['property_count'] ?> <?= (int) $account['property_count'] === 1 ? 'listing' : 'listings' ?><br>
                            <span class="muted"><?= (int) $account['permit_count'] ?> optional <?= (int) $account['permit_count'] === 1 ? 'permit' : 'permits' ?> submitted</span>
                            <?php if (!empty($account['government_id_path'])): ?><br><a href="<?= e(media_url($account['government_id_path'])) ?>" target="_blank" rel="noopener">Legacy Gov ID</a><?php endif; ?>
                            <?php if (!empty($account['business_permit_path'])): ?><br><a href="<?= e(media_url($account['business_permit_path'])) ?>" target="_blank" rel="noopener">Legacy Permit</a><?php endif; ?>
                        </td>
                        <td>
                            <span class="badge <?= e($account['verification_status']) ?>"><?= e(admin_status_label($account['verification_status'])) ?></span>
                            <?php if ($account['reviewer']): ?><br><span class="muted"><?= e($account['reviewer']) ?> · <?= e(substr((string) $account['verified_at'], 0, 10)) ?></span><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($isSuspended): ?>
                                <a class="button small secondary" href="<?= e(url('admin/users.php?q=' . rawurlencode($account['email']))) ?>">Manage in Users</a>
                            <?php else: ?>
                                <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="queue-actions">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="operation" value="verification">
                                    <input type="hidden" name="id" value="<?= $llId ?>">
                                    <?php if ($filterStatus !== ''): ?><input type="hidden" name="return_status" value="<?= e($filterStatus) ?>"><?php endif; ?>
                                    <?php if (!$isVerified): ?>
                                        <button type="submit" class="button small approve" name="status" value="verified"
                                            data-confirm="Approve and verify landlord account for <?= e($llFullName) ?>?"
                                            data-confirm-title="Approve landlord?"
                                            data-confirm-label="Approve"
                                            data-confirm-cancel="Cancel"
                                            data-confirm-tone="primary"><?= icon('check') ?> Approve</button>
                                    <?php endif; ?>
                                    <?php if (!$isRejected): ?>
                                        <button type="submit" class="button small reject" name="status" value="rejected"
                                            data-confirm="Enter the reason for rejecting <?= e($llFullName) ?>'s landlord verification."
                                            data-confirm-title="Reject landlord?"
                                            data-confirm-label="Reject &amp; Send Email"
                                            data-confirm-cancel="Cancel"
                                            data-confirm-tone="danger"
                                            data-confirm-require-reason="1"
                                            data-confirm-reason-label="Rejection reason (required)"
                                            data-confirm-recipient="<?= e($llRecipient) ?>">Reject</button>
                                    <?php endif; ?>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</section>

<section class="panel" id="permits-review">
    <div class="panel-head">
        <div>
            <h2>Optional Antique Permits Review</h2>
            <p class="muted">Approve voluntarily uploaded permits to enable public trust badges, or reject with a reason emailed to the landlord.</p>
        </div>
    </div>
    <?php if ($permits === []): ?>
        <p class="empty-state">No optional permits have been submitted yet.</p>
    <?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th scope="col">Permit &amp; Office</th><th scope="col">Landlord &amp; Scope</th><th scope="col">Document</th><th scope="col">Status</th><th scope="col">Decision</th></tr></thead>
            <tbody>
                <?php foreach ($permits as $permit):
                    $pmId = (int) $permit['permit_id'];
                    $pmLabel = permit_label($permit);
                    $pmRecipient = $permit['landlord_name'] . ' (' . $permit['email'] . ')';
                    $pmVerified = $permit['verification_status'] === 'verified';
                    $pmRejected = $permit['verification_status'] === 'rejected';
                ?>
                    <tr>
                        <td>
                            <strong><?= e($pmLabel) ?></strong>
                            <?php if (!empty($permit['permit_number'])): ?><br><small class="muted">#<?= e($permit['permit_number']) ?></small><?php endif; ?>
                            <?php if (!empty($permit['issuing_office'])): ?><br><small class="muted"><?= e($permit['issuing_office']) ?></small><?php endif; ?>
                            <?php if (!empty($permit['expiry_date'])): ?><br><small class="muted">Valid until <?= e(date('M j, Y', strtotime($permit['expiry_date']))) ?></small><?php endif; ?>
                        </td>
                        <td>
                            <strong><?= e($permit['landlord_name']) ?></strong><br>
                            <span class="muted"><?= $permit['property_name'] ? e($permit['property_name']) : 'Account-wide (all properties)' ?></span>
                            <?php if (!empty($permit['notes'])): ?><br><small class="muted"><?= e($permit['notes']) ?></small><?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($permit['document_path'])): ?>
                                <a class="button small secondary" href="<?= e(media_url($permit['document_path'])) ?>" target="_blank" rel="noopener">Open scan <?= icon('external') ?></a>
                            <?php else: ?>
                                <span class="muted">Declared details only</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge <?= e($permit['verification_status'] === 'submitted' ? 'pending' : $permit['verification_status']) ?>"><?= e(admin_status_label($permit['verification_status'])) ?></span>
                            <?php if ($permit['reviewer']): ?><br><small class="muted"><?= e($permit['reviewer']) ?></small><?php endif; ?>
                        </td>
                        <td>
                            <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="queue-actions">
                                <?= csrf_field() ?>
                                <input type="hidden" name="operation" value="permit">
                                <input type="hidden" name="id" value="<?= $pmId ?>">
                                <?php if (!$pmVerified): ?>
                                    <button type="submit" class="button small approve" name="status" value="verified"
                                        data-confirm="Approve <?= e($pmLabel) ?> for <?= e($permit['landlord_name']) ?> and enable its trust badge?"
                                        data-confirm-title="Approve permit?"
                                        data-confirm-label="Approve"
                                        data-confirm-cancel="Cancel"
                                        data-confirm-tone="primary"><?= icon('check') ?> Approve</button>
                                <?php endif; ?>
                                <?php if (!$pmRejected): ?>
                                    <button type="submit" class="button small reject" name="status" value="rejected"
                                        data-confirm="Enter the reason for rejecting <?= e($pmLabel) ?> submitted by <?= e($permit['landlord_name']) ?>."
                                        data-confirm-title="Reject permit?"
                                        data-confirm-label="Reject &amp; Send Email"
                                        data-confirm-cancel="Cancel"
                                        data-confirm-tone="danger"
                                        data-confirm-require-reason="1"
                                        data-confirm-reason-label="Rejection reason (required)"
                                        data-confirm-recipient="<?= e($pmRecipient) ?>">Reject</button>
                                <?php endif; ?>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/portal_footer.php'; ?>
