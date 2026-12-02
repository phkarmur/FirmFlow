<?php
$editing = $client !== null;
$inline = $part === 'client-detail';
?>
<form class="settings-form<?= $inline ? ' client-detail-form' : '' ?>" method="post"
    action="<?= e($http->url('/api/v1/clients'.($editing ? '/'.$client['id'] : ''))) ?>" data-api-form
    <?= $editing ? 'data-method="PATCH" data-deactivate-confirm' : 'data-record-url="'.e($http->url('/clients')).'"' ?><?= $inline ? ' data-reload' : '' ?>>
    <div class="workbench-fields">
        <label for="edit-client-name"><span>Name <span class="required-mark" aria-hidden="true">*</span></span>
            <input id="edit-client-name" name="name" maxlength="255" value="<?= e($client['name'] ?? '') ?>" required>
        </label>
        <label for="edit-client-type">Type
            <select id="edit-client-type" name="client_type">
                <?php foreach ($types as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= ($client['client_type'] ?? 'individual') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label for="edit-client-group">Group
            <select id="edit-client-group" name="client_group" data-nullable>
                <option value="">No group</option>
                <?php foreach ($groups as $group): ?>
                    <option value="<?= e($group['id']) ?>" <?= ($client['client_group_id'] ?? null) === $group['id'] ? 'selected' : '' ?>><?= e($group['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="client-edit-pan">
            <label for="edit-client-pan">PAN <input id="edit-client-pan" name="pan" maxlength="10" autocomplete="off" data-uppercase placeholder="ABCDE1234F" class="input-mono" aria-describedby="edit-client-pan-hint"></label>
            <p class="field-hint" id="edit-client-pan-hint">Saved: <?= e(($client['pan_masked'] ?? '') ?: 'none') ?>. Type a new PAN only to change it.</p>
            <?php if (!empty($client['pan_masked'])): ?>
                <label class="check-row"><input type="checkbox" name="remove_pan" data-boolean> Remove PAN</label>
            <?php endif; ?>
        </div>
        <?php foreach ([
            ['gstin', 'GSTIN', 'text', 15, 'data-uppercase'], ['tan', 'TAN', 'text', 10, 'data-uppercase'],
            ['cin', 'CIN / LLPIN', 'text', 21, 'data-uppercase'], ['email', 'Email', 'email', 254, ''],
            ['phone', 'Phone', 'tel', 25, ''], ['state_code', 'State code', 'text', 2, 'inputmode="numeric"'],
        ] as [$field, $label, $type, $length, $attribute]): ?>
            <label for="edit-client-<?= e($field) ?>"><?= e($label) ?>
                <input id="edit-client-<?= e($field) ?>" name="<?= e($field) ?>" type="<?= e($type) ?>" value="<?= e($client[$field] ?? '') ?>" maxlength="<?= e($length) ?>" <?= $attribute ?>>
            </label>
        <?php endforeach; ?>
    </div>
    <label for="edit-client-address">Address <textarea id="edit-client-address" name="address"><?= e($client['address'] ?? '') ?></textarea></label>
    <label for="edit-client-notes">Notes <textarea id="edit-client-notes" name="notes"><?= e($client['notes'] ?? '') ?></textarea></label>
    <div class="client-check-row">
        <label class="check-row"><input type="checkbox" name="is_active" data-boolean <?= ($client['is_active'] ?? true) ? 'checked' : '' ?>> Active</label>
        <label class="check-row"><input type="checkbox" name="is_blocked_for_new_tasks" data-boolean <?= !empty($client['is_blocked_for_new_tasks']) ? 'checked' : '' ?>> Block new tasks (e.g. fees pending)</label>
    </div>
    <div class="client-dialog-actions"><button type="submit"><?= $inline ? 'Save' : ($editing ? 'Save changes' : 'Create client') ?></button></div>
    <p role="status" data-form-status></p>
</form>
