<?php
declare(strict_types=1);
(static function (): void {
    $notices = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    if (!$notices) {
        return;
    }
    $unique = [];
    $seen = [];
    foreach ($notices as $notice) {
        $type = (string) ($notice['type'] ?? 'info');
        $msg = trim((string) ($notice['message'] ?? ''));
        if ($msg === '') {
            continue;
        }
        $key = $type . '|' . mb_strtolower($msg);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $unique[] = ['type' => $type, 'message' => $msg];
    }
    if (!$unique) {
        return;
    }
    ?>
    <div class="flash-stack" aria-live="polite">
        <?php foreach ($unique as $notice): ?>
            <?php $iconName = $notice['type'] === 'success' ? 'check-circle' : ($notice['type'] === 'error' ? 'alert-circle' : 'info'); ?>
            <div class="flash flash-<?= e($notice['type']) ?>" role="<?= $notice['type'] === 'error' ? 'alert' : 'status' ?>">
                <span class="flash-icon" aria-hidden="true"><?= icon($iconName) ?></span>
                <span class="flash-message"><?= e($notice['message']) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
})();
