<?php
declare(strict_types=1);

/**
 * Renders a reusable admin decision form with optional review note, preserved filter fields, and confirmation modal.
 *
 * @param array<string, string> $choices
 * @param array<string, string> $hiddenFields
 */
function admin_status_form(
    string $operation,
    int $id,
    array $choices,
    bool $withNote = false,
    string $search = '',
    array $hiddenFields = []
): void {
    if ($choices === []) {
        echo '<span class="muted">No decisions available</span>';
        return;
    }
    $single = count($choices) === 1;
    $firstKey = (string) array_key_first($choices);
    $firstLabel = (string) reset($choices);

    $confirmAttrs = '';
    if ($operation === 'user' && isset($choices['suspended'])) {
        $confirmAttrs = ' data-confirm="Suspend this account? The user will lose access until you reactivate it." data-confirm-title="Suspend account?" data-confirm-label="Suspend account" data-confirm-cancel="Keep active" data-confirm-tone="danger"';
    } elseif ($operation === 'user' && isset($choices['active'])) {
        $confirmAttrs = ' data-confirm="Activate this user account and restore portal access?" data-confirm-title="Activate account?" data-confirm-label="Activate account" data-confirm-cancel="Cancel" data-confirm-tone="primary"';
    } elseif ($operation === 'announcement' && isset($choices['removed'])) {
        $confirmAttrs = ' data-confirm="Permanently remove this property announcement?" data-confirm-title="Remove announcement?" data-confirm-label="Remove announcement" data-confirm-cancel="Keep announcement" data-confirm-tone="danger"';
    }
    ?>
    <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="decision-form">
        <?= csrf_field() ?>
        <input type="hidden" name="operation" value="<?= e($operation) ?>">
        <input type="hidden" name="id" value="<?= e($id) ?>">
        <?php if ($search !== ''): ?><input type="hidden" name="account_search" value="<?= e($search) ?>"><?php endif; ?>
        <?php foreach ($hiddenFields as $hName => $hVal): ?>
            <?php if ($hVal !== ''): ?><input type="hidden" name="<?= e($hName) ?>" value="<?= e($hVal) ?>"><?php endif; ?>
        <?php endforeach; ?>
        <?php if ($single): ?>
            <input type="hidden" name="status" value="<?= e($firstKey) ?>">
        <?php else: ?>
            <label class="form-field">Decision
                <select name="status" required>
                    <option value="">Choose a decision</option>
                    <?php foreach ($choices as $status => $label): ?>
                        <option value="<?= e($status) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
        <?php if ($withNote): ?>
            <label class="form-field">Review note (optional)
                <input type="text" name="note" maxlength="500" placeholder="Add a reason or requested change">
            </label>
        <?php endif; ?>
        <button class="button <?= ($single && $firstKey === 'removed') ? 'danger' : 'secondary' ?> small" type="submit"<?= $confirmAttrs ?>><?= e($single ? $firstLabel : 'Save decision') ?></button>
    </form>
    <?php
}

function admin_status_label(string $status): string
{
    return ucfirst(str_replace('_', ' ', $status));
}
