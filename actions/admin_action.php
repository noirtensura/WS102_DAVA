<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/mailer.php';
$admin = require_role('admin');
require_post();

$routes = [
    'verification' => 'admin/verifications.php',
    'permit' => 'admin/verifications.php#permits-review',
    'property' => 'admin/properties.php',
    'user' => 'admin/users.php',
    'create_admin' => 'admin/users.php',
    'reset_password' => 'admin/users.php',
    'change_own_password' => 'admin/users.php',
    'report' => 'admin/reports.php',
    'announcement' => 'admin/operations.php?view=announcements',
    'maintenance_status' => 'admin/operations.php?view=maintenance',
];

$operation = is_string($_POST['operation'] ?? null) ? $_POST['operation'] : '';
$status = is_string($_POST['status'] ?? null) ? $_POST['status'] : '';
$note = is_string($_POST['note'] ?? null) ? trim($_POST['note']) : '';
$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$returnTo = $routes[$operation] ?? 'admin/dashboard.php';
$returnMode = is_string($_POST['return_to'] ?? null) ? $_POST['return_to'] : '';

if ($returnMode === 'overview' && in_array($operation, ['verification', 'permit', 'property'], true)) {
    $returnTo = 'admin/dashboard.php#verification-queue';
} elseif ($returnMode === 'property_preview' && $operation === 'property' && $id) {
    $returnTo = 'property.php?id=' . $id;
} elseif ($operation === 'property') {
    $queryParts = [];
    $retStatus = is_string($_POST['return_status'] ?? null) ? $_POST['return_status'] : '';
    if (in_array($retStatus, ['pending', 'approved', 'revision_requested', 'rejected'], true)) {
        $queryParts['status'] = $retStatus;
    }
    $retSearch = is_string($_POST['return_q'] ?? null) ? trim($_POST['return_q']) : '';
    if ($retSearch !== '') {
        $queryParts['q'] = mb_substr($retSearch, 0, 150);
    }
    if ($queryParts) {
        $returnTo .= '?' . http_build_query($queryParts);
    }
    if ($id) {
        $returnTo .= '#listing-review-' . $id;
    }
} elseif ($operation === 'verification') {
    $retStatus = is_string($_POST['return_status'] ?? null) ? $_POST['return_status'] : '';
    if (in_array($retStatus, ['pending', 'verified', 'rejected'], true)) {
        $returnTo .= '?' . http_build_query(['status' => $retStatus]);
    }
} elseif ($operation === 'report') {
    $retStatus = is_string($_POST['return_status'] ?? null) ? $_POST['return_status'] : '';
    if (in_array($retStatus, ['open', 'reviewed', 'resolved', 'dismissed'], true)) {
        $returnTo .= '?' . http_build_query(['status' => $retStatus]);
    }
    if ($id) {
        $returnTo .= '#report-' . $id;
    }
} elseif (in_array($operation, ['user', 'reset_password'], true)) {
    $queryParts = [];
    if (is_string($_POST['account_search'] ?? null) && trim($_POST['account_search']) !== '') {
        $queryParts['q'] = mb_substr(trim($_POST['account_search']), 0, 150);
    }
    if (is_string($_POST['account_role'] ?? null) && in_array($_POST['account_role'], ['student', 'landlord', 'admin'], true)) {
        $queryParts['role'] = $_POST['account_role'];
    }
    if ($queryParts) {
        $returnTo .= '?' . http_build_query($queryParts);
    }
}

$needsId = !in_array($operation, ['create_admin', 'change_own_password'], true);
if (!isset($routes[$operation]) || ($needsId && $id === false) || strlen($note) > 2000) {
    flash('error', 'Check the decision and review note, then try again.');
    redirect($returnTo);
}

$actor = (int) $admin['user_id'];
$rejectionEmailPayload = null;

try {
    $pdo->beginTransaction();

    switch ($operation) {
        case 'verification':
            if (!in_array($status, ['verified', 'rejected', 'pending'], true)) {
                throw new DomainException('Choose a verification decision.');
            }
            $target = row(
                "SELECT l.*, u.account_status, u.email AS owner_email, CONCAT(u.first_name, ' ', u.last_name) AS owner_name
                 FROM landlord_profiles l JOIN users u ON u.user_id = l.landlord_id
                 WHERE l.landlord_id = ? FOR UPDATE",
                [$id]
            );
            if ($target === null) {
                throw new DomainException('Landlord account was not found.');
            }
            if ($target['verification_status'] === $status) {
                throw new DomainException('This verification decision has already been saved.');
            }
            if ($status === 'rejected' && mb_strlen($note) < 3) {
                throw new DomainException('Please enter a reason for rejecting this landlord so it can be emailed to them.');
            }
            if ($status === 'verified' && $target['account_status'] === 'suspended') {
                throw new DomainException('Reactivate this suspended landlord account in User Accounts before verifying.');
            }
            if ($status === 'verified' && $target['account_status'] === 'pending') {
                query("UPDATE users SET account_status = 'active' WHERE user_id = ?", [$id]);
                audit($actor, 'account_activated', 'users', (int) $id, 'Pending -> active during landlord verification');
            }
            // Permits are optional in Antique — Admin can verify landlord with or without uploaded permits.
            query(
                'UPDATE landlord_profiles SET verification_status = ?, verified_by = ?, verified_at = ? WHERE landlord_id = ?',
                [$status, $status === 'pending' ? null : $actor, $status === 'pending' ? null : date('Y-m-d H:i:s'), $id]
            );
            $table = 'landlord_profiles';
            $action = 'landlord_' . $status;
            $previous = $target['verification_status'];
            $targetId = (int) $id;
            if ($status === 'rejected') {
                $rejectionEmailPayload = [
                    'email' => (string) $target['owner_email'],
                    'name' => (string) $target['owner_name'],
                    'subject' => '[Dayon] Landlord Account Verification Rejected',
                    'item_label' => 'Landlord Account Verification',
                    'reason' => $note,
                ];
            }
            $flashMsg = match ($status) {
                'verified' => 'Landlord account approved and verified.',
                'pending' => 'Landlord verification reset to pending.',
                default => 'Landlord verification rejected.',
            };
            break;

        case 'permit':
            if (!in_array($status, ['verified', 'rejected', 'submitted'], true)) {
                throw new DomainException('Choose a permit review decision.');
            }
            $target = row(
                "SELECT pm.*, u.email AS owner_email, CONCAT(u.first_name, ' ', u.last_name) AS owner_name, p.property_name
                 FROM landlord_permits pm
                 JOIN users u ON u.user_id = pm.landlord_id
                 LEFT JOIN properties p ON p.property_id = pm.property_id
                 WHERE pm.permit_id = ? FOR UPDATE",
                [$id]
            );
            if ($target === null) {
                throw new DomainException('Permit record was not found.');
            }
            if ($target['verification_status'] === $status) {
                throw new DomainException('That permit status is already saved.');
            }
            if ($status === 'rejected' && mb_strlen($note) < 3) {
                throw new DomainException('Please enter a reason for rejecting this permit so it can be emailed to the landlord.');
            }
            query(
                'UPDATE landlord_permits SET verification_status = ?, verified_by = ?, verified_at = ? WHERE permit_id = ?',
                [$status, $status === 'submitted' ? null : $actor, $status === 'submitted' ? null : date('Y-m-d H:i:s'), $id]
            );
            $table = 'landlord_permits';
            $action = 'permit_' . $status;
            $permitName = permit_label($target);
            $previous = $permitName . ' (' . $target['verification_status'] . ')';
            $targetId = (int) $id;
            if ($status === 'rejected') {
                $scopeLabel = !empty($target['property_name']) ? ' (' . $target['property_name'] . ')' : '';
                $rejectionEmailPayload = [
                    'email' => (string) $target['owner_email'],
                    'name' => (string) $target['owner_name'],
                    'subject' => '[Dayon] Permit Submission Rejected — ' . $permitName,
                    'item_label' => 'Optional Permit: ' . $permitName . $scopeLabel,
                    'reason' => $note,
                ];
            }
            $flashMsg = match ($status) {
                'verified' => 'Permit approved and trust badge enabled on listing.',
                'submitted' => 'Permit reset to pending review.',
                default => 'Permit marked as rejected.',
            };
            break;

        case 'property':
            if (!in_array($status, ['approved', 'approve_and_verify', 'rejected', 'revision_requested', 'pending', 'feature', 'unfeature'], true)) {
                throw new DomainException('Choose a listing decision.');
            }
            $target = row(
                "SELECT p.property_name, p.approval_status, p.is_featured, p.landlord_id,
                        l.verification_status, u.account_status,
                        u.email AS owner_email, CONCAT(u.first_name, ' ', u.last_name) AS owner_name
                 FROM properties p
                 JOIN landlord_profiles l ON l.landlord_id = p.landlord_id
                 JOIN users u ON u.user_id = p.landlord_id
                 WHERE p.property_id = ? FOR UPDATE",
                [$id]
            );
            if ($target === null) {
                throw new DomainException('Listing was not found.');
            }
            $targetId = (int) $id;
            $table = 'properties';
            if (in_array($status, ['feature', 'unfeature'], true)) {
                $flag = $status === 'feature' ? 1 : 0;
                query('UPDATE properties SET is_featured = ? WHERE property_id = ?', [$flag, $id]);
                $action = $flag ? 'property_featured' : 'property_unfeatured';
                $previous = $target['is_featured'] ? 'featured' : 'standard';
                $flashMsg = $flag ? 'Listing marked as Featured.' : 'Listing removed from Featured.';
                break;
            }
            if ($status === 'rejected' && mb_strlen($note) < 3) {
                throw new DomainException('Please enter a reason for rejecting this listing so it can be emailed to the landlord.');
            }
            if (in_array($status, ['approved', 'approve_and_verify'], true)) {
                if ($target['account_status'] === 'suspended') {
                    throw new DomainException('Reactivate this suspended landlord account in User Accounts before approving the listing.');
                }
                if ($target['account_status'] === 'pending') {
                    query("UPDATE users SET account_status = 'active' WHERE user_id = ?", [$target['landlord_id']]);
                    audit($actor, 'account_activated', 'users', (int) $target['landlord_id'], 'Activated alongside property approval #' . $id);
                }
                if ($target['verification_status'] !== 'verified') {
                    query("UPDATE landlord_profiles SET verification_status = 'verified', verified_by = ?, verified_at = CURRENT_TIMESTAMP WHERE landlord_id = ?", [$actor, $target['landlord_id']]);
                    audit($actor, 'landlord_verified', 'landlord_profiles', (int) $target['landlord_id'], 'Verified alongside property approval #' . $id);
                }
                $status = 'approved';
            }
            if ($target['approval_status'] === $status) {
                throw new DomainException('This listing decision has already been saved.');
            }
            query('UPDATE properties SET approval_status = ?, approved_by = ?, approved_at = CURRENT_TIMESTAMP WHERE property_id = ?', [$status, $actor, $id]);
            $action = 'property_' . $status;
            $previous = $target['approval_status'];
            if ($status === 'rejected') {
                $rejectionEmailPayload = [
                    'email' => (string) $target['owner_email'],
                    'name' => (string) $target['owner_name'],
                    'subject' => '[Dayon] Listing Rejected — ' . (string) $target['property_name'],
                    'item_label' => 'Property Listing: ' . (string) $target['property_name'],
                    'reason' => $note,
                ];
            }
            $flashMsg = match ($status) {
                'approved' => 'Listing approved and published to students.',
                'revision_requested' => 'Revision requested from landlord.',
                'rejected' => 'Listing rejected.',
                default => 'Listing unpublished and set to pending.',
            };
            break;

        case 'user':
            if (!in_array($status, ['active', 'suspended'], true)) {
                throw new DomainException('Choose an account status.');
            }
            $target = row("SELECT u.account_status FROM users u JOIN roles r ON r.role_id = u.role_id
                WHERE u.user_id = ? AND r.role_name IN ('student', 'landlord') FOR UPDATE", [$id]);
            if ($target === null || $id === $actor) {
                throw new DomainException('Student or landlord account was not found.');
            }
            if ($target['account_status'] === $status) {
                throw new DomainException('The account already has that status.');
            }
            query('UPDATE users SET account_status = ? WHERE user_id = ?', [$status, $id]);
            $table = 'users';
            $action = $status === 'active' ? 'account_activated' : 'account_suspended';
            $previous = $target['account_status'];
            $targetId = (int) $id;
            $flashMsg = $status === 'active' ? 'Account activated.' : 'Account suspended.';
            break;

        case 'reset_password':
            $newPass = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
            if (strlen($newPass) < 8 || strlen($newPass) > 72 || str_contains($newPass, "\0")) {
                throw new DomainException('Enter a temporary password between 8 and 72 characters.');
            }
            $target = row("SELECT u.user_id, u.email FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ? AND r.role_name IN ('student', 'landlord') FOR UPDATE", [$id]);
            if (!$target) {
                throw new DomainException('Student or landlord account was not found.');
            }
            query('UPDATE users SET password_hash = ? WHERE user_id = ?', [password_hash($newPass, PASSWORD_DEFAULT), $id]);
            $table = 'users';
            $action = 'password_reset';
            $previous = $target['email'];
            $status = 'password updated';
            $targetId = (int) $id;
            $flashMsg = 'Password updated for ' . $target['email'] . '.';
            break;

        case 'change_own_password':
            $currentPass = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
            $newPass = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
            $confirmPass = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
            if (strlen($newPass) < 8 || strlen($newPass) > 72 || str_contains($newPass, "\0")) {
                throw new DomainException('New password must be between 8 and 72 characters.');
            }
            if ($newPass !== $confirmPass) {
                throw new DomainException('New password and confirmation do not match.');
            }
            $selfRow = row('SELECT user_id, email, password_hash FROM users WHERE user_id = ? FOR UPDATE', [$actor]);
            if (!$selfRow || !password_verify($currentPass, (string) $selfRow['password_hash'])) {
                throw new DomainException('Current password is incorrect.');
            }
            query('UPDATE users SET password_hash = ? WHERE user_id = ?', [password_hash($newPass, PASSWORD_DEFAULT), $actor]);
            $table = 'users';
            $action = 'admin_password_changed';
            $previous = $selfRow['email'];
            $status = 'password updated';
            $targetId = $actor;
            $flashMsg = 'Your administrator password has been updated.';
            break;

        case 'create_admin':
            $first = trim((string) ($_POST['first_name'] ?? ''));
            $last = trim((string) ($_POST['last_name'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $phone = trim((string) ($_POST['phone_number'] ?? ''));
            $pass = (string) ($_POST['password'] ?? '');
            if ($first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8 || strlen($pass) > 72 || strlen($phone) < 7) {
                throw new DomainException('Enter valid name, email, phone number, and password (at least 8 characters).');
            }
            query(
                "INSERT INTO users (role_id, email, password_hash, first_name, last_name, phone_number, account_status)
                 VALUES ((SELECT role_id FROM roles WHERE role_name = 'admin'), ?, ?, ?, ?, ?, 'active')",
                [$email, password_hash($pass, PASSWORD_DEFAULT), mb_substr($first, 0, 80), mb_substr($last, 0, 80), mb_substr($phone, 0, 20)]
            );
            $targetId = (int) $pdo->lastInsertId();
            $table = 'users';
            $action = 'admin_created';
            $previous = 'new';
            $status = $email;
            $flashMsg = 'New administrator account created for ' . $email . '.';
            break;

        case 'report':
            $target = row('SELECT status FROM reports WHERE report_id = ? FOR UPDATE', [$id]);
            if ($target === null) {
                throw new DomainException('Report was not found.');
            }
            $decisions = match ($target['status']) {
                'open' => ['reviewed', 'resolved', 'dismissed'],
                'reviewed' => ['resolved', 'dismissed'],
                default => ['open'],
            };
            if (!in_array($status, $decisions, true)) {
                throw new DomainException('That decision is unavailable for this report.');
            }
            query('UPDATE reports SET status = ?, reviewed_by = ? WHERE report_id = ?', [$status, $status === 'open' ? null : $actor, $id]);
            $table = 'reports';
            $action = 'report_' . ($status === 'open' ? 'reopened' : $status);
            $previous = $target['status'];
            $targetId = (int) $id;
            $flashMsg = 'Report status updated.';
            break;

        case 'announcement':
            if ($status !== 'removed') {
                throw new DomainException('Choose to remove the announcement.');
            }
            $target = row('SELECT title FROM announcements WHERE announcement_id = ? FOR UPDATE', [$id]);
            if ($target === null) {
                throw new DomainException('Announcement was not found.');
            }
            query('DELETE FROM announcements WHERE announcement_id = ?', [$id]);
            $table = 'announcements';
            $action = 'announcement_removed';
            $previous = $target['title'];
            $targetId = (int) $id;
            $flashMsg = 'Announcement removed.';
            break;

        case 'maintenance_status':
            if (!in_array($status, ['open', 'in_progress', 'resolved', 'closed'], true)) {
                throw new DomainException('Choose a valid maintenance status.');
            }
            $target = row('SELECT ticket_id, ticket_status, resolved_at FROM maintenance_requests WHERE ticket_id = ? FOR UPDATE', [$id]);
            if ($target === null) {
                throw new DomainException('Maintenance ticket was not found.');
            }
            if ($target['ticket_status'] === $status) {
                throw new DomainException('This ticket already has that status.');
            }
            $resolvedAt = in_array($status, ['resolved', 'closed'], true) ? ($target['resolved_at'] ?? date('Y-m-d H:i:s')) : null;
            query('UPDATE maintenance_requests SET ticket_status = ?, resolved_at = ? WHERE ticket_id = ?', [$status, $resolvedAt, $id]);
            $table = 'maintenance_requests';
            $action = 'maintenance_' . $status;
            $previous = $target['ticket_status'];
            $targetId = (int) $id;
            $flashMsg = 'Maintenance ticket #' . $id . ' updated to ' . str_replace('_', ' ', $status) . '.';
            break;
    }

    $details = ucfirst(str_replace('_', ' ', (string) $previous)) . ' → ' . str_replace('_', ' ', (string) $status);
    if ($note !== '') {
        $details .= '. ' . $note;
    }
    audit($actor, $action, $table, $targetId, $details);
    $pdo->commit();

    if ($rejectionEmailPayload !== null) {
        $emailBody = implode("\n", [
            'Hello ' . $rejectionEmailPayload['name'] . ',',
            '',
            'Your submission on Dayon (' . DAYON_PROVINCE_LABEL . ') was rejected during administrator review.',
            '',
            $rejectionEmailPayload['item_label'],
            'Reviewed by: ' . $admin['full_name'] . ' (' . $admin['email'] . ')',
            'Date: ' . date('M j, Y g:i A') . ' PHT',
            '',
            'Reason for rejection:',
            $rejectionEmailPayload['reason'],
            '',
            'Please sign in to your Dayon Landlord Portal to update your details and resubmit for approval.',
        ]);
        $mailResult = dayon_send_gmail(
            $rejectionEmailPayload['email'],
            $rejectionEmailPayload['name'],
            $rejectionEmailPayload['subject'],
            $emailBody,
            (string) $admin['email'],
            (string) $admin['full_name']
        );
        if ($mailResult['status'] === 'sent') {
            flash('success', sprintf('Rejected and reason emailed to %s (%s).', $rejectionEmailPayload['name'], $rejectionEmailPayload['email']));
        } elseif ($mailResult['status'] === 'queued_local') {
            flash('success', sprintf('Rejected and email queued for %s (%s).', $rejectionEmailPayload['name'], $rejectionEmailPayload['email']));
        } else {
            flash('info', sprintf('Rejected and saved (email to %s failed — check SMTP settings).', $rejectionEmailPayload['email']));
        }
    } else {
        flash('success', $flashMsg ?? 'Decision recorded.');
    }
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    flash('error', $exception->getMessage());
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
        flash('error', 'That record already exists.');
    } else {
        error_log('Dayon admin action failed: ' . $exception->getMessage());
        flash('error', 'The decision could not be saved. Try again.');
    }
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Dayon admin action failed: ' . $exception->getMessage());
    flash('error', 'The decision could not be saved. Try again.');
}
redirect($returnTo);
