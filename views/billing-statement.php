<?php
use FirmFlow\BillingMoney;

$s = $statement;
$rangeQuery = array_filter(['from' => $from, 'to' => $to]);
$typeLabels = ['invoice' => ['Invoice', 'chip-blue'], 'receipt' => ['Receipt', 'chip-emerald'], 'tds' => ['TDS credit', 'chip-purple']];
?>
<div class="page-heading workbench-heading bill-doc-heading">
    <div>
        <h1><?= e($client['name']) ?></h1>
        <p class="muted">Client statement<?= $client['gstin'] !== '' ? ' · GSTIN '.e($client['gstin']) : '' ?></p>
    </div>
    <div class="workbench-actions">
        <a class="secondary-link" href="<?= e($billingUrl('/clients/'.$client['id'].'/print', $rangeQuery)) ?>" target="_blank" rel="noopener"><?php icon('Printer'); ?> Print</a>
        <a class="secondary-link" href="<?= e($billingApi('/clients/'.$client['id'].'/statement').'?'.http_build_query(['export' => 'csv'] + $rangeQuery)) ?>"><?php icon('Download'); ?> CSV</a>
        <a class="secondary-link" href="<?= e($billingUrl('/receipts/new', ['client' => $client['id']])) ?>"><?php icon('Wallet'); ?> Record receipt</a>
        <a class="action-link" href="<?= e($billingUrl('/invoices/new', ['client' => $client['id']])) ?>"><?php icon('Plus'); ?> New invoice</a>
    </div>
</div>
<div class="bill-statement-summary">
    <?php foreach ([['Opening', $s['opening'], ''], ['Invoiced', $s['debits'], ''], ['Received + TDS', $s['credits'], ''],
        ['Closing balance', $s['closing'], $s['closing'] > 0 ? 'bill-due' : ''], ['Unapplied advance', $s['advance'], '']] as [$label, $value, $class]): ?>
        <div class="<?= e($class) ?>"><span><?= e($label) ?></span><strong><?= e($inr($value)) ?></strong></div>
    <?php endforeach; ?>
</div>
<section class="report-card bill-card">
    <form class="report-filters bill-filters" method="get" action="<?= e($billingUrl('/clients/'.$client['id'])) ?>">
        <?php inputField('From', 'from', $from, ['type' => 'date']); ?>
        <?php inputField('To', 'to', $to, ['type' => 'date']); ?>
        <button type="submit" class="btn-sm btn-primary"><?php icon('Filter'); ?> Apply</button>
        <?php if ($rangeQuery): ?><a class="btn btn-sm btn-ghost" href="<?= e($billingUrl('/clients/'.$client['id'])) ?>"><?php icon('X'); ?> All dates</a><?php endif; ?>
    </form>
    <div class="table-scroll"><table class="bill-table bill-ledger">
        <thead><tr><th scope="col">Date</th><th scope="col">Type</th><th scope="col">Reference</th><th scope="col">Particulars</th>
            <th scope="col" class="num">Debit</th><th scope="col" class="num">Credit</th><th scope="col" class="num">Balance</th></tr></thead>
        <tbody>
            <tr class="bill-ledger-opening"><td><?= $from ? e(firmDate($from, $firm)) : '' ?></td><td></td><td></td><td>Opening balance</td><td></td><td></td>
                <td class="num"><?= e($inr($s['opening'])) ?></td></tr>
            <?php if (!$s['rows']): ?>
                <tr><td colspan="7" class="report-empty muted">No invoices or receipts in this period.</td></tr>
            <?php endif; ?>
            <?php foreach ($s['rows'] as $row): ?>
                <?php [$label, $class] = $typeLabels[$row['type']]; ?>
                <tr>
                    <td><?= e(firmDate($row['date'], $firm)) ?></td>
                    <td><span class="chip <?= e($class) ?>"><?= e($label) ?></span></td>
                    <td><a class="bill-doc-number" href="<?= e($billingUrl(($row['type'] === 'invoice' ? '/invoices/' : '/receipts/').$row['id'])) ?>"><?= e($row['reference']) ?></a></td>
                    <td><?= e($row['description']) ?><?php if (isset($row['due_date'])): ?> <small class="muted">· due <?= e(firmDate($row['due_date'], $firm)) ?></small><?php endif; ?></td>
                    <td class="num"><?= $row['debit'] ? e($inr($row['debit'], false)) : '' ?></td>
                    <td class="num"><?= $row['credit'] ? e($inr($row['credit'], false)) : '' ?></td>
                    <td class="num bill-strong"><?= e($inr($row['balance'])) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th scope="row" colspan="4">Closing balance</th><td class="num"><?= e($inr($s['debits'], false)) ?></td>
            <td class="num"><?= e($inr($s['credits'], false)) ?></td><td class="num bill-strong"><?= e($inr($s['closing'])) ?></td></tr></tfoot>
    </table></div>
</section>
<?php if ($s['open_invoices']): ?>
    <section class="report-card bill-card">
        <div class="bill-card-head"><h2><?php icon('AlertTriangle'); ?> Open invoices</h2></div>
        <div class="table-scroll"><table class="bill-table">
            <thead><tr><th scope="col">Invoice</th><th scope="col">Date</th><th scope="col">Due</th><th scope="col" class="num">Days past due</th>
                <th scope="col" class="num">Total</th><th scope="col" class="num">Balance</th></tr></thead>
            <tbody>
                <?php foreach ($s['open_invoices'] as $row): ?>
                    <?php $late = (int) (new DateTimeImmutable($row['due_date']))->diff(new DateTimeImmutable($today))->format('%r%a'); ?>
                    <tr>
                        <td><a class="bill-doc-number" href="<?= e($billingUrl('/invoices/'.$row['id'])) ?>"><?= e($row['invoice_number']) ?></a></td>
                        <td><?= e(firmDate($row['invoice_date'], $firm)) ?></td>
                        <td><?= e(firmDate($row['due_date'], $firm)) ?></td>
                        <td class="num"><?= $late > 0 ? '<span class="chip '.($late > 60 ? 'chip-rose' : 'chip-amber').'">'.e($late).'</span>' : '<span class="muted">Not due</span>' ?></td>
                        <td class="num"><?= e($inr($row['total_paise'])) ?></td>
                        <td class="num bill-strong"><?= e($inr($row['balance'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
<?php endif; ?>
