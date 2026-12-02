<?php
use FirmFlow\Billing;
use FirmFlow\BillingMoney;

$editing = $invoice !== null;
$registered = (bool) (int) $settings['gst_registered'];
$linesByTask = [];
$extraLines = [];
foreach ($editing ? $invoice['lines'] : [] as $line) {
    $line['task_id'] ? $linesByTask[$line['task_id']] = $line : $extraLines[] = $line;
}
$amountValue = static fn (int $paise): string => $paise ? BillingMoney::toDb($paise) : '';
$defaultSac = (string) $settings['default_sac'];
$invoiceDate = $editing ? $invoice['invoice_date'] : $today;
$terms = $editing ? (int) $invoice['payment_terms_days'] : (int) $settings['payment_terms_days'];
$dueDate = $editing ? $invoice['due_date'] : (new DateTimeImmutable($today))->modify("+{$terms} days")->format('Y-m-d');
$gstRate = $editing && $invoice['tax_mode'] !== 'none' ? $invoice['gst_rate'] : $settings['default_gst_rate'];
$gstChoice = $editing ? ($invoice['tax_mode'] === 'none' ? 'none' : 'auto') : ($registered ? 'auto' : 'none');
?>
<div class="page-heading workbench-heading bill-doc-heading">
    <div>
        <h1><?= e($title) ?></h1>
        <p class="muted">Pick completed, unbilled tasks and add any reimbursements. The number is assigned when you issue.</p>
    </div>
</div>
<?php if (!$client): ?>
    <section class="report-card bill-card bill-client-pick">
        <form method="get" action="<?= e($billingUrl('/invoices/new')) ?>" class="bill-filters report-filters">
            <?php selectField('Client', 'client', ['' => 'Choose a client…'] + array_column($clients, 'name', 'id'), null, ['required' => true, 'data-bill-autosubmit' => true]); ?>
            <button type="submit" class="btn-sm btn-primary">Continue</button>
        </form>
        <p class="bill-card-empty muted">Or start from the <a href="<?= e($billingUrl('/unbilled')) ?>">unbilled list</a> to pick tasks across clients.</p>
    </section>
<?php else: ?>
<form class="bill-invoice-form" method="post" action="<?= e($billingApi($editing ? '/invoices/'.$invoice['id'] : '/invoices')) ?>"
    data-api-form data-method="<?= $editing ? 'PUT' : 'POST' ?>" data-bill-invoice data-bill-redirect="<?= e($billingUrl('/invoices/')) ?>"
    data-tax-mode="<?= e($taxPreview[0]) ?>">
    <?php if (!$editing): ?><input type="hidden" name="client_id" value="<?= e($client['id']) ?>"><?php endif; ?>
    <input type="hidden" name="lines" value="[]" data-json data-bill-lines>
    <input type="hidden" name="then_issue" value="0" data-bill-issue-flag>
    <div class="bill-doc-grid">
        <div class="bill-main">
            <section class="report-card bill-card">
                <div class="bill-card-head">
                    <h2><?php icon('Building2'); ?> <?= e($client['name']) ?></h2>
                    <span class="muted">
                        <?= $client['gstin'] !== '' ? '<span class="chip chip-mono chip-outline">'.e($client['gstin']).'</span>' : 'Unregistered client' ?>
                        · <?= e(BillingMoney::stateName($client['state_code'] !== '' ? $client['state_code'] : Billing::gstinState($client['gstin'])) ?: 'State unknown') ?>
                        <?php if (!$editing): ?> · <a href="<?= e($billingUrl('/invoices/new')) ?>">Change client</a><?php endif; ?>
                    </span>
                </div>
                <h3 class="bill-subhead">Completed, unbilled tasks</h3>
                <?php if (!$available): ?>
                    <p class="bill-card-empty muted">This client has no completed, unbilled tasks. Add free-text lines below.</p>
                <?php else: ?>
                    <div class="table-scroll"><table class="bill-table bill-lines">
                        <thead><tr><th scope="col" class="bill-check"><span class="visually-hidden">Include</span></th><th scope="col">Task</th>
                            <th scope="col">Description</th><th scope="col">SAC</th><th scope="col" class="num">Amount (₹)</th></tr></thead>
                        <tbody>
                            <?php foreach ($available as $task): ?>
                                <?php
                                $line = $linesByTask[$task['id']] ?? null;
                                $elsewhere = $task['draft_invoice_id'] && (!$editing || $task['draft_invoice_id'] !== $invoice['id']);
                                $checked = $line !== null || (!$editing && in_array($task['id'], $preselect, true));
                                ?>
                                <tr data-bill-line data-task-id="<?= e($task['id']) ?>"<?= $elsewhere ? ' class="bill-row-muted"' : '' ?>>
                                    <td class="bill-check"><input type="checkbox" data-bill-include aria-label="<?= e('Include '.$task['task_number']) ?>"<?= $checked && !$elsewhere ? ' checked' : '' ?><?= $elsewhere ? ' disabled' : '' ?>></td>
                                    <td><a class="task-number" href="<?= e($http->url('/tasks/'.$task['id'])) ?>" target="_blank" rel="noopener"><?= e($task['task_number']) ?></a>
                                        <small class="muted"><?= e(firmDate($task['completed_at'], $firm)) ?></small>
                                        <?php if ($elsewhere): ?><a class="chip chip-outline" href="<?= e($billingUrl('/invoices/'.$task['draft_invoice_id'])) ?>">On another draft</a><?php endif; ?></td>
                                    <td><input type="text" data-field="description" maxlength="500" aria-label="Description"
                                        value="<?= e($line['description'] ?? Billing::taskDescription($task)) ?>"<?= $elsewhere ? ' disabled' : '' ?>></td>
                                    <td><input type="text" data-field="sac" inputmode="numeric" maxlength="8" class="bill-sac" aria-label="SAC"
                                        value="<?= e($line['sac'] ?? $defaultSac) ?>"<?= $elsewhere ? ' disabled' : '' ?>></td>
                                    <td class="num"><input type="text" data-field="amount" inputmode="decimal" class="bill-amount" aria-label="Amount" placeholder="0.00"
                                        value="<?= e($line ? $line['amount'] : $amountValue($task['suggested'])) ?>"<?= $elsewhere ? ' disabled' : '' ?>></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table></div>
                <?php endif; ?>
                <h3 class="bill-subhead">Other lines <small class="muted">— out-of-pocket expenses, filing fees paid on the client's behalf, or extra services</small></h3>
                <div class="table-scroll"><table class="bill-table bill-lines">
                    <thead><tr><th scope="col">Description</th><th scope="col">SAC</th><th scope="col">Taxable</th><th scope="col" class="num">Amount (₹)</th>
                        <th scope="col"><span class="visually-hidden">Remove</span></th></tr></thead>
                    <tbody data-bill-extra-lines>
                        <?php foreach ($extraLines as $line): ?>
                            <tr data-bill-line data-extra>
                                <td><input type="text" data-field="description" maxlength="500" aria-label="Description" value="<?= e($line['description']) ?>"></td>
                                <td><input type="text" data-field="sac" inputmode="numeric" maxlength="8" class="bill-sac" aria-label="SAC" value="<?= e($line['sac']) ?>"></td>
                                <td><input type="checkbox" data-field="is_taxable" aria-label="Taxable"<?= $line['is_taxable'] ? ' checked' : '' ?>></td>
                                <td class="num"><input type="text" data-field="amount" inputmode="decimal" class="bill-amount" aria-label="Amount" value="<?= e($line['amount']) ?>"></td>
                                <td><button type="button" class="btn-icon is-danger" data-bill-remove-line title="Remove line" aria-label="Remove line"><?php icon('Trash2'); ?></button></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table></div>
                <template data-bill-line-template>
                    <tr data-bill-line data-extra>
                        <td><input type="text" data-field="description" maxlength="500" aria-label="Description" placeholder="e.g. ROC filing fees reimbursed"></td>
                        <td><input type="text" data-field="sac" inputmode="numeric" maxlength="8" class="bill-sac" aria-label="SAC" value=""></td>
                        <td><input type="checkbox" data-field="is_taxable" aria-label="Taxable" data-default-sac="<?= e($defaultSac) ?>"></td>
                        <td class="num"><input type="text" data-field="amount" inputmode="decimal" class="bill-amount" aria-label="Amount" placeholder="0.00"></td>
                        <td><button type="button" class="btn-icon is-danger" data-bill-remove-line title="Remove line" aria-label="Remove line"><?php icon('Trash2'); ?></button></td>
                    </tr>
                </template>
                <div class="bill-line-actions">
                    <button type="button" class="btn-sm" data-bill-add-line><?php icon('Plus'); ?> Add line</button>
                    <span class="field-hint">Reimbursements are non-taxable by default; tick “Taxable” for an extra service.</span>
                </div>
            </section>
            <section class="report-card bill-card">
                <div class="bill-card-head"><h2><?php icon('Clock'); ?> Dates &amp; notes</h2></div>
                <div class="bill-fields">
                    <?php inputField('Invoice date', 'invoice_date', $invoiceDate, ['type' => 'date', 'required' => true, 'data-bill-date' => true]); ?>
                    <?php inputField('Payment terms (days)', 'payment_terms_days', (string) $terms, ['type' => 'number', 'min' => 0, 'max' => 365, 'data-bill-terms' => true]); ?>
                    <?php inputField('Due date', 'due_date', $dueDate, ['type' => 'date', 'required' => true, 'data-bill-due' => true]); ?>
                </div>
                <?php textField('Notes on the invoice', 'notes', $editing ? $invoice['notes'] : '', ['rows' => 2, 'maxlength' => 2000, 'placeholder' => 'Optional — printed under the lines']); ?>
            </section>
        </div>
        <aside class="bill-side">
            <section class="report-card bill-card bill-sticky">
                <div class="bill-card-head"><h2><?php icon('Percent'); ?> Tax &amp; total</h2></div>
                <div class="bill-fields bill-fields-stack">
                    <?php if ($registered): ?>
                        <?php selectField('GST', 'gst', ['auto' => $taxPreview[0] === 'inter' ? 'IGST (inter-state)' : 'CGST + SGST (intra-state)', 'none' => 'No GST on this invoice'], $gstChoice, ['data-bill-gst' => true]); ?>
                        <?php inputField('GST rate (%)', 'gst_rate', rtrim(rtrim((string) $gstRate, '0'), '.'), ['inputmode' => 'decimal', 'data-bill-rate' => true]); ?>
                    <?php else: ?>
                        <input type="hidden" name="gst" value="none" data-bill-gst>
                        <p class="field-hint">Your firm is set as not GST-registered, so no GST is charged. Change this in <a href="<?= e($billingUrl('/settings')) ?>">settings</a>.</p>
                    <?php endif; ?>
                    <?php inputField('Discount (₹)', 'discount', $editing && BillingMoney::fromDb($invoice['discount']) ? $invoice['discount'] : '', ['inputmode' => 'decimal', 'placeholder' => '0.00', 'data-bill-discount' => true]); ?>
                </div>
                <dl class="bill-totals" data-bill-totals>
                    <div><dt>Fees (taxable)</dt><dd data-total="taxable">₹0.00</dd></div>
                    <div data-total-row="discount" hidden><dt>Discount</dt><dd data-total="discount">₹0.00</dd></div>
                    <div><dt>Taxable value</dt><dd data-total="value">₹0.00</dd></div>
                    <div data-total-row="intra"><dt>CGST <span data-total="half-rate"></span></dt><dd data-total="cgst">₹0.00</dd></div>
                    <div data-total-row="intra"><dt>SGST <span data-total="half-rate"></span></dt><dd data-total="sgst">₹0.00</dd></div>
                    <div data-total-row="inter" hidden><dt>IGST <span data-total="rate"></span></dt><dd data-total="igst">₹0.00</dd></div>
                    <div data-total-row="nontax" hidden><dt>Reimbursements</dt><dd data-total="nontax">₹0.00</dd></div>
                    <div class="bill-total-row"><dt>Total</dt><dd data-total="total">₹0.00</dd></div>
                </dl>
                <p class="field-hint" data-bill-line-count></p>
                <div class="bill-submit">
                    <button type="submit" class="btn-secondary" data-bill-save><?php icon('FileText'); ?> Save draft</button>
                    <button type="submit" data-bill-issue data-bill-confirm-issue="Issue this invoice now? It gets the next number and the tasks are marked billed."><?php icon('Send'); ?> Save &amp; issue</button>
                </div>
                <p role="status" data-form-status></p>
            </section>
        </aside>
    </div>
</form>
<?php endif; ?>
