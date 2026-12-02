<?php
/**
 * Billing workspace shell: heading, section tabs and the section partial ($part).
 * Shared helpers for the partials: $inr (paise → ₹), $dbInr (DECIMAL → ₹), $stateChip, $billingUrl.
 */
use FirmFlow\BillingMoney;
use FirmFlow\BillingReads;

$inr = static fn (int $paise, bool $symbol = true): string => BillingMoney::format($paise, $symbol);
$dbInr = static fn (string|int|null $value): string => BillingMoney::format(BillingMoney::fromDb($value));
$billingUrl = static fn (string $suffix = '', array $query = []): string => $http->url('/billing'.$suffix.($query ? '?'.http_build_query($query) : ''));
$stateChip = static function (string $state): void {
    [$label, $class, $glyph] = BillingReads::STATES[$state] ?? [ucfirst($state), 'chip', 'Clock'];
    echo '<span class="chip '.e($class).' bill-state" data-state="'.e($state).'">';
    icon($glyph);
    echo e($label).'</span>';
};
$headings = [
    'overview' => ['Billing & Outstanding', 'Invoices, receipts and what each client owes — ageing by days past due.'],
    'unbilled' => ['Unbilled work', 'Completed tasks waiting for an invoice, grouped by client.'],
    'invoices' => ['Invoices', 'GST tax invoices: drafts, issued, paid and cancelled.'],
    'receipts' => ['Receipts', 'Payments received, TDS deducted by clients and on-account advances.'],
    'settings' => ['Billing settings', 'Invoice numbering, GST registration, bank details and default terms.'],
];
[$heading, $subtitle] = $headings[$section];
$showHeading = !in_array($part, ['billing-invoice', 'billing-invoice-form', 'billing-receipt', 'billing-receipt-form', 'billing-statement'], true);
?>
<div class="billing-page" data-billing data-billing-api="<?= e($http->url('/api/v1/billing')) ?>" data-billing-base="<?= e($http->url('/billing')) ?>">
    <?php if ($showHeading): ?>
        <div class="page-heading workbench-heading">
            <div>
                <h1><?= e($heading) ?></h1>
                <p class="muted"><?= e($subtitle) ?></p>
            </div>
            <div class="workbench-actions">
                <a class="secondary-link" href="<?= e($billingUrl('/receipts/new')) ?>"><?php icon('Wallet'); ?> Record receipt</a>
                <a class="action-link" href="<?= e($billingUrl('/invoices/new')) ?>"><?php icon('Plus'); ?> New invoice</a>
            </div>
        </div>
    <?php endif; ?>
    <nav class="bill-tabs" aria-label="Billing sections">
        <?php foreach (['overview' => ['', 'Outstanding', 'IndianRupee'], 'unbilled' => ['/unbilled', 'Unbilled', 'Hourglass'],
            'invoices' => ['/invoices', 'Invoices', 'Receipt'], 'receipts' => ['/receipts', 'Receipts', 'Wallet'],
            'settings' => ['/settings', 'Settings', 'Settings']] as $key => [$suffix, $label, $glyph]): ?>
            <a href="<?= e($billingUrl($suffix)) ?>"<?= $section === $key ? ' aria-current="page"' : '' ?>><?php icon($glyph); ?><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php require __DIR__.'/'.$part.'.php'; ?>
</div>
