<?php
declare(strict_types=1);

if (!isset($user) || !in_array((string) ($user['role_name'] ?? ''), ['student', 'landlord'], true)) {
    return;
}

require_once __DIR__ . '/mailer.php';

$deleteRole = (string) $user['role_name'];
$smtpReady = dayon_mail_smtp_configured();
$sectionNotice = $_SESSION['account_delete_notice'] ?? null;
unset($_SESSION['account_delete_notice']);

$activeDeleteCode = row(
    'SELECT created_at, expires_at, attempts, GREATEST(0, TIMESTAMPDIFF(MINUTE, NOW(), expires_at)) AS minutes_left
     FROM account_deletion_codes
     WHERE user_id = ? AND expires_at > NOW() AND attempts < 5
     ORDER BY code_id DESC
     LIMIT 1',
    [(int) $user['user_id']]
);
$remainingAttempts = $activeDeleteCode ? max(0, 5 - (int) $activeDeleteCode['attempts']) : 5;
$minutesLeft = $activeDeleteCode ? max(1, (int) $activeDeleteCode['minutes_left']) : 0;
$scopeSummary = $deleteRole === 'landlord'
    ? 'your landlord profile, properties, rooms, uploaded photos, permits, reservations, tenant leases, invoices, payments, and maintenance tickets'
    : 'your student profile, emergency contacts, saved housing, visit and bed requests, leases, payment proofs, and maintenance tickets';
?>

<section class="panel danger-zone-panel" id="delete-account" aria-labelledby="delete-account-heading">
    <div class="panel-head">
        <div>
            <h2 id="delete-account-heading"><?= icon('alert-circle') ?> Delete account permanently</h2>
            <p class="muted">Permanently delete your Dayon <?= e($deleteRole) ?> account and erase <?= e($scopeSummary) ?>. This cannot be undone.</p>
        </div>
        <span class="badge rejected">Permanent action</span>
    </div>

    <?php if (is_array($sectionNotice) && !empty($sectionNotice['message'])):
        $noticeType = in_array((string) ($sectionNotice['type'] ?? ''), ['success', 'error', 'info'], true)
            ? (string) $sectionNotice['type']
            : 'info';
        $noticeIcon = $noticeType === 'success' ? 'check-circle' : ($noticeType === 'error' ? 'alert-circle' : 'info');
    ?>
        <div class="flash flash-<?= e($noticeType) ?> delete-section-notice" role="<?= $noticeType === 'error' ? 'alert' : 'status' ?>">
            <span class="flash-icon" aria-hidden="true"><?= icon($noticeIcon) ?></span>
            <span class="flash-message"><?= e((string) $sectionNotice['message']) ?></span>
        </div>
    <?php endif; ?>

    <?php if (!$smtpReady): ?>
        <div class="flash flash-info delete-section-notice" role="status">
            <span class="flash-icon" aria-hidden="true"><?= icon('info') ?></span>
            <span class="flash-message">PHPMailer is installed under <code>vendor/</code>, but Gmail SMTP credentials are not set yet. Add <code>DAYON_SMTP_USER</code> and your 16-character Gmail App Password (<code>DAYON_SMTP_PASS</code>) in <code>.env</code> to send verification codes directly to Gmail inboxes.</span>
        </div>
    <?php endif; ?>

    <div class="delete-account-steps">
        <div class="delete-step-card">
            <span class="delete-step-kicker">Step 1</span>
            <h3>Send verification code to your email</h3>
            <p class="muted">We will email a 6-digit verification code to <strong><?= e($user['email']) ?></strong>. Each code stays valid for 10 minutes.</p>

            <?php if ($activeDeleteCode): ?>
                <p class="delete-code-status" role="status">
                    <?= icon('check-circle') ?>
                    <span>Active code ready — expires in about <?= $minutesLeft ?> <?= $minutesLeft === 1 ? 'minute' : 'minutes' ?> (<?= $remainingAttempts ?> <?= $remainingAttempts === 1 ? 'attempt' : 'attempts' ?> remaining).</span>
                </p>
            <?php endif; ?>

            <form method="post" action="<?= e(url('actions/account_delete.php')) ?>" class="actions">
                <?= csrf_field() ?>
                <input type="hidden" name="operation" value="send_code">
                <button
                    class="button secondary"
                    type="submit"
                    data-confirm="Send a 6-digit account deletion verification code to <?= e($user['email']) ?>?"
                    data-confirm-title="Send deletion verification code?"
                    data-confirm-label="<?= $activeDeleteCode ? 'Resend code' : 'Send code' ?>"
                    data-confirm-cancel="Cancel"
                    data-confirm-tone="primary"
                ><?= icon('send') ?> <?= $activeDeleteCode ? 'Resend verification code' : 'Send verification code' ?></button>
            </form>
        </div>

        <div class="delete-step-card">
            <span class="delete-step-kicker">Step 2</span>
            <h3>Enter code and delete account</h3>
            <form method="post" action="<?= e(url('actions/account_delete.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="operation" value="confirm_delete">
                <label class="form-field">
                    6-digit email verification code
                    <input
                        type="text"
                        name="verification_code"
                        class="delete-code-input"
                        inputmode="numeric"
                        pattern="[0-9]{6}"
                        maxlength="6"
                        autocomplete="one-time-code"
                        placeholder="000000"
                        required
                    >
                </label>
                <p class="muted">Enter the 6-digit code sent to <?= e($user['email']) ?>. Submitting immediately removes your entire account and signs you out.</p>
                <div class="actions">
                    <button
                        class="button danger"
                        type="submit"
                        data-confirm="This will permanently delete your Dayon <?= e($deleteRole) ?> account (<?= e($user['email']) ?>) and erase all associated data. This action cannot be undone."
                        data-confirm-title="Permanently delete your account?"
                        data-confirm-label="Delete permanently"
                        data-confirm-cancel="Keep my account"
                        data-confirm-tone="danger"
                    ><?= icon('trash') ?> Delete my account</button>
                </div>
            </form>
        </div>
    </div>
</section>
