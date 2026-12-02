<?php
use FirmFlow\Billing;
use FirmFlow\BillingMoney;

$q = static fn (string $key): string => is_string($_GET[$key] ?? null) ? $_GET[$key] : '';
$pageUrl = static fn (int $page): string => $billingUrl('/receipts', array_filter(array_replace($_GET, ['page' => $page > 1 ? $page : null])));
?>
<section class="report-card bill-card">
    <form class="report-filters bill-filters" method="get" action="<?= e($billingUrl('/receipts')) ?>">
        <label class="bill-search"><span class="visually-hidden">Search</span><?php icon('Search'); ?>
            <input type="search" name="search" value="<?= e($q('search')) ?>" placeholder="Receipt number, client or reference"></label>
        <?php selectField('Status', 'status', ['' => 'All', 'active' => 'Active', 'cancelled' => 'Cancelled'], $q('status')); ?>
        <?php selectField('Client', 'client', ['' => 'All clients'] + array_column($clients, 'name', 'id'), $q('client')); ?>
        <?php inputField('From', 'from', $q('from'), ['type' => 'date']); ?>
        <?php inputField('To', 'to', $q('to'), ['type' => 'date']); ?>
        <button type="submit" class="btn-sm btn-primary"><?php icon('Filter'); ?> Apply</button>
        <?php if (array_filter([$q('search'), $q('status'), $q('client'), $q('from'), $q('to')])): ?>
            <a class="btn btn-sm btn-ghost" href="<?= e($billingUrl('/receipts')) ?>"><?php icon('X'); ?> Clear</a>
        <?php endif; ?>
    </form>
    <p class="bill-summary-line">
        <span><strong><?= e($listing['count']) ?></strong> receipt<?= $listing['count'] === 1 ? '' : 's' ?></span>
        <span>Received <strong><?= e($inr($listing['sum_amount'])) ?></strong></span>
        <span>TDS <strong><?= e($inr($listing['sum_tds'])) ?></strong></span>
    </p>
    <?php if (!$listing['rows']): ?>
        <div class="empty-state"><?php icon('Wallet'); ?><strong>No receipts</strong>
            <span><a href="<?= e($billingUrl('/receipts/new')) ?>">Record a payment</a> when a client pays.</span></div>
    <?php else: ?>
        <div class="table-scroll"><table class="bill-table">
            <thead><tr>
                <th scope="col">Receipt</th><th scope="col">Date</th><th scope="col">Client</th><th scope="col">Mode</th>
                <th scope="col" class="num">Amount</th><th scope="col" class="num">TDS</th><th scope="col">Applied to</th><th scope="col" class="num">On account</th>
            </tr></thead>
            <tbody>
                <?php foreach ($listing['rows'] as $row): ?>
                    <?php $left = $row['status'] === 'active' ? BillingMoney::fromDb($row['amount']) + BillingMoney::fromDb($row['tds_amount']) - BillingMoney::fromDb($row['allocated']) : 0; ?>
                    <tr<?= $row['status'] === 'cancelled' ? ' class="bill-row-cancelled"' : '' ?>>
                        <td><a class="bill-doc-number" href="<?= e($billingUrl('/receipts/'.$row['id'])) ?>"><?= e($row['receipt_number']) ?></a>
                            <?php if ($row['status'] === 'cancelled'): ?> <span class="chip">Cancelled</span><?php endif; ?></td>
                        <td><?= e(firmDate($row['receipt_date'], $firm)) ?></td>
                        <td><a href="<?= e($billingUrl('/clients/'.$row['client_id'])) ?>"><?= e($row['client_name']) ?></a></td>
                        <td><?= e(Billing::MODES[$row['mode']] ?? $row['mode']) ?><?php if ($row['cheque_number'] !== ''): ?> <small class="muted">#<?= e($row['cheque_number']) ?></small><?php endif; ?>
                            <?php if ($row['reference'] !== ''): ?><small class="muted"> · <?= e($row['reference']) ?></small><?php endif; ?></td>
                        <td class="num"><?= e($dbInr($row['amount'])) ?></td>
                        <td class="num"><?= BillingMoney::fromDb($row['tds_amount']) ? e($dbInr($row['tds_amount'])) : '<span class="muted">—</span>' ?></td>
                        <td class="bill-applied"><?= e($row['invoice_numbers'] ?? '') ?: '<span class="muted">—</span>' ?></td>
                        <td class="num"><?= $left > 0 ? '<span class="chip chip-sky">'.e($inr($left)).'</span>' : '<span class="muted">—</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php if ($listing['pages'] > 1): ?>
            <nav class="pagination" aria-label="Receipt pages">
                <span><?= e($listing['count']) ?> receipts</span>
                <span class="report-pager">
                    <?php if ($listing['page'] > 1): ?><a href="<?= e($pageUrl($listing['page'] - 1)) ?>">Previous</a><?php endif; ?>
                    <span>Page <?= e($listing['page']) ?> of <?= e($listing['pages']) ?></span>
                    <?php if ($listing['page'] < $listing['pages']): ?><a href="<?= e($pageUrl($listing['page'] + 1)) ?>">Next</a><?php endif; ?>
                </span>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
