<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_forms.php';
require_role('admin');

$beforeId = max(0, (int) filter_var($_GET['before'] ?? 0, FILTER_VALIDATE_INT));
$search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 150) : '';
$actionFilter = is_string($_GET['action'] ?? null) ? mb_substr(trim($_GET['action']), 0, 80) : '';

$actionTypes = rows('SELECT DISTINCT action_type FROM audit_logs ORDER BY action_type');

$clauses = [];
$params = [];
if ($beforeId > 0) {
    $clauses[] = 'a.log_id < ?';
    $params[] = $beforeId;
}
if ($actionFilter !== '') {
    $clauses[] = 'a.action_type = ?';
    $params[] = $actionFilter;
}
if ($search !== '') {
    $like = '%' . $search . '%';
    $clauses[] = "(COALESCE(CONCAT(u.first_name, ' ', u.last_name), 'Deleted account') LIKE ? OR COALESCE(u.email, '') LIKE ? OR a.action_type LIKE ? OR a.target_table LIKE ? OR COALESCE(a.details, '') LIKE ?)";
    array_push($params, $like, $like, $like, $like, $like);
}
$where = $clauses ? ('WHERE ' . implode(' AND ', $clauses)) : '';

$activity = rows(
    "SELECT a.*, COALESCE(CONCAT(u.first_name, ' ', u.last_name), 'Deleted account') AS actor, COALESCE(u.email, 'Account removed') AS email
     FROM audit_logs a LEFT JOIN users u ON u.user_id = a.actor_id
     {$where}
     ORDER BY a.log_id DESC LIMIT 41",
    $params
);
$hasOlder = count($activity) > 40;
if ($hasOlder) {
    array_pop($activity);
}

$filterQuery = array_filter(['q' => $search, 'action' => $actionFilter], static fn ($v) => $v !== '');
$pageTitle = 'Audit log';
$pageDescription = 'View and search the immutable record of approvals, account changes, and privileged actions.';
require __DIR__ . '/../includes/portal_header.php';
?>
<section class="panel">
    <form method="get" action="<?= e(url('admin/audit_logs.php')) ?>" class="form-toolbar">
        <label class="form-field">Search actor, action, or details
            <input type="search" name="q" value="<?= e($search) ?>" maxlength="150" placeholder="Actor, email, action, or details...">
        </label>
        <label class="form-field toolbar-select">Action type
            <select name="action">
                <option value="">All actions</option>
                <?php foreach ($actionTypes as $at):
                    $atVal = (string) $at['action_type'];
                ?>
                    <option value="<?= e($atVal) ?>"<?= $actionFilter === $atVal ? ' selected' : '' ?>><?= e(admin_status_label($atVal)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit" class="button secondary"><?= icon('search') ?> Filter</button>
        <?php if ($search !== '' || $actionFilter !== ''): ?><a class="button secondary" href="<?= e(url('admin/audit_logs.php')) ?>">Clear</a><?php endif; ?>
    </form>

    <?php if ($activity === []): ?>
        <p class="empty-state">There are no audit entries matching this filter.</p>
    <?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th scope="col">Recorded</th><th scope="col">Actor</th><th scope="col">Action</th><th scope="col">Target</th><th scope="col">Details</th></tr></thead>
            <tbody>
                <?php foreach ($activity as $entry): ?>
                    <tr>
                        <td><?= e($entry['created_at']) ?></td>
                        <td><strong><?= e($entry['actor']) ?></strong><br><span class="muted"><?= e($entry['email']) ?></span></td>
                        <td><?= e(admin_status_label($entry['action_type'])) ?></td>
                        <td><?= e(admin_status_label($entry['target_table'])) ?> #<?= e($entry['target_id']) ?></td>
                        <td><?= $entry['details'] === null ? '—' : nl2br(e($entry['details'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
    <div class="actions admin-spaced">
        <?php if ($beforeId > 0): ?><a class="button secondary small" href="<?= e(url('admin/audit_logs.php' . ($filterQuery ? '?' . http_build_query($filterQuery) : ''))) ?>">Latest entries</a><?php endif; ?>
        <?php if ($hasOlder): ?><a class="button secondary small" href="<?= e(url('admin/audit_logs.php?' . http_build_query($filterQuery + ['before' => end($activity)['log_id']]))) ?>">Older entries</a><?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/../includes/portal_footer.php'; ?>
