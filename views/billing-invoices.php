<?php
$q = static fn (string $key): string => is_string($_GET[$key] ?? null) ? $_GET[$key] : '';
$statusOptions = ['' => 'All invoices', 'draft' => 'Drafts', 'open' => 'Unpaid & part-paid', 'overdue' => 'Overdue',
    'partially_paid' => 'Partially paid', 'paid' => 'Paid', 'issued' => 'All issued', 'cancelled' => 'Cancelled'];
$pageUrl = static fn (int $page): string => $billingUrl('/invoices', array_filter(array_replace($_GET, ['page' => $page > 1 ? $page : null])));
?>
<section class="report-card bill-card">
    <form class="report-filters bill-filters" method="get" action="<?= e($billingUrl('/invoices')) ?>">
        <label class="bill-search"><span class="visually-hidden">Search</span><?php icon('Search'); ?>
            <input type="search" name="search" value="<?= e($q('search')) ?>" placeholder="Invoice number or client"></label>
        <?php selectField('Status', 'status', $statusOptions, $q('status')); ?>
        <?php selectField('Client', 'client', ['' => 'All clients'] + array_column($clients, 'name', 'id'), $q('client')); ?>
        <?php inputField('From', 'from', $q('from'), ['type' => 'date']); ?>
        <?php inputField('To', 'to', $q('to'), ['type' => 'date']); ?>
        <button type="submit" class="btn-sm btn-primary"><?php icon('Filter'); ?> Apply</button>
        <?php if (array_filter([$q('search'), $q('status'), $q('client'), $q('from'), $q('to')])): ?>
            <a class="btn btn-sm btn-ghost" href="<?= e($billingUrl('/invoices')) ?>"><?php icon('X'); ?> Clear</a>
        <?php endif; ?>
    </form>
    <p class="bill-summary-line">
        <span><strong><?= e($listing['count']) ?></strong> invoice<?= $listing['count'] === 1 ? '' : 's' ?></span>
        <span>Issued value <strong><?= e($inr($listing['sum_total'])) ?></strong></span>
        <span>Balance due <strong><?= e($inr($listing['sum_balance'])) ?></strong></span>
    </p>
    <?php if (!$listing['rows']): ?>
        <div class="empty-state"><?php icon('Receipt'); ?><strong>No invoices</strong>
            <span>Create one from the <a href="<?= e($billingUrl('/unbilled')) ?>">unbilled list</a> or start a <a href="<?= e($billingUrl('/invoices/new')) ?>">new invoice</a>.</span></div>
    <?php else: ?>
        <div class="table-scroll"><table class="bill-table">
            <thead><tr>
                <th scope="col">Invoice</th><th scope="col">Date</th><th scope="col">Client</th><th scope="col">Due</th>
                <th scope="col" class="num">Total</th><th scope="col" class="num">Balance</th><th scope="col">Status</th>
                <th scope="col"><span class="visually-hidden">Actions</span></th>
            </tr></thead>
            <tbody>
                <?php foreach ($listing['rows'] as $row): ?>
                    <tr<?= $row['status'] === 'cancelled' ? ' class="bill-row-cancelled"' : '' ?>>
                        <td><a class="bill-doc-number" href="<?= e($billingUrl('/invoices/'.$row['id'])) ?>"><?= e($row['invoice_number'] ?? 'Draft') ?></a></td>
                        <td><?= e(firmDate($row['invoice_date'], $firm)) ?></td>
                        <td><a href="<?= e($billingUrl('/clients/'.$row['client_id'])) ?>"><?= e($row['client_name']) ?></a></td>
                        <td<?= $row['state'] === 'overdue' ? ' class="bill-late"' : '' ?>><?= e(firmDate($row['due_date'], $firm)) ?></td>
                        <td class="num"><?= e($dbInr($row['total'])) ?></td>
                        <td class="num"><?= $row['status'] === 'issued' ? e($inr($row['balance'])) : '<span class="muted">—</span>' ?></td>
                        <td><?php $stateChip($row['state']); ?></td>
                        <td class="bill-row-actions">
                            <?php if ($row['status'] !== 'draft'): ?>
                                <a class="btn btn-icon" href="<?= e($billingUrl('/invoices/'.$row['id'].'/print')) ?>" target="_blank" rel="noopener" title="Print" aria-label="<?= e('Print '.$row['invoice_number']) ?>"><?php icon('Printer'); ?></a>
                            <?php else: ?>
                                <a class="btn btn-icon" href="<?= e($billingUrl('/invoices/'.$row['id'].'/edit')) ?>" title="Edit draft" aria-label="Edit draft"><?php icon('Pencil'); ?></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php if ($listing['pages'] > 1): ?>
            <nav class="pagination" aria-label="Invoice pages">
                <span><?= e($listing['count']) ?> invoices</span>
                <span class="report-pager">
                    <?php if ($listing['page'] > 1): ?><a href="<?= e($pageUrl($listing['page'] - 1)) ?>">Previous</a><?php endif; ?>
                    <span>Page <?= e($listing['page']) ?> of <?= e($listing['pages']) ?></span>
                    <?php if ($listing['page'] < $listing['pages']): ?><a href="<?= e($pageUrl($listing['page'] + 1)) ?>">Next</a><?php endif; ?>
                </span>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
