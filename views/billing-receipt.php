<?php
use FirmFlow\Billing;
use FirmFlow\BillingMoney;

$r = $receipt;
$active = $r['status'] === 'active';
// Invoices this receipt can touch: its current allocations plus every open invoice of the client.
$rows = [];
foreach ($r['allocations'] as $row) {
    $current = BillingMoney::fromDb($row['amount']);
    $rows[$row['invoice_id']] = ['id' => $row['invoice_id'], 'invoice_number' => $row['invoice_number'], 'invoice_date' => $row['invoice_date'],
        'due_date' => $row['due_date'], 'total' => BillingMoney::fromDb($row['total']), 'balance' => $current, 'current' => $current];
}
foreach ($open as $row) {
    $current = $rows[$row['id']]['current'] ?? 0;
    $rows[$row['id']] = ['id' => $row['id'], 'invoice_number' => $row['invoice_number'], 'invoice_date' => $row['invoice_date'],
        'due_date' => $row['due_date'], 'total' => $row['total_paise'], 'balance' => $row['balance'] + $current, 'current' => $current];
}
uasort($rows, static fn (array $a, array $b): int => [$a['invoice_date'], $a['invoice_number']] <=> [$b['invoice_date'], $b['invoice_number']]);
$allocRows = array_values($rows);
?>
<div class="page-heading workbench-heading bill-doc-heading">
    <div>
        <h1><?= e($r['receipt_number']) ?> <?php if (!$active): ?><span class="chip">Cancelled</span><?php elseif ($r['unallocated'] > 0): ?><span class="chip chip-sky">On account <?= e($inr($r['unallocated'])) ?></span><?php else: ?><span class="chip chip-emerald"><?php icon('CheckCircle2'); ?>Fully applied</span><?php endif; ?></h1>
        <p class="muted"><a href="<?= e($billingUrl('/clients/'.$r['client_id'])) ?>"><?= e($r['client_name']) ?></a> · <?= e(firmDate($r['receipt_date'], $firm)) ?></p>
    </div>
    <div class="workbench-actions">
        <a class="secondary-link" href="<?= e($billingUrl('/clients/'.$r['client_id'])) ?>"><?php icon('FileText'); ?> Client statement</a>
        <?php if ($active): ?><button type="button" class="btn-secondary" data-open-dialog="receipt-cancel"><?php icon('X'); ?> Cancel receipt</button><?php endif; ?>
    </div>
</div>
<?php if (!$active): ?>
    <div class="ff-alert ff-alert-error" role="note"><div><strong>Cancelled</strong> <?= e(firmDate($r['cancelled_at'], $firm, true)) ?>
        <?= $r['cancelled_by_name'] ? 'by '.e($r['cancelled_by_name']) : '' ?> — <?= e($r['cancel_reason']) ?>. Its allocations were reversed.</div></div>
<?php endif; ?>
<div class="bill-doc-grid">
    <div class="bill-main">
        <?php if ($active): ?>
            <form class="report-card bill-card" method="post" action="<?= e($billingApi('/receipts/'.$r['id'].'/allocate')) ?>" data-api-form data-method="POST" data-reload>
                <div class="bill-card-head"><h2><?php icon('ListChecks'); ?> Allocation</h2>
                    <button type="button" class="btn-sm" data-bill-auto-allocate><?php icon('RefreshCw'); ?> Auto-allocate oldest first</button></div>
                <div class="bill-card-body" data-bill-allocator data-credit="<?= e($r['credit']) ?>">
                    <?php require __DIR__.'/billing-allocation-table.php'; ?>
                    <div class="bill-submit"><button type="submit"><?php icon('CheckCircle2'); ?> Save allocation</button></div>
                    <p role="status" data-form-status></p>
                </div>
            </form>
        <?php else: ?>
            <section class="report-card bill-card"><p class="bill-card-empty muted">This receipt was cancelled; nothing is applied.</p></section>
        <?php endif; ?>
    </div>
    <aside class="bill-side">
        <section class="report-card bill-card">
            <div class="bill-card-head"><h2><?php icon('Banknote'); ?> Payment</h2></div>
            <dl class="bill-facts">
                <div><dt>Amount received</dt><dd><strong><?= e($dbInr($r['amount'])) ?></strong></dd></div>
                <div><dt>TDS deducted</dt><dd><?= e($dbInr($r['tds_amount'])) ?></dd></div>
                <div><dt>Mode</dt><dd><?= e(Billing::MODES[$r['mode']] ?? $r['mode']) ?><?= $r['cheque_number'] !== '' ? ' #'.e($r['cheque_number']) : '' ?>
                    <?= $r['cheque_date'] ? ' · '.e(firmDate($r['cheque_date'], $firm)) : '' ?></dd></div>
                <?php if ($r['reference'] !== ''): ?><div><dt>Reference</dt><dd><?= e($r['reference']) ?></dd></div><?php endif; ?>
                <div><dt>Applied</dt><dd><?= e($inr($r['allocated_paise'])) ?></dd></div>
                <div><dt>On account</dt><dd><?= e($inr($r['unallocated'])) ?></dd></div>
                <div><dt>Recorded</dt><dd><?= e(firmDate($r['created_at'], $firm, true)) ?><?= $r['created_by_name'] ? ' · '.e($r['created_by_name']) : '' ?></dd></div>
            </dl>
            <?php if ($r['notes'] !== ''): ?><p class="bill-notes preserve-lines"><?= e($r['notes']) ?></p><?php endif; ?>
        </section>
    </aside>
</div>
<?php if ($active) {
    workbenchDialog('receipt-cancel', 'Cancel '.$r['receipt_number'], content: static function () use ($r, $billingApi): void {
        actionStart($billingApi('/receipts/'.$r['id'].'/cancel'), attributes: ['class' => 'settings-form task-action', 'data-reset-on-close' => true]); ?>
        <p>The receipt stays on record as cancelled and every allocation it made is reversed, so those invoices show as due again.</p>
        <div class="reason-presets">
            <?php foreach (['Cheque bounced', 'Entered twice', 'Wrong client', 'Wrong amount — re-entering'] as $preset): ?>
                <button type="button" data-bill-preset="<?= e($preset) ?>"><?= e($preset) ?></button>
            <?php endforeach; ?>
        </div>
        <?php textField('Reason', 'reason', null, ['required' => true, 'minlength' => 3, 'maxlength' => 1000, 'rows' => 3]); ?>
        <div class="dialog-actions">
            <button type="button" data-close-dialog class="btn-secondary">Keep receipt</button>
            <button type="submit" class="btn-danger"><?php icon('X'); ?> Cancel receipt</button>
        </div>
        <?php actionEnd();
    });
} ?>
