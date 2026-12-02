<?php
use FirmFlow\Billing;

$allocRows = array_map(static fn (array $row): array => ['id' => $row['id'], 'invoice_number' => $row['invoice_number'], 'invoice_date' => $row['invoice_date'],
    'due_date' => $row['due_date'], 'total' => $row['total_paise'], 'balance' => $row['balance'], 'current' => 0], $open);
$outstanding = array_sum(array_column($open, 'balance'));
$focusBalance = 0;
foreach ($open as $row) {
    if ($row['id'] === $focusInvoice) {
        $focusBalance = $row['balance'];
    }
}
?>
<div class="page-heading workbench-heading bill-doc-heading">
    <div>
        <h1>Record receipt</h1>
        <p class="muted">Money received from a client, with any TDS they deducted. Unapplied money stays on account.</p>
    </div>
</div>
<?php if (!$client): ?>
    <section class="report-card bill-card bill-client-pick">
        <form method="get" action="<?= e($billingUrl('/receipts/new')) ?>" class="bill-filters report-filters">
            <?php selectField('Client', 'client', ['' => 'Choose a client…'] + array_column($clients, 'name', 'id'), null, ['required' => true, 'data-bill-autosubmit' => true]); ?>
            <button type="submit" class="btn-sm btn-primary">Continue</button>
        </form>
    </section>
<?php else: ?>
<form class="bill-receipt-form" method="post" action="<?= e($billingApi('/receipts')) ?>" data-api-form data-method="POST"
    data-bill-receipt data-bill-redirect="<?= e($billingUrl('/receipts/')) ?>">
    <input type="hidden" name="client_id" value="<?= e($client['id']) ?>">
    <div class="bill-doc-grid">
        <div class="bill-main">
            <section class="report-card bill-card">
                <div class="bill-card-head">
                    <h2><?php icon('Building2'); ?> <?= e($client['name']) ?></h2>
                    <span class="muted">Outstanding <?= e($inr($outstanding)) ?> · <a href="<?= e($billingUrl('/receipts/new')) ?>">Change client</a></span>
                </div>
                <div class="bill-fields">
                    <?php inputField('Receipt date', 'receipt_date', $today, ['type' => 'date', 'required' => true, 'max' => $today]); ?>
                    <?php inputField('Amount received (₹)', 'amount', $focusBalance ? \FirmFlow\BillingMoney::toDb($focusBalance) : '', ['inputmode' => 'decimal', 'required' => true, 'placeholder' => '0.00', 'data-bill-amount' => true, 'autofocus' => true]); ?>
                    <?php inputField('TDS deducted (₹)', 'tds_amount', '', ['inputmode' => 'decimal', 'placeholder' => '0.00', 'data-bill-tds' => true]); ?>
                </div>
                <p class="field-hint">TDS under section 194J deducted by the client also settles the invoice. Record the net amount received above and the TDS here.</p>
                <div class="bill-fields">
                    <?php selectField('Mode', 'mode', Billing::MODES, 'bank_transfer', ['data-bill-mode' => true]); ?>
                    <?php inputField('Cheque number', 'cheque_number', '', ['maxlength' => 20, 'data-bill-cheque' => true]); ?>
                    <?php inputField('Cheque date', 'cheque_date', '', ['type' => 'date', 'data-bill-cheque' => true]); ?>
                    <?php inputField('Reference', 'reference', '', ['maxlength' => 100, 'placeholder' => 'UTR / UPI ref / bank']); ?>
                </div>
                <?php textField('Notes', 'notes', '', ['rows' => 2, 'maxlength' => 2000]); ?>
            </section>
            <section class="report-card bill-card">
                <div class="bill-card-head"><h2><?php icon('ListChecks'); ?> Apply to invoices</h2>
                    <button type="button" class="btn-sm" data-bill-auto-allocate><?php icon('RefreshCw'); ?> Auto-allocate oldest first</button></div>
                <div class="bill-card-body" data-bill-allocator data-auto="1" data-focus="<?= e($focusInvoice ?? '') ?>">
                    <?php require __DIR__.'/billing-allocation-table.php'; ?>
                </div>
            </section>
        </div>
        <aside class="bill-side">
            <section class="report-card bill-card bill-sticky">
                <div class="bill-card-head"><h2><?php icon('Wallet'); ?> Save</h2></div>
                <p class="muted bill-card-empty">A receipt number is assigned on save. Allocations can be changed later from the receipt.</p>
                <div class="bill-submit"><button type="submit"><?php icon('CheckCircle2'); ?> Save receipt</button></div>
                <p role="status" data-form-status></p>
            </section>
        </aside>
    </div>
</form>
<?php endif; ?>
