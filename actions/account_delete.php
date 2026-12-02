<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/mailer.php';

$account = require_role(['student', 'landlord']);
require_post();

$userId = (int) $account['user_id'];
$role = (string) $account['role_name'];
$returnPath = $role === 'landlord' ? 'landlord/profile.php#delete-account' : 'student/profile.php#delete-account';
$operation = is_string($_POST['operation'] ?? null) ? trim($_POST['operation']) : '';

$notifySection = static function (string $type, string $message): void {
    $_SESSION['account_delete_notice'] = ['type' => $type, 'message' => $message];
};

if ($operation === 'send_code') {
    $cooldownSeconds = 30;
    try {
        $elapsed = scalar(
            'SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) FROM account_deletion_codes WHERE user_id = ? ORDER BY code_id DESC LIMIT 1',
            [$userId]
        );
        if ($elapsed !== false && $elapsed !== null && (int) $elapsed < $cooldownSeconds) {
            $wait = max(1, $cooldownSeconds - (int) $elapsed);
            throw new DomainException("Please wait {$wait} seconds before requesting another verification code.");
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $codeHash = password_hash($code, PASSWORD_DEFAULT);

        $pdo->beginTransaction();
        query('DELETE FROM account_deletion_codes WHERE user_id = ?', [$userId]);
        query(
            'INSERT INTO account_deletion_codes (user_id, code_hash, attempts, expires_at) VALUES (?, ?, 0, DATE_ADD(NOW(), INTERVAL 10 MINUTE))',
            [$userId, $codeHash]
        );
        $codeId = (int) $pdo->lastInsertId();
        $pdo->commit();

        $roleLabel = ucfirst($role);
        $scopeText = $role === 'landlord'
            ? 'properties, rooms, uploaded photos, permits, reservations, tenant leases, invoices, and maintenance records'
            : 'saved housing, visit/bed requests, leases, payment proofs, and maintenance tickets';
        $subject = '[Dayon] Account Deletion Verification Code: ' . $code;
        $bodyLines = [
            'Hello ' . $account['full_name'] . ',',
            '',
            'You requested to permanently delete your Dayon ' . $roleLabel . ' account (' . $account['email'] . ').',
            '',
            'Your 6-digit verification code is:',
            '',
            '    ' . $code,
            '',
            'This code expires in 10 minutes and can be tried up to 5 times.',
            '',
            'WARNING: Deleting your account is permanent and cannot be undone. All profile details, '
            . $scopeText . ' tied to this account will be permanently removed.',
            '',
            'If you did not request this, ignore this email and keep your account password secure.',
            '',
            '— Dayon Antique Housing',
        ];
        $safeName = htmlspecialchars((string) $account['full_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeEmail = htmlspecialchars((string) $account['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeScope = htmlspecialchars($scopeText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $htmlBody = '<div style="font-family:Inter,Arial,sans-serif;max-width:520px;margin:0 auto;padding:24px;background:#f7f5ef;color:#111815;">'
            . '<div style="background:#ffffff;border:1px solid #d9e2dc;border-radius:12px;padding:24px;">'
            . '<p style="margin:0 0 8px;font-size:13px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#14452f;">Dayon Antique Housing</p>'
            . '<h1 style="margin:0 0 12px;font-size:20px;color:#111815;">Account Deletion Verification Code</h1>'
            . '<p style="margin:0 0 14px;font-size:15px;line-height:1.5;">Hello <strong>' . $safeName . '</strong>, enter the 6-digit code below to permanently delete your Dayon ' . $roleLabel . ' account (<strong>' . $safeEmail . '</strong>):</p>'
            . '<div style="margin:18px 0;padding:16px;text-align:center;background:#fee2e2;border:1px solid #fca5a5;border-radius:10px;">'
            . '<span style="font-family:Consolas,monospace;font-size:32px;font-weight:800;letter-spacing:8px;color:#7f1d1d;">' . $code . '</span>'
            . '</div>'
            . '<p style="margin:0 0 12px;font-size:14px;color:#37433d;">This code expires in <strong>10 minutes</strong> (up to 5 attempts).</p>'
            . '<p style="margin:0 0 12px;font-size:13px;line-height:1.5;color:#7f1d1d;"><strong>Warning:</strong> Account deletion is permanent and removes all profile details, ' . $safeScope . '.</p>'
            . '<p style="margin:0;font-size:13px;color:#5d6a63;">If you did not request this, you can safely ignore this email.</p>'
            . '</div></div>';

        $delivery = dayon_send_gmail(
            (string) $account['email'],
            (string) $account['full_name'],
            $subject,
            implode("\n", $bodyLines),
            null,
            null,
            $htmlBody
        );

        if ($delivery['status'] === 'sent') {
            $notifySection('success', 'A 6-digit verification code was sent via PHPMailer to ' . $account['email'] . '. Check your inbox (and Spam folder) and enter the code below within 10 minutes.');
        } elseif ($delivery['status'] === 'queued_local') {
            $outboxHint = !empty($delivery['outbox_file']) ? ' (storage/mail_outbox/' . $delivery['outbox_file'] . ')' : '';
            $notifySection('info', 'Gmail SMTP is not configured in .env yet — the verification code email for ' . $account['email'] . ' was saved locally' . $outboxHint . '. Add DAYON_SMTP_USER and your Gmail App Password in .env to deliver live emails to Gmail.');
        } else {
            query('DELETE FROM account_deletion_codes WHERE code_id = ? AND user_id = ?', [$codeId, $userId]);
            $notifySection('error', 'PHPMailer could not send the verification code to ' . $account['email'] . '. Verify DAYON_SMTP_USER and your 16-character Gmail App Password in .env and try again.');
        }
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($error instanceof DomainException) {
            $notifySection('error', $error->getMessage());
        } else {
            error_log('[Dayon Account Delete Send Code] ' . $error->getMessage());
            $notifySection('error', 'Unable to generate a verification code right now. Please try again.');
        }
    }
    redirect($returnPath);
}

if ($operation === 'confirm_delete') {
    $rawCode = is_string($_POST['verification_code'] ?? null) ? preg_replace('/\s+/', '', $_POST['verification_code']) : '';
    if (!preg_match('/^\d{6}$/D', (string) $rawCode)) {
        $notifySection('error', 'Enter the 6-digit numeric verification code sent to your email.');
        redirect($returnPath);
    }

    $maxAttempts = 5;
    $filesToRemove = [];

    try {
        $pdo->beginTransaction();

        $lockedUser = row(
            'SELECT u.user_id, u.email, r.role_name
             FROM users u
             JOIN roles r USING (role_id)
             WHERE u.user_id = ?
             FOR UPDATE',
            [$userId]
        );
        if (!$lockedUser || !in_array((string) $lockedUser['role_name'], ['student', 'landlord'], true)) {
            throw new DomainException('This account cannot be deleted through self-service.');
        }

        $codeRow = row(
            'SELECT code_id, code_hash, attempts, (expires_at > NOW()) AS is_fresh
             FROM account_deletion_codes
             WHERE user_id = ?
             ORDER BY code_id DESC
             LIMIT 1
             FOR UPDATE',
            [$userId]
        );
        if (!$codeRow) {
            throw new DomainException('No verification code found. Click "Send verification code" first.');
        }
        if ((int) $codeRow['is_fresh'] !== 1) {
            query('DELETE FROM account_deletion_codes WHERE user_id = ?', [$userId]);
            $pdo->commit();
            $notifySection('error', 'Your verification code has expired. Request a new code and try again.');
            redirect($returnPath);
        }
        if ((int) $codeRow['attempts'] >= $maxAttempts) {
            query('DELETE FROM account_deletion_codes WHERE user_id = ?', [$userId]);
            $pdo->commit();
            $notifySection('error', 'Too many incorrect attempts. Request a new verification code to continue.');
            redirect($returnPath);
        }

        if (!password_verify((string) $rawCode, (string) $codeRow['code_hash'])) {
            $nextAttempts = (int) $codeRow['attempts'] + 1;
            if ($nextAttempts >= $maxAttempts) {
                query('DELETE FROM account_deletion_codes WHERE user_id = ?', [$userId]);
                $pdo->commit();
                $notifySection('error', 'Incorrect verification code. Maximum attempts reached — please request a new code.');
            } else {
                query('UPDATE account_deletion_codes SET attempts = ? WHERE code_id = ?', [$nextAttempts, (int) $codeRow['code_id']]);
                $pdo->commit();
                $remaining = $maxAttempts - $nextAttempts;
                $notifySection('error', 'Incorrect verification code. You have ' . $remaining . ' ' . ($remaining === 1 ? 'attempt' : 'attempts') . ' left.');
            }
            redirect($returnPath);
        }

        $verifiedRole = (string) $lockedUser['role_name'];
        $verifiedEmail = (string) $lockedUser['email'];

        if ($verifiedRole === 'student') {
            foreach (rows(
                'SELECT pay.proof_image_path AS path
                 FROM payments pay
                 JOIN rent_invoices inv ON inv.invoice_id = pay.invoice_id
                 JOIN leases l ON l.lease_id = inv.lease_id
                 WHERE l.student_id = ? AND pay.proof_image_path IS NOT NULL',
                [$userId]
            ) as $item) {
                $filesToRemove[] = (string) $item['path'];
            }
            foreach (rows(
                'SELECT t.photo_path AS path
                 FROM maintenance_requests t
                 JOIN leases l ON l.lease_id = t.lease_id
                 WHERE l.student_id = ? AND t.photo_path IS NOT NULL',
                [$userId]
            ) as $item) {
                $filesToRemove[] = (string) $item['path'];
            }

            audit($userId, 'account_deleted', 'users', $userId, 'Student permanently deleted their account (' . $verifiedEmail . ') via email verification code.');

            query(
                'DELETE pay FROM payments pay
                 JOIN rent_invoices inv ON inv.invoice_id = pay.invoice_id
                 JOIN leases l ON l.lease_id = inv.lease_id
                 WHERE l.student_id = ?',
                [$userId]
            );
            query(
                'DELETE inv FROM rent_invoices inv
                 JOIN leases l ON l.lease_id = inv.lease_id
                 WHERE l.student_id = ?',
                [$userId]
            );
            query(
                'DELETE t FROM maintenance_requests t
                 JOIN leases l ON l.lease_id = t.lease_id
                 WHERE l.student_id = ?',
                [$userId]
            );
            query('DELETE FROM leases WHERE student_id = ?', [$userId]);
            query('DELETE FROM reservations WHERE student_id = ?', [$userId]);
            query('DELETE FROM reports WHERE reporter_id = ?', [$userId]);
            query('DELETE FROM users WHERE user_id = ?', [$userId]);
        } else {
            $lpFiles = row('SELECT government_id_path, business_permit_path FROM landlord_profiles WHERE landlord_id = ?', [$userId]);
            if ($lpFiles) {
                if (!empty($lpFiles['government_id_path'])) {
                    $filesToRemove[] = (string) $lpFiles['government_id_path'];
                }
                if (!empty($lpFiles['business_permit_path'])) {
                    $filesToRemove[] = (string) $lpFiles['business_permit_path'];
                }
            }
            foreach (rows('SELECT document_path AS path FROM landlord_permits WHERE landlord_id = ? AND document_path IS NOT NULL', [$userId]) as $item) {
                $filesToRemove[] = (string) $item['path'];
            }
            foreach (rows(
                'SELECT pi.image_path AS path
                 FROM property_images pi
                 JOIN properties p ON p.property_id = pi.property_id
                 WHERE p.landlord_id = ?',
                [$userId]
            ) as $item) {
                $filesToRemove[] = (string) $item['path'];
            }
            foreach (rows(
                'SELECT ri.image_path AS path
                 FROM room_images ri
                 JOIN rooms r ON r.room_id = ri.room_id
                 JOIN properties p ON p.property_id = r.property_id
                 WHERE p.landlord_id = ?',
                [$userId]
            ) as $item) {
                $filesToRemove[] = (string) $item['path'];
            }
            foreach (rows(
                'SELECT pay.proof_image_path AS path
                 FROM payments pay
                 JOIN rent_invoices inv ON inv.invoice_id = pay.invoice_id
                 JOIN leases l ON l.lease_id = inv.lease_id
                 JOIN rooms r ON r.room_id = l.room_id
                 JOIN properties p ON p.property_id = r.property_id
                 WHERE p.landlord_id = ? AND pay.proof_image_path IS NOT NULL',
                [$userId]
            ) as $item) {
                $filesToRemove[] = (string) $item['path'];
            }
            foreach (rows(
                'SELECT t.photo_path AS path
                 FROM maintenance_requests t
                 JOIN leases l ON l.lease_id = t.lease_id
                 JOIN rooms r ON r.room_id = l.room_id
                 JOIN properties p ON p.property_id = r.property_id
                 WHERE p.landlord_id = ? AND t.photo_path IS NOT NULL',
                [$userId]
            ) as $item) {
                $filesToRemove[] = (string) $item['path'];
            }

            audit($userId, 'account_deleted', 'users', $userId, 'Landlord permanently deleted their account (' . $verifiedEmail . ') and listings via email verification code.');

            query(
                'DELETE pay FROM payments pay
                 JOIN rent_invoices inv ON inv.invoice_id = pay.invoice_id
                 JOIN leases l ON l.lease_id = inv.lease_id
                 JOIN rooms r ON r.room_id = l.room_id
                 JOIN properties p ON p.property_id = r.property_id
                 WHERE p.landlord_id = ?',
                [$userId]
            );
            query(
                'DELETE inv FROM rent_invoices inv
                 JOIN leases l ON l.lease_id = inv.lease_id
                 JOIN rooms r ON r.room_id = l.room_id
                 JOIN properties p ON p.property_id = r.property_id
                 WHERE p.landlord_id = ?',
                [$userId]
            );
            query(
                'DELETE t FROM maintenance_requests t
                 JOIN leases l ON l.lease_id = t.lease_id
                 JOIN rooms r ON r.room_id = l.room_id
                 JOIN properties p ON p.property_id = r.property_id
                 WHERE p.landlord_id = ?',
                [$userId]
            );
            query(
                'DELETE l FROM leases l
                 JOIN rooms r ON r.room_id = l.room_id
                 JOIN properties p ON p.property_id = r.property_id
                 WHERE p.landlord_id = ?',
                [$userId]
            );
            query(
                'DELETE q FROM reservations q
                 JOIN rooms r ON r.room_id = q.room_id
                 JOIN properties p ON p.property_id = r.property_id
                 WHERE p.landlord_id = ?',
                [$userId]
            );
            query('DELETE FROM properties WHERE landlord_id = ?', [$userId]);
            query('DELETE FROM reports WHERE reporter_id = ?', [$userId]);
            query('DELETE FROM users WHERE user_id = ?', [$userId]);
        }

        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($error instanceof DomainException) {
            $notifySection('error', $error->getMessage());
        } else {
            error_log('[Dayon Account Delete Confirm] ' . $error->getMessage());
            $notifySection('error', 'Your account could not be deleted right now. Please try again.');
        }
        redirect($returnPath);
    }

    foreach (array_unique($filesToRemove) as $filePath) {
        remove_upload($filePath);
    }

    $_SESSION = [];
    session_regenerate_id(true);
    flash('success', 'Your Dayon account and all associated data have been permanently deleted.');
    redirect('index.php');
}

$notifySection('error', 'This account action is unavailable.');
redirect($returnPath);
