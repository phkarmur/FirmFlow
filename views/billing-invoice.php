<?php
use FirmFlow\Billing;
use FirmFlow\BillingMoney;

$i = $invoice;
$isDraft = $i['status'] === 'draft';
$isIssued = $i['status'] === 'issued';
$rate = rtrim(rtrim($i['gst_rate'], '0'), '.');
$money = static fn (string $key): int => BillingMoney::fromDb($i[$key]);
?>
<div class="page-heading workbench-heading bill-doc-heading">
    <div>
        <h1><?= e($i['invoice_number'] ?? 'Draft invoice') ?> <?php $stateChip($i['state']); ?></h1>
        <p class="muted"><a href="<?= e($billingUrl('/clients/'.$i['client_id'])) ?>"><?= e($i['client_name']) ?></a>
            · <?= e(firmDate($i['invoice_date'], $firm)) ?> · due <?= e(firmDate($i['due_date'], $firm)) ?></p>
    </div>
    <div class="workbench-actions">
        <?php if ($isDraft): ?>
            <?php actionStart($billingApi('/invoices/'.$i['id']), 'DELETE', attributes: ['data-confirm' => 'Delete this draft? Its tasks go back to the unbilled list.',
                'data-reload' => false, 'data-redirect' => $billingUrl('/invoices'), 'class' => 'bill-inline-form']); ?>
                <button type="submit" class="btn-secondary"><?php icon('Trash2'); ?> Delete draft</button>
            <?php actionEnd(); ?>
            <a class="secondary-link" href="<?= e($billingUrl('/invoices/'.$i['id'].'/edit')) ?>"><?php icon('Pencil'); ?> Edit</a>
            <?php actionStart($billingApi('/invoices/'.$i['id'].'/issue'), attributes: ['data-confirm' => 'Issue this invoice? It gets the next number and its tasks are marked billed. Issued invoices cannot be edited.',
                'class' => 'bill-inline-form']); ?>
                <button type="submit"><?php icon('Send'); ?> Issue invoice</button>
            <?php actionEnd(); ?>
        <?php else: ?>
            <a class="secondary-link" href="<?= e($billingUrl('/invoices/'.$i['id'].'/print')) ?>" target="_blank" rel="noopener"><?php icon('Printer'); ?> Print / PDF</a>
            <?php if ($isIssued): ?>
                <button type="button" class="btn-secondary" data-open-dialog="invoice-cancel"><?php icon('X'); ?> Cancel invoice</button>
                <?php if ($i['balance'] > 0): ?>
                    <a class="action-link" href="<?= e($billingUrl('/receipts/new', ['client' => $i['client_id'], 'invoice' => $i['id']])) ?>"><?php icon('Wallet'); ?> Record payment</a>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
<?php if ($i['status'] === 'cancelled'): ?>
    <div class="ff-alert ff-alert-error" role="note"><div><strong>Cancelled</strong> <?= e(firmDate($i['cancelled_at'], $firm, true)) ?>
        <?= $i['cancelled_by_name'] ? 'by '.e($i['cancelled_by_name']) : '' ?> — <?= e($i['cancel_reason']) ?>. The number stays used.</div></div>
<?php elseif ($isDraft): ?>
    <div class="ff-alert ff-alert-warn" role="note"><div>This is a draft. It has no number yet and does not count towards outstanding until issued.
        <?php if (array_filter($i['lines'], static fn ($l) => BillingMoney::fromDb($l['amount']) <= 0)): ?><strong>Some lines have no amount — edit before issuing.</strong><?php endif; ?></div></div>
<?php endif; ?>
<div class="bill-doc-grid">
    <section class="report-card bill-card">
        <div class="bill-card-head"><h2><?php icon('FileText'); ?> Lines</h2>
            <span class="muted"><?= e(Billing::TAX_MODES[$i['tax_mode']] ?? $i['tax_mode']) ?><?= $i['tax_mode'] !== 'none' ? ' @ '.e($rate).'%' : '' ?>
                · Place of supply <?= e(BillingMoney::stateName($i['place_of_supply']) ?: '—') ?></span></div>
        <div class="table-scroll"><table class="bill-table">
            <thead><tr><th scope="col">#</th><th scope="col">Description</th><th scope="col">SAC</th><th scope="col">Task</th><th scope="col" class="num">Amount</th></tr></thead>
            <tbody>
                <?php foreach ($i['lines'] as $line): ?>
                    <tr>
                        <td class="muted"><?= e($line['position']) ?></td>
                        <td><?= e($line['description']) ?><?php if (!$line['is_taxable']): ?> <span class="chip chip-outline">Non-taxable</span><?php endif; ?></td>
                        <td class="chip-mono"><?= e($line['sac'] ?: '—') ?></td>
                        <td><?php if ($line['task_id'] && $line['task_number']): ?><a class="task-number" href="<?= e($http->url('/tasks/'.$line['task_id'])) ?>"><?= e($line['task_number']) ?></a><?php else: ?><span class="muted">—</span><?php endif; ?></td>
                        <td class="num"><?= e($dbInr($line['amount'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
        <dl class="bill-totals">
            <div><dt>Fees (taxable)</dt><dd><?= e($inr($money('subtotal') - $money('non_taxable'))) ?></dd></div>
            <?php if ($money('discount')): ?><div><dt>Discount</dt><dd>− <?= e($inr($money('discount'))) ?></dd></div><?php endif; ?>
            <div><dt>Taxable value</dt><dd><?= e($inr($money('taxable_value'))) ?></dd></div>
            <?php if ($i['tax_mode'] === 'intra'): ?>
                <div><dt>CGST @ <?= e(rtrim(rtrim(BillingMoney::toDb(intdiv(BillingMoney::rateHundredths($i['gst_rate']), 2)), '0'), '.')) ?>%</dt><dd><?= e($inr($money('cgst'))) ?></dd></div>
                <div><dt>SGST @ <?= e(rtrim(rtrim(BillingMoney::toDb(intdiv(BillingMoney::rateHundredths($i['gst_rate']), 2)), '0'), '.')) ?>%</dt><dd><?= e($inr($money('sgst'))) ?></dd></div>
            <?php elseif ($i['tax_mode'] === 'inter'): ?>
                <div><dt>IGST @ <?= e($rate) ?>%</dt><dd><?= e($inr($money('igst'))) ?></dd></div>
            <?php endif; ?>
            <?php if ($money('non_taxable')): ?><div><dt>Reimbursements (non-taxable)</dt><dd><?= e($inr($money('non_taxable'))) ?></dd></div><?php endif; ?>
            <div class="bill-total-row"><dt>Invoice total</dt><dd><?= e($inr($money('total'))) ?></dd></div>
            <?php if ($isIssued): ?>
                <div><dt>Received incl. TDS</dt><dd>− <?= e($inr($money('settled'))) ?></dd></div>
                <div class="bill-total-row<?= $i['balance'] > 0 ? ' bill-due' : '' ?>"><dt>Balance due</dt><dd><?= e($inr($i['balance'])) ?></dd></div>
            <?php endif; ?>
        </dl>
        <p class="bill-words muted"><?= e(BillingMoney::words($money('total'))) ?></p>
    </section>
    <aside class="bill-side">
        <section class="report-card bill-card">
            <div class="bill-card-head"><h2><?php icon('Building2'); ?> Bill to</h2></div>
            <dl class="bill-facts">
                <div><dt>Client</dt><dd><?= e($i['client_name']) ?></dd></div>
                <div><dt>GSTIN</dt><dd><?= $i['client_gstin'] !== '' ? '<span class="chip chip-mono chip-outline">'.e($i['client_gstin']).'</span>' : 'Unregistered' ?></dd></div>
                <div><dt>State</dt><dd><?= e(BillingMoney::stateName($i['client_state_code']) ?: '—') ?></dd></div>
                <?php if (trim($i['client_address']) !== ''): ?><div><dt>Address</dt><dd class="preserve-lines"><?= e($i['client_address']) ?></dd></div><?php endif; ?>
                <div><dt>Terms</dt><dd><?= e($i['payment_terms_days']) ?> days</dd></div>
                <?php if ($i['issued_at']): ?><div><dt>Issued</dt><dd><?= e(firmDate($i['issued_at'], $firm, true)) ?><?= $i['issued_by_name'] ? ' · '.e($i['issued_by_name']) : '' ?></dd></div><?php endif; ?>
            </dl>
            <?php if ($i['notes'] !== ''): ?><p class="bill-notes preserve-lines"><?= e($i['notes']) ?></p><?php endif; ?>
        </section>
        <?php if (!$isDraft): ?>
            <section class="report-card bill-card">
                <div class="bill-card-head"><h2><?php icon('Wallet'); ?> Payments</h2></div>
                <?php if (!$i['allocations']): ?>
                    <p class="bill-card-empty muted">No payments applied yet.</p>
                <?php else: ?>
                    <ul class="bill-payments">
                        <?php foreach ($i['allocations'] as $row): ?>
                            <li><a href="<?= e($billingUrl('/receipts/'.$row['receipt_id'])) ?>"><?= e($row['receipt_number']) ?></a>
                                <span class="muted"><?= e(firmDate($row['receipt_date'], $firm)) ?> · <?= e(Billing::MODES[$row['mode']] ?? $row['mode']) ?>
                                    <?= BillingMoney::fromDb($row['tds_amount']) > 0 ? ' · incl. TDS' : '' ?></span>
                                <strong><?= e($dbInr($row['amount'])) ?></strong></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </aside>
</div>
<?php if ($isIssued) {
    workbenchDialog('invoice-cancel', 'Cancel '.$i['invoice_number'], content: static function () use ($i, $billingApi): void {
        actionStart($billingApi('/invoices/'.$i['id'].'/cancel'), attributes: ['class' => 'settings-form task-action', 'data-reset-on-close' => true]); ?>
        <p>Cancelling keeps the number <strong><?= e($i['invoice_number']) ?></strong> used, puts its tasks back on the unbilled list<?= $i['allocations'] ? ', and turns payments already applied into on-account advances' : '' ?>.</p>
        <div class="reason-presets" data-bill-presets>
            <?php foreach (['Raised in error', 'Wrong client', 'Fee revised — reissue', 'Duplicate invoice'] as $preset): ?>
                <button type="button" data-bill-preset="<?= e($preset) ?>"><?= e($preset) ?></button>
            <?php endforeach; ?>
        </div>
        <?php textField('Reason', 'reason', null, ['required' => true, 'minlength' => 3, 'maxlength' => 1000, 'rows' => 3]); ?>
        <div class="dialog-actions">
            <button type="button" data-close-dialog class="btn-secondary">Keep invoice</button>
            <button type="submit" class="btn-danger"><?php icon('X'); ?> Cancel invoice</button>
        </div>
        <?php actionEnd();
    });
} ?>
