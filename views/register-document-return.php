<?php
use FirmFlow\DocumentRegister;

$day = $today->format('Y-m-d');
$late = $document['expected_return_date'] && $document['expected_return_date'] < $day;
?>
<form class="settings-form register-form" method="post" action="<?= e($http->url('/api/v1/registers/documents/'.$document['id'].'/mark_returned')) ?>"
    data-api-form data-workbench-close data-redirect="<?= e($http->url('/registers/documents')) ?>">
    <div class="register-move-card">
        <span class="register-move-icon" data-direction="in"><?php icon('Undo2'); ?></span>
        <div>
            <strong><?= e($document['description']) ?></strong>
            <small><?= e($document['client_name']) ?> · <?= e(DocumentRegister::DIRECTIONS[$document['direction']]) ?> <?= e(firmDate($document['doc_date'], $firm)) ?> · <?= e($document['quantity']) ?> <?= (int) $document['quantity'] === 1 ? 'item' : 'items' ?></small>
            <?php if ($document['expected_return_date']): ?>
                <small class="<?= $late ? 'text-overdue' : '' ?>">Expected back by <?= e(firmDate($document['expected_return_date'], $firm)) ?><?= $late ? ' — overdue' : '' ?></small>
            <?php endif; ?>
        </div>
    </div>
    <?php if (!$document['is_returnable'] || $document['returned_on']): ?>
        <p class="ff-alert ff-alert-ok"><span><?= $document['returned_on'] ? 'Already returned on '.e(firmDate($document['returned_on'], $firm)).'.' : 'This entry is not marked returnable.' ?></span></p>
    <?php endif; ?>
    <div class="workbench-fields">
        <label for="return-date"><span>Returned on <span class="required-mark" aria-hidden="true">*</span></span>
            <input id="return-date" type="date" name="returned_on" required value="<?= e($day) ?>" min="<?= e($document['doc_date']) ?>" max="<?= e($day) ?>"></label>
        <label for="return-via"><span>Returned via <span class="required-mark" aria-hidden="true">*</span></span>
            <select id="return-via" name="returned_via" required>
                <?php foreach (DocumentRegister::MODES as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?>
            </select></label>
    </div>
    <label for="return-note">Note
        <input id="return-note" name="return_note" maxlength="255" placeholder="Optional: who collected it, AWB number…"></label>
    <div class="client-dialog-actions">
        <button type="button" class="btn-secondary" data-close-dialog data-return-url="<?= e($http->url('/registers/documents')) ?>">Cancel</button>
        <button type="submit"><?php icon('CheckCircle2'); ?> Mark returned</button>
    </div>
    <p role="status" data-form-status></p>
</form>
