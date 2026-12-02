<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_forms.php';
require_role('admin');

$filterStatus = is_string($_GET['status'] ?? null) && in_array($_GET['status'], ['pending', 'approved', 'rejected'], true) ? $_GET['status'] : '';
$search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 150) : '';

$statusCounts = ['all' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
foreach (rows('SELECT approval_status, COUNT(*) AS cnt FROM properties GROUP BY approval_status') as $rowCount) {
    $k = (string) $rowCount['approval_status'];
    $c = (int) $rowCount['cnt'];
    $statusCounts['all'] += $c;
    if ($k === 'pending' || $k === 'revision_requested') {
        $statusCounts['pending'] += $c;
    } elseif (isset($statusCounts[$k])) {
        $statusCounts[$k] += $c;
    }
}

$clauses = [];
$params = [];
if ($filterStatus === 'pending') {
    $clauses[] = "p.approval_status IN ('pending', 'revision_requested')";
} elseif ($filterStatus !== '') {
    $clauses[] = 'p.approval_status = ?';
    $params[] = $filterStatus;
}
if ($search !== '') {
    $like = '%' . $search . '%';
    $clauses[] = "(p.property_name LIKE ? OR CONCAT(u.first_name, ' ', u.last_name) LIKE ? OR u.email LIKE ? OR b.barangay_name LIKE ? OR m.municipality_name LIKE ?)";
    array_push($params, $like, $like, $like, $like, $like);
}
$where = $clauses ? ('WHERE ' . implode(' AND ', $clauses)) : '';

$properties = rows(
    "SELECT p.*, b.barangay_name, m.municipality_name, lp.verification_status,
            u.account_status, u.email AS owner_email, CONCAT(u.first_name, ' ', u.last_name) AS owner, u.phone_number AS owner_phone,
            (SELECT COUNT(*) FROM rooms r WHERE r.property_id = p.property_id AND r.is_active = 1) AS active_rooms,
            (SELECT COUNT(*) FROM property_images i WHERE i.property_id = p.property_id) AS photo_count,
            (SELECT COUNT(*) FROM landlord_permits pm WHERE pm.landlord_id = p.landlord_id AND (pm.property_id = p.property_id OR pm.property_id IS NULL) AND pm.verification_status = 'verified') AS verified_permits,
            (SELECT image_path FROM property_images i WHERE i.property_id = p.property_id ORDER BY is_primary DESC, image_id LIMIT 1) AS image_path
     FROM properties p
     JOIN barangays b ON b.barangay_id = p.barangay_id
     JOIN municipalities m ON m.municipality_id = b.municipality_id
     JOIN landlord_profiles lp ON lp.landlord_id = p.landlord_id
     JOIN users u ON u.user_id = p.landlord_id
     {$where}
     ORDER BY FIELD(p.approval_status, 'pending', 'revision_requested', 'approved', 'rejected'), p.is_featured DESC, p.updated_at DESC, p.property_id DESC",
    $params
);

$filterTabs = [
    '' => ['All Listings', $statusCounts['all']],
    'pending' => ['Pending Review', $statusCounts['pending']],
    'approved' => ['Approved', $statusCounts['approved']],
    'rejected' => ['Rejected', $statusCounts['rejected']],
];

$pageTitle = 'Property Approvals';
$pageDescription = 'Inspect boarding houses & apartments, approve listings for students, or reject with a reason emailed to the landlord.';
require __DIR__ . '/../includes/portal_header.php';
?>

<section class="panel">
    <nav class="actions filter-tabs" aria-label="Filter listings by approval status">
        <?php foreach ($filterTabs as $key => [$label, $count]):
            $tabParams = array_filter(['status' => $key, 'q' => $search], static fn ($v) => $v !== '');
            $tabUrl = 'admin/properties.php' . ($tabParams ? '?' . http_build_query($tabParams) : '');
        ?>
            <a class="button small <?= $filterStatus === $key ? '' : 'secondary' ?>" href="<?= e(url($tabUrl)) ?>"<?= $filterStatus === $key ? ' aria-current="page"' : '' ?>>
                <?= e($label) ?> (<?= $count ?>)
            </a>
        <?php endforeach; ?>
    </nav>

    <form method="get" action="<?= e(url('admin/properties.php')) ?>" class="form-toolbar admin-toolbar">
        <?php if ($filterStatus !== ''): ?><input type="hidden" name="status" value="<?= e($filterStatus) ?>"><?php endif; ?>
        <label class="form-field">Search property, owner, or location
            <input type="search" name="q" value="<?= e($search) ?>" maxlength="150" placeholder="Property name, owner, barangay, or town...">
        </label>
        <button type="submit" class="button secondary"><?= icon('search') ?> Filter</button>
        <?php if ($search !== '' || $filterStatus !== ''): ?><a class="button secondary" href="<?= e(url('admin/properties.php')) ?>">Clear</a><?php endif; ?>
    </form>
</section>

<?php if ($properties === []): ?><div class="panel empty-state">No listings match this filter.</div><?php endif; ?>
<?php foreach ($properties as $property): ?>
    <?php
    $propId = (int) $property['property_id'];
    $ownerSuspended = $property['account_status'] === 'suspended';
    $ownerVerified = $property['verification_status'] === 'verified';
    $isApproved = $property['approval_status'] === 'approved';
    $isRejected = $property['approval_status'] === 'rejected';
    $approveValue = $ownerVerified ? 'approved' : 'approve_and_verify';
    $ownerRecipient = $property['owner'] . ' (' . $property['owner_email'] . ')';
    ?>
    <article class="panel" id="listing-review-<?= $propId ?>">
        <div class="review-layout">
            <div class="record-summary">
                <div class="actions">
                    <span class="badge <?= e($property['approval_status']) ?>"><?= e(admin_status_label($property['approval_status'])) ?></span>
                    <span class="badge"><?= e(property_type_label($property['property_type'] ?? 'boarding_house')) ?></span>
                    <?php if (!empty($property['is_featured'])): ?><span class="badge verified"><?= icon('star') ?> Featured</span><?php endif; ?>
                    <?php if ((int) $property['verified_permits'] > 0): ?><span class="badge verified"><?= icon('shield') ?> <?= (int) $property['verified_permits'] ?> Verified Permits</span><?php endif; ?>
                </div>
                <h2><?= e($property['property_name']) ?></h2>
                <p class="muted"><?= e(($property['street_address'] ? $property['street_address'] . ', ' : '') . $property['barangay_name'] . ', ' . $property['municipality_name']) ?></p>
                <?php if (!empty($property['image_path'])): ?><img class="record-cover" src="<?= e(media_url($property['image_path'])) ?>" alt="" loading="lazy"><?php endif; ?>
                <?php if (!empty($property['description'])): ?><p><?= nl2br(e($property['description'])) ?></p><?php endif; ?>
                <p class="muted">
                    Owner: <strong><?= e($property['owner']) ?></strong> (<?= e($property['owner_email']) ?> · <?= e($property['owner_phone']) ?> · <?= e(ucfirst($property['verification_status'])) ?>) ·
                    <?= (int) $property['photo_count'] ?> photos · <?= (int) $property['active_rooms'] ?> active rooms
                </p>
                <?php if ((int) $property['active_rooms'] === 0): ?>
                    <p class="muted"><small>Note: No rooms added yet. Listing can still be approved as "Inquire for rates".</small></p>
                <?php endif; ?>
                <?php if (!empty($property['house_rules'])): ?><details><summary>House rules</summary><p><?= nl2br(e($property['house_rules'])) ?></p></details><?php endif; ?>
                <div class="actions">
                    <a class="button secondary small" href="<?= e(url('property.php?id=' . $propId)) ?>">Preview Full Page <?= icon('arrow') ?></a>
                    <?php if ($isApproved): ?>
                        <form method="post" action="<?= e(url('actions/admin_action.php')) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="operation" value="property">
                            <input type="hidden" name="id" value="<?= $propId ?>">
                            <?php if ($filterStatus !== ''): ?><input type="hidden" name="return_status" value="<?= e($filterStatus) ?>"><?php endif; ?>
                            <?php if ($search !== ''): ?><input type="hidden" name="return_q" value="<?= e($search) ?>"><?php endif; ?>
                            <button class="button small secondary" name="status" value="<?= !empty($property['is_featured']) ? 'unfeature' : 'feature' ?>"
                                data-confirm="<?= !empty($property['is_featured']) ? 'Remove ' . e($property['property_name']) . ' from Featured listings?' : 'Feature ' . e($property['property_name']) . ' on the public finder?' ?>"
                                data-confirm-title="<?= !empty($property['is_featured']) ? 'Remove Featured badge?' : 'Mark as Featured?' ?>"
                                data-confirm-label="<?= !empty($property['is_featured']) ? 'Remove Featured' : 'Mark Featured' ?>"
                                data-confirm-cancel="Cancel"
                                data-confirm-tone="primary">
                                <?= icon('star') ?> <?= !empty($property['is_featured']) ? 'Remove Featured' : 'Mark as Featured' ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
            <div class="record-decision">
                <h3>Review Decision</h3>
                <?php if ($ownerSuspended): ?>
                    <p class="muted">This landlord's account is suspended. <a href="<?= e(url('admin/users.php?q=' . rawurlencode($property['owner_email']))) ?>">Reactivate in User Accounts</a> before approving.</p>
                <?php else: ?>
                    <p class="muted">
                        <small>
                            <?php if ($isApproved): ?>
                                Currently <strong>Approved</strong> and live for students. Rejecting will hide it and email the reason to <?= e($property['owner_email']) ?>.
                            <?php elseif ($isRejected): ?>
                                Currently <strong>Rejected</strong>. Approve to publish it once the landlord resolves the issue.
                            <?php else: ?>
                                <?= $ownerVerified ? 'Approve to publish immediately, or reject with a reason emailed to ' . e($property['owner_email']) . '.' : 'Approving also verifies ' . e($property['owner']) . '\'s landlord account. Rejecting emails the reason to ' . e($property['owner_email']) . '.' ?>
                            <?php endif; ?>
                        </small>
                    </p>
                    <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="admin-quick-decisions">
                        <?= csrf_field() ?>
                        <input type="hidden" name="operation" value="property">
                        <input type="hidden" name="id" value="<?= $propId ?>">
                        <?php if ($filterStatus !== ''): ?><input type="hidden" name="return_status" value="<?= e($filterStatus) ?>"><?php endif; ?>
                        <?php if ($search !== ''): ?><input type="hidden" name="return_q" value="<?= e($search) ?>"><?php endif; ?>
                        <?php if (!$isApproved): ?>
                            <button type="submit" class="button small approve" name="status" value="<?= e($approveValue) ?>"
                                data-confirm="Approve and publish <?= e($property['property_name']) ?> for students<?= $ownerVerified ? '' : ' (also verifies owner ' . e($property['owner']) . ')' ?>?"
                                data-confirm-title="Approve listing?"
                                data-confirm-label="Approve"
                                data-confirm-cancel="Cancel"
                                data-confirm-tone="primary"><?= icon('check') ?> Approve</button>
                        <?php endif; ?>
                        <?php if (!$isRejected): ?>
                            <button type="submit" class="button small reject" name="status" value="rejected"
                                data-confirm="Enter the reason for rejecting <?= e($property['property_name']) ?>."
                                data-confirm-title="Reject listing?"
                                data-confirm-label="Reject &amp; Send Email"
                                data-confirm-cancel="Cancel"
                                data-confirm-tone="danger"
                                data-confirm-require-reason="1"
                                data-confirm-reason-label="Rejection reason (required)"
                                data-confirm-recipient="<?= e($ownerRecipient) ?>">Reject</button>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </article>
<?php endforeach; ?>
<?php require __DIR__ . '/../includes/portal_footer.php'; ?>
