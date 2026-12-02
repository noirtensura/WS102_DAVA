<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_forms.php';
require_role('admin');

$filterStatus = is_string($_GET['status'] ?? null) && in_array($_GET['status'], ['open', 'reviewed', 'resolved', 'dismissed'], true) ? $_GET['status'] : '';

$repCounts = ['all' => 0, 'open' => 0, 'reviewed' => 0, 'resolved' => 0, 'dismissed' => 0];
foreach (rows('SELECT status, COUNT(*) AS cnt FROM reports GROUP BY status') as $rc) {
    $k = (string) $rc['status'];
    $c = (int) $rc['cnt'];
    $repCounts['all'] += $c;
    if (isset($repCounts[$k])) {
        $repCounts[$k] = $c;
    }
}

$where = $filterStatus !== '' ? 'WHERE t.status = ?' : '';
$params = $filterStatus !== '' ? [$filterStatus] : [];

$reports = rows(
    "SELECT t.*, p.property_name, CONCAT(u.first_name, ' ', u.last_name) AS reporter, u.email AS reporter_email,
            CONCAT(a.first_name, ' ', a.last_name) AS reviewer
     FROM reports t
     JOIN properties p ON p.property_id = t.property_id
     JOIN users u ON u.user_id = t.reporter_id
     LEFT JOIN users a ON a.user_id = t.reviewed_by
     {$where}
     ORDER BY FIELD(t.status, 'open', 'reviewed', 'resolved', 'dismissed'), t.created_at DESC, t.report_id DESC",
    $params
);

$repTabs = [
    '' => ['All Reports', $repCounts['all']],
    'open' => ['Open', $repCounts['open']],
    'reviewed' => ['Reviewed', $repCounts['reviewed']],
    'resolved' => ['Resolved', $repCounts['resolved']],
    'dismissed' => ['Dismissed', $repCounts['dismissed']],
];

$pageTitle = 'Reports and disputes';
$pageDescription = 'Review concerns submitted by students and record the outcome.';
require __DIR__ . '/../includes/portal_header.php';
?>
<section class="panel">
    <nav class="actions filter-tabs" aria-label="Filter reports by status">
        <?php foreach ($repTabs as $key => [$label, $count]): ?>
            <a class="button small <?= $filterStatus === $key ? '' : 'secondary' ?>" href="<?= e(url('admin/reports.php' . ($key !== '' ? '?status=' . $key : ''))) ?>"<?= $filterStatus === $key ? ' aria-current="page"' : '' ?>>
                <?= e($label) ?> (<?= $count ?>)
            </a>
        <?php endforeach; ?>
    </nav>
</section>
<?php if ($reports === []): ?><section class="panel empty-state">There are no listing reports matching this filter.</section><?php endif; ?>
<?php foreach ($reports as $report): ?>
    <?php
    $choices = match ($report['status']) {
        'open' => ['reviewed' => 'Mark under review', 'resolved' => 'Resolve report', 'dismissed' => 'Dismiss report'],
        'reviewed' => ['resolved' => 'Resolve report', 'dismissed' => 'Dismiss report'],
        default => ['open' => 'Reopen report'],
    };
    ?>
    <article class="panel review-layout" id="report-<?= (int) $report['report_id'] ?>">
        <div class="record-summary">
            <span class="badge <?= e($report['status']) ?>"><?= e(admin_status_label($report['status'])) ?></span>
            <h2><?= e($report['property_name']) ?></h2>
            <p class="muted">Report #<?= e($report['report_id']) ?> · <?= e($report['reporter']) ?> (<?= e($report['reporter_email']) ?>) · <?= e(date('M j, Y · g:i A', strtotime($report['created_at']))) ?></p>
            <p><?= nl2br(e($report['reason'])) ?></p>
            <?php if ($report['reviewer']): ?><p class="muted">Reviewed by <?= e($report['reviewer']) ?></p><?php endif; ?>
            <div class="actions">
                <a class="button small secondary" href="<?= e(url('property.php?id=' . (int) $report['property_id'])) ?>">Inspect Property <?= icon('arrow') ?></a>
                <a class="button small secondary" href="<?= e(url('admin/properties.php#listing-review-' . (int) $report['property_id'])) ?>">Manage Approval</a>
            </div>
        </div>
        <div class="record-decision">
            <h3>Report decision</h3>
            <?php admin_status_form('report', (int) $report['report_id'], $choices, true, '', ['return_status' => $filterStatus]); ?>
        </div>
    </article>
<?php endforeach; ?>
<?php require __DIR__ . '/../includes/portal_footer.php'; ?>
