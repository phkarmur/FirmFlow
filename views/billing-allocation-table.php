<?php
/**
 * Allocation grid shared by the new-receipt form and the receipt page.
 * $allocRows: list of [id, invoice_number, invoice_date, due_date, total (paise), balance (paise available to this receipt), current (paise)].
 */
use FirmFlow\BillingMoney;
?>
<input type="hidden" name="allocations" value="[]" data-json data-bill-allocations>
<?php if (!$allocRows): ?>
    <p class="bill-card-empty muted">No open invoices for this client. The full amount stays on account as an advance.</p>
<?php else: ?>
    <div class="table-scroll"><table class="bill-table bill-lines">
        <thead><tr><th scope="col">Invoice</th><th scope="col">Date</th><th scope="col">Due</th><th scope="col" class="num">Total</th>
            <th scope="col" class="num">Balance</th><th scope="col" class="num">Apply (₹)</th></tr></thead>
        <tbody>
            <?php foreach ($allocRows as $row): ?>
                <tr data-bill-alloc-row>
                    <td><a class="bill-doc-number" href="<?= e($billingUrl('/invoices/'.$row['id'])) ?>" target="_blank" rel="noopener"><?= e($row['invoice_number']) ?></a></td>
                    <td><?= e(firmDate($row['invoice_date'], $firm)) ?></td>
                    <td<?= $row['due_date'] < $today ? ' class="bill-late"' : '' ?>><?= e(firmDate($row['due_date'], $firm)) ?></td>
                    <td class="num"><?= e($inr($row['total'])) ?></td>
                    <td class="num"><?= e($inr($row['balance'])) ?></td>
                    <td class="num"><input type="text" inputmode="decimal" class="bill-amount" data-bill-alloc data-invoice-id="<?= e($row['id']) ?>"
                        data-balance="<?= e($row['balance']) ?>" value="<?= $row['current'] ? e(BillingMoney::toDb($row['current'])) : '' ?>"
                        aria-label="<?= e('Amount applied to '.$row['invoice_number']) ?>" placeholder="0.00"></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table></div>
<?php endif; ?>
<dl class="bill-totals bill-alloc-summary">
    <div><dt>Receipt + TDS</dt><dd data-alloc-total="credit">₹0.00</dd></div>
    <div><dt>Applied to invoices</dt><dd data-alloc-total="applied">₹0.00</dd></div>
    <div class="bill-total-row"><dt>On account (advance)</dt><dd data-alloc-total="left">₹0.00</dd></div>
</dl>
<p class="field-hint bill-alloc-warning" data-alloc-warning hidden></p>
