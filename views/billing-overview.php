<?php
$o = $overview;
$tiles = [
    ['outstanding', 'Total outstanding', $inr($o['outstanding']), $o['open_invoices'].' open invoice'.($o['open_invoices'] === 1 ? '' : 's'), 'Wallet', $billingUrl('/invoices', ['status' => 'open'])],
    ['overdue', 'Overdue', $inr($o['overdue']), 'Past the due date', 'AlertTriangle', $billingUrl('/invoices', ['status' => 'overdue'])],
    ['unbilled', 'Unbilled completed tasks', (string) $o['unbilled'], $o['drafts'] ? $o['drafts'].' draft invoice'.($o['drafts'] === 1 ? '' : 's').' pending' : 'Ready to invoice', 'Hourglass', $billingUrl('/unbilled')],
    ['collected', 'Collected this month', $inr($o['collected']), $o['collected_tds'] ? '+ '.$inr($o['collected_tds']).' TDS' : $o['receipts_this_month'].' receipt'.($o['receipts_this_month'] === 1 ? '' : 's'), 'Banknote', $billingUrl('/receipts', ['from' => substr($today, 0, 8).'01'])],
    ['invoiced', 'Invoiced FY '.$o['fy_label'], $inr($o['invoiced_fy']), $o['invoices_fy'].' invoice'.($o['invoices_fy'] === 1 ? '' : 's').' issued', 'Receipt', $billingUrl('/invoices', ['status' => 'issued'])],
];
$buckets = ['current' => 'Not due', 'd30' => '0–30', 'd60' => '31–60', 'd90' => '61–90', 'd90plus' => '90+'];
?>
<div class="bill-tiles">
    <?php foreach ($tiles as [$metric, $label, $value, $hint, $glyph, $link]): ?>
        <a class="bill-tile" data-metric="<?= e($metric) ?>" href="<?= e($link) ?>">
            <span class="bill-tile-label"><?= e($label) ?></span>
            <span class="bill-tile-icon"><?php icon($glyph); ?></span>
            <strong><?= e($value) ?></strong>
            <small><?= e($hint) ?> →</small>
        </a>
    <?php endforeach; ?>
</div>
<?php if (($settings['firm_gstin'] === '' && (int) $settings['gst_registered']) || $settings['address'] === ''): ?>
    <div class="ff-alert ff-alert-warn bill-setup-note" role="note">
        <div><?php icon('AlertTriangle'); ?> Add your firm's GSTIN, state, address and bank details so they print on invoices.
            <a href="<?= e($billingUrl('/settings')) ?>">Open billing settings</a></div>
    </div>
<?php endif; ?>
<div class="bill-overview-grid">
    <section class="report-card bill-card" aria-labelledby="ageing-title">
        <div class="bill-card-head">
            <h2 id="ageing-title"><?php icon('Clock'); ?> Ageing by client</h2>
            <span class="muted">Days past due date · as of <?= e(firmDate($today, $firm)) ?></span>
        </div>
        <?php if (!$o['ageing']): ?>
            <div class="empty-state"><?php icon('CheckCircle2'); ?><strong>Nothing outstanding</strong><span>Every issued invoice is fully paid.</span></div>
        <?php else: ?>
            <div class="table-scroll"><table class="bill-table bill-ageing">
                <thead><tr>
                    <th scope="col">Client</th>
                    <?php foreach ($buckets as $label): ?><th scope="col" class="num"><?= e($label) ?></th><?php endforeach; ?>
                    <th scope="col" class="num" title="Unallocated receipts held on account">Advance</th>
                    <th scope="col" class="num">Outstanding</th>
                </tr></thead>
                <tbody>
                    <?php foreach ($o['ageing'] as $row): ?>
                        <tr>
                            <th scope="row"><a href="<?= e($billingUrl('/clients/'.$row['client_id'])) ?>"><?= e($row['client_name']) ?></a>
                                <small class="muted"><?= e($row['invoices']) ?> invoice<?= $row['invoices'] === 1 ? '' : 's' ?></small></th>
                            <?php foreach ($buckets as $key => $label): ?>
                                <td class="num<?= $row[$key] ? ' bill-bucket-'.e($key) : ' bill-zero' ?>"><?= $row[$key] ? e($inr($row[$key], false)) : '—' ?></td>
                            <?php endforeach; ?>
                            <td class="num<?= $row['advance'] ? '' : ' bill-zero' ?>"><?= $row['advance'] ? e($inr($row['advance'], false)) : '—' ?></td>
                            <td class="num bill-strong"><?= e($inr($row['total'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot><tr>
                    <th scope="row">Total</th>
                    <?php foreach ($buckets as $key => $label): ?><td class="num"><?= e($inr($o['ageing_totals'][$key], false)) ?></td><?php endforeach; ?>
                    <td class="num"><?= e($inr($o['ageing_totals']['advance'], false)) ?></td>
                    <td class="num bill-strong"><?= e($inr($o['ageing_totals']['total'])) ?></td>
                </tr></tfoot>
            </table></div>
        <?php endif; ?>
    </section>
    <section class="report-card bill-card" aria-labelledby="debtors-title">
        <div class="bill-card-head">
            <h2 id="debtors-title"><?php icon('Building2'); ?> Top 10 debtors</h2>
        </div>
        <?php if (!$o['debtors']): ?>
            <p class="bill-card-empty muted">No balances due.</p>
        <?php else: ?>
            <?php $max = max(1, $o['debtors'][0]['total']); ?>
            <ol class="bill-debtors">
                <?php foreach ($o['debtors'] as $rank => $row): ?>
                    <li>
                        <a href="<?= e($billingUrl('/clients/'.$row['client_id'])) ?>">
                            <span class="bill-debtor-rank"><?= e($rank + 1) ?></span>
                            <span class="bill-debtor-name"><?= e($row['client_name']) ?>
                                <?php if ($row['oldest_due'] < $today): ?><small class="bill-late">Overdue since <?= e(firmDate($row['oldest_due'], $firm)) ?></small><?php endif; ?></span>
                            <strong><?= e($inr($row['total'])) ?></strong>
                            <span class="bill-debtor-bar" aria-hidden="true"><span style="width: <?= e(max(2, (int) round($row['total'] * 100 / $max))) ?>%"></span></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
</div>
