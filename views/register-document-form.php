<?php
use FirmFlow\DocumentRegister;

$editing = $document !== null;
$doc = $document ?? [];
$value = static fn (string $key, string $default = ''): string => (string) ($doc[$key] ?? $default);
$options = static function (array $choices, string $selected): void {
    foreach ($choices as $key => $label) {
        echo '<option value="'.e($key).'"'.($key === $selected ? ' selected' : '').'>'.e($label).'</option>';
    }
};
$direction = $value('direction', 'inward');
$returnable = (bool) ($doc['is_returnable'] ?? false);
$isOriginal = $value('doc_type', 'original') === 'original';
$selectedTask = $doc['task_id'] ?? $preset['task'];
$staffId = $editing ? (string) $doc['staff_user_id'] : $actor['id'];
?>
<form class="settings-form register-form" method="post" action="<?= e($http->url('/api/v1/registers/documents'.($editing ? '/'.$doc['id'] : ''))) ?>"
    data-api-form data-method="<?= $editing ? 'PATCH' : 'POST' ?>" data-workbench-close data-redirect="<?= e($http->url('/registers/documents')) ?>" data-register-form>
    <div class="register-segment register-segment-wide" role="radiogroup" aria-label="Direction">
        <label><input type="radio" name="direction" value="inward" data-register-switch<?= $direction === 'inward' ? ' checked' : '' ?>>
            <span><?php icon('ArrowDownToLine'); ?> Inward <small>received from client</small></span></label>
        <label><input type="radio" name="direction" value="outward" data-register-switch<?= $direction === 'outward' ? ' checked' : '' ?>>
            <span><?php icon('ArrowUpFromLine'); ?> Outward <small>sent to client / authority</small></span></label>
    </div>
    <div class="workbench-fields">
        <label for="doc-client"><span>Client <span class="required-mark" aria-hidden="true">*</span></span>
            <select id="doc-client" name="client" required data-register-client data-tasks-url="<?= e($http->url('/api/v1/registers/tasks')) ?>">
                <option value="">Choose client</option>
                <?php foreach ($clientOptions as $option): ?>
                    <option value="<?= e($option['id']) ?>"<?= $option['id'] === $selectedClient ? ' selected' : '' ?>><?= e($option['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label for="doc-task"><span>Linked task <span class="muted">(optional)</span></span>
            <select id="doc-task" name="task" data-nullable data-register-task<?= $selectedClient ? '' : ' disabled' ?>>
                <option value=""><?= $selectedClient ? 'No task' : 'Choose a client first' ?></option>
                <?php foreach ($taskOptions as $task): ?>
                    <option value="<?= e($task['id']) ?>"<?= $task['id'] === $selectedTask ? ' selected' : '' ?>><?= e($task['task_number'].' · '.$task['title']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
    <label for="doc-description"><span>Document description <span class="required-mark" aria-hidden="true">*</span></span>
        <input id="doc-description" name="description" maxlength="255" required value="<?= e($value('description')) ?>" placeholder="e.g. Original sale deed, Form 16 FY 2025-26, bank statements">
    </label>
    <div class="workbench-fields register-fields-3">
        <label for="doc-date"><span>Date <span class="required-mark" aria-hidden="true">*</span></span>
            <input id="doc-date" type="date" name="doc_date" required value="<?= e($value('doc_date', $today->format('Y-m-d'))) ?>" data-register-docdate></label>
        <label for="doc-type">Document type
            <select id="doc-type" name="doc_type" data-register-doctype><?php $options(DocumentRegister::TYPES, $value('doc_type', 'original')); ?></select></label>
        <label for="doc-qty">Quantity / pages
            <input id="doc-qty" type="number" name="quantity" min="1" max="10000" step="1" value="<?= e($value('quantity', '1')) ?>"></label>
    </div>
    <div class="workbench-fields register-fields-3">
        <label for="doc-mode">Mode
            <select id="doc-mode" name="mode"><?php $options(DocumentRegister::MODES, $value('mode', 'hand')); ?></select></label>
        <label for="doc-ref">Courier / reference no.
            <input id="doc-ref" name="reference" maxlength="100" class="register-ref" value="<?= e($value('reference')) ?>" placeholder="AWB, speed-post or email ref"></label>
        <label for="doc-staff"><span data-register-staff-label><?= $direction === 'outward' ? 'Sent by' : 'Received by' ?></span>
            <select id="doc-staff" name="staff_user" data-nullable>
                <option value="">—</option>
                <?php foreach ($staff as $person): ?><option value="<?= e($person['id']) ?>"<?= $person['id'] === $staffId ? ' selected' : '' ?>><?= e($person['full_name']) ?></option><?php endforeach; ?>
            </select></label>
    </div>

    <fieldset class="register-section register-return-box" data-register-returnbox<?= $isOriginal ? '' : ' hidden disabled' ?>>
        <legend class="visually-hidden">Return of originals</legend>
        <label class="check-row"><input type="checkbox" name="is_returnable" data-boolean data-register-returnable<?= $returnable ? ' checked' : '' ?>>
            <span><strong>Returnable original</strong> — the firm must hand this back</span></label>
        <div class="workbench-fields register-fields-3" data-register-returnfields<?= $returnable ? '' : ' hidden' ?>>
            <label for="doc-expected">Expected return date
                <input id="doc-expected" type="date" name="expected_return_date" value="<?= e($value('expected_return_date')) ?>" data-nullable<?= $returnable ? '' : ' disabled' ?>></label>
            <?php if ($editing): ?>
                <label for="doc-returned">Returned on
                    <input id="doc-returned" type="date" name="returned_on" value="<?= e($value('returned_on')) ?>" data-nullable<?= $returnable ? '' : ' disabled' ?>></label>
                <label for="doc-returned-via">Returned via
                    <select id="doc-returned-via" name="returned_via"<?= $returnable ? '' : ' disabled' ?>>
                        <option value="">—</option>
                        <?php $options(DocumentRegister::MODES, $value('returned_via')); ?>
                    </select></label>
            <?php endif; ?>
        </div>
    </fieldset>

    <label for="doc-notes">Notes <textarea id="doc-notes" name="notes" rows="2" maxlength="5000"><?= e($value('notes')) ?></textarea></label>
    <div class="client-dialog-actions">
        <button type="button" class="btn-secondary" data-close-dialog data-return-url="<?= e($http->url('/registers/documents')) ?>">Cancel</button>
        <button type="submit"><?= $editing ? 'Save changes' : 'Record document' ?></button>
    </div>
    <p role="status" data-form-status></p>
</form>
