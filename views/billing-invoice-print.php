<?php
use FirmFlow\Billing;
use FirmFlow\BillingMoney;

$i = $invoice;
$s = $settings;
$m = static fn (string $key): int => BillingMoney::fromDb($i[$key]);
$inr = static fn (int $paise, bool $symbol = true): string => BillingMoney::format($paise, $symbol);
$rateH = BillingMoney::rateHundredths($i['gst_rate']);
$pct = static fn (int $hundredths): string => rtrim(rtrim(BillingMoney::toDb($hundredths), '0'), '.').'%';
$firmName = $firm['legal_name'] !== '' ? $firm['legal_name'] : $firm['name'];
$firmState = $s['state_code'] !== '' ? $s['state_code'] : Billing::gstinState($s['firm_gstin']);
$heading = $i['tax_mode'] === 'none' ? 'Invoice' : 'Tax Invoice';
$format = static fn (?string $date): string => firmDate($date, $firm);
$taxRows = [];
if ($i['tax_mode'] === 'intra') {
    $taxRows = [['CGST', $pct(intdiv($rateH, 2)), $m('cgst')], ['SGST', $pct(intdiv($rateH, 2)), $m('sgst')]];
} elseif ($i['tax_mode'] === 'inter') {
    $taxRows = [['IGST', $pct($rateH), $m('igst')]];
}
$bank = array_filter(['Bank' => $s['bank_name'], 'Account name' => $s['bank_account_name'], 'Account no.' => $s['bank_account_number'],
    'IFSC' => $s['bank_ifsc'], 'Branch' => $s['bank_branch'], 'UPI' => $s['upi_id']], static fn ($value) => $value !== '');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(($i['invoice_number'] ?? 'Draft invoice').' · '.$i['client_name']) ?></title>
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f1f5f9; color: #0f172a; font: 12px/1.45 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .sheet { position: relative; width: 210mm; min-height: 297mm; margin: 1.25rem auto; padding: 14mm; background: #fff; box-shadow: 0 4px 24px rgb(15 23 42 / 12%); }
        .toolbar { display: flex; gap: .5rem; justify-content: center; padding: 1rem 0 0; }
        .toolbar button, .toolbar a { font: 600 13px system-ui, sans-serif; padding: .5rem .9rem; border-radius: .5rem; border: 1px solid #cbd5e1; background: #fff; color: #334155; cursor: pointer; text-decoration: none; }
        .toolbar button { background: #059669; border-color: #059669; color: #fff; }
        header { display: grid; grid-template-columns: 1fr auto; gap: 1.5rem; padding-bottom: 10px; border-bottom: 2px solid #059669; }
        .firm { display: flex; gap: 12px; align-items: flex-start; }
        .firm img { width: 56px; height: 56px; object-fit: contain; }
        .firm h1 { margin: 0 0 2px; font-size: 18px; letter-spacing: -.01em; }
        .muted { color: #475569; }
        .pre { white-space: pre-line; }
        .doc { text-align: right; }
        .doc h2 { margin: 0 0 6px; font-size: 20px; text-transform: uppercase; letter-spacing: .08em; color: #047857; }
        .doc table { margin-left: auto; border-collapse: collapse; }
        .doc td { padding: 1px 0 1px 12px; text-align: right; }
        .doc td:first-child { color: #475569; }
        .parties { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin: 14px 0; }
        .box { border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px 10px; }
        .box h3 { margin: 0 0 4px; font-size: 10px; text-transform: uppercase; letter-spacing: .08em; color: #64748b; }
        .box strong { font-size: 13px; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 4px; }
        table.lines th { background: #f8fafc; color: #475569; font-size: 10px; text-transform: uppercase; letter-spacing: .05em; text-align: left; }
        table.lines th, table.lines td { border: 1px solid #e2e8f0; padding: 6px 8px; vertical-align: top; }
        .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        tr { break-inside: avoid; }
        .summary { display: grid; grid-template-columns: 1fr 260px; gap: 16px; margin-top: 12px; }
        .totals { width: 100%; border-collapse: collapse; }
        .totals td { padding: 3px 8px; }
        .totals tr.grand td { border-top: 2px solid #0f172a; font-weight: 700; font-size: 14px; padding-top: 6px; }
        .words { margin: 0 0 10px; font-weight: 600; }
        table.tax { width: 100%; border-collapse: collapse; font-size: 11px; }
        table.tax th, table.tax td { border: 1px solid #e2e8f0; padding: 3px 6px; }
        table.tax th { background: #f8fafc; text-align: left; font-weight: 600; color: #475569; }
        .foot { display: grid; grid-template-columns: 1fr 220px; gap: 16px; margin-top: 18px; align-items: end; }
        .bank dl { display: grid; grid-template-columns: auto 1fr; gap: 1px 10px; margin: 0; }
        .bank dt { color: #64748b; }
        .bank dd { margin: 0; font-weight: 600; }
        .sign { text-align: center; }
        .sign .space { height: 56px; }
        .sign p { margin: 0; border-top: 1px solid #94a3b8; padding-top: 4px; }
        .notes { margin-top: 10px; }
        .stamp { position: absolute; top: 44%; left: 50%; transform: translate(-50%, -50%) rotate(-18deg); font-size: 72px; font-weight: 800;
            letter-spacing: .1em; color: rgb(225 29 72 / 14%); border: 6px solid rgb(225 29 72 / 14%); padding: 0 24px; border-radius: 12px; pointer-events: none; }
        .stamp.draft { color: rgb(100 116 139 / 14%); border-color: rgb(100 116 139 / 14%); }
        .generated { margin-top: 14px; font-size: 10px; color: #94a3b8; text-align: center; }
        @media screen and (max-width: 820px) {
            .sheet { width: auto; min-height: 0; margin: .75rem; padding: 1rem; }
            header, .parties, .summary, .foot { grid-template-columns: 1fr; }
            .doc { text-align: left; } .doc table { margin-left: 0; }
        }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" id="print-invoice">Print / Save as PDF</button>
        <a href="<?= e($http->url('/billing/invoices/'.$i['id'])) ?>">Back to invoice</a>
    </div>
    <main class="sheet">
        <?php if ($i['status'] === 'cancelled'): ?><div class="stamp" aria-hidden="true">CANCELLED</div><?php elseif ($i['status'] === 'draft'): ?><div class="stamp draft" aria-hidden="true">DRAFT</div><?php endif; ?>
        <header>
            <div class="firm">
                <?php if (!empty($firm['logo'])): ?><img src="<?= e($http->url('/media/'.$firm['logo'])) ?>" alt=""><?php endif; ?>
                <div>
                    <h1><?= e($firmName) ?></h1>
                    <?php if ($s['address'] !== ''): ?><div class="muted pre"><?= e($s['address']) ?></div><?php endif; ?>
                    <div class="muted">
                        <?php if ($s['firm_gstin'] !== ''): ?>GSTIN <span class="mono"><?= e($s['firm_gstin']) ?></span><?php endif; ?>
                        <?php if ($s['firm_pan'] !== ''): ?> · PAN <span class="mono"><?= e($s['firm_pan']) ?></span><?php endif; ?>
                        <?php if ($firmState !== ''): ?> · <?= e(BillingMoney::stateName($firmState)) ?><?php endif; ?>
                    </div>
                    <?php if ($s['phone'] !== '' || $s['email'] !== ''): ?><div class="muted"><?= e(implode(' · ', array_filter([$s['phone'], $s['email']]))) ?></div><?php endif; ?>
                </div>
            </div>
            <div class="doc">
                <h2><?= e($heading) ?></h2>
                <table>
                    <tr><td>Invoice no.</td><td><strong class="mono"><?= e($i['invoice_number'] ?? 'DRAFT') ?></strong></td></tr>
                    <tr><td>Invoice date</td><td><?= e($format($i['invoice_date'])) ?></td></tr>
                    <tr><td>Due date</td><td><?= e($format($i['due_date'])) ?></td></tr>
                    <?php if ($i['place_of_supply'] !== ''): ?><tr><td>Place of supply</td><td><?= e(BillingMoney::stateName($i['place_of_supply'])) ?></td></tr><?php endif; ?>
                </table>
            </div>
        </header>
        <section class="parties">
            <div class="box">
                <h3>Bill to</h3>
                <strong><?= e($i['client_name']) ?></strong>
                <?php if (trim($i['client_address']) !== ''): ?><div class="pre"><?= e($i['client_address']) ?></div><?php endif; ?>
                <div><?= $i['client_gstin'] !== '' ? 'GSTIN <span class="mono">'.e($i['client_gstin']).'</span>' : 'Unregistered' ?>
                    <?php if ($i['client_state_code'] !== ''): ?> · <?= e(BillingMoney::stateName($i['client_state_code'])) ?><?php endif; ?></div>
            </div>
            <div class="box">
                <h3>Supply</h3>
                <div><?= e($i['tax_mode'] === 'inter' ? 'Inter-state supply (IGST)' : ($i['tax_mode'] === 'intra' ? 'Intra-state supply (CGST + SGST)' : 'GST not charged')) ?></div>
                <div>Payment terms: <?= e($i['payment_terms_days']) ?> days</div>
                <div>Reverse charge: No</div>
            </div>
        </section>
        <table class="lines">
            <thead><tr><th style="width:28px">#</th><th>Description of service</th><th style="width:80px">SAC</th><th class="num" style="width:120px">Amount (₹)</th></tr></thead>
            <tbody>
                <?php foreach ($i['lines'] as $line): ?>
                    <tr>
                        <td><?= e($line['position']) ?></td>
                        <td><?= e($line['description']) ?><?= $line['is_taxable'] ? '' : ' <span class="muted">(reimbursement, non-taxable)</span>' ?></td>
                        <td class="mono"><?= e($line['sac']) ?></td>
                        <td class="num"><?= e($inr(BillingMoney::fromDb($line['amount']), false)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <div class="summary">
            <div>
                <p class="words"><?= e(BillingMoney::words($m('total'))) ?></p>
                <?php if ($taxRows): ?>
                    <table class="tax">
                        <thead><tr><th>Taxable value</th><?php foreach ($taxRows as [$name, $rate]): ?><th><?= e($name.' @ '.$rate) ?></th><?php endforeach; ?><th>Total tax</th></tr></thead>
                        <tbody><tr><td class="num"><?= e($inr($m('taxable_value'), false)) ?></td>
                            <?php foreach ($taxRows as [, , $amount]): ?><td class="num"><?= e($inr($amount, false)) ?></td><?php endforeach; ?>
                            <td class="num"><?= e($inr($m('cgst') + $m('sgst') + $m('igst'), false)) ?></td></tr></tbody>
                    </table>
                <?php endif; ?>
                <?php if ($i['notes'] !== ''): ?><p class="notes pre"><?= e($i['notes']) ?></p><?php endif; ?>
            </div>
            <table class="totals">
                <tr><td>Fees</td><td class="num"><?= e($inr($m('subtotal') - $m('non_taxable'))) ?></td></tr>
                <?php if ($m('discount')): ?><tr><td>Less: discount</td><td class="num">− <?= e($inr($m('discount'))) ?></td></tr><?php endif; ?>
                <tr><td>Taxable value</td><td class="num"><?= e($inr($m('taxable_value'))) ?></td></tr>
                <?php foreach ($taxRows as [$name, $rate, $amount]): ?><tr><td><?= e($name.' @ '.$rate) ?></td><td class="num"><?= e($inr($amount)) ?></td></tr><?php endforeach; ?>
                <?php if ($m('non_taxable')): ?><tr><td>Reimbursements</td><td class="num"><?= e($inr($m('non_taxable'))) ?></td></tr><?php endif; ?>
                <tr class="grand"><td>Total</td><td class="num"><?= e($inr($m('total'))) ?></td></tr>
                <?php if ($i['status'] === 'issued' && $m('settled')): ?>
                    <tr><td>Received</td><td class="num">− <?= e($inr($m('settled'))) ?></td></tr>
                    <tr><td><strong>Balance due</strong></td><td class="num"><strong><?= e($inr($i['balance'])) ?></strong></td></tr>
                <?php endif; ?>
            </table>
        </div>
        <div class="foot">
            <div>
                <?php if ($bank): ?>
                    <div class="box bank"><h3>Bank details for payment</h3>
                        <dl><?php foreach ($bank as $label => $value): ?><dt><?= e($label) ?></dt><dd class="mono"><?= e($value) ?></dd><?php endforeach; ?></dl>
                    </div>
                <?php endif; ?>
                <?php if ($s['terms'] !== ''): ?><p class="muted pre" style="font-size:11px"><?= e($s['terms']) ?></p><?php endif; ?>
            </div>
            <div class="sign">
                <div>For <strong><?= e($firmName) ?></strong></div>
                <div class="space"></div>
                <p><?= e($s['signatory'] !== '' ? $s['signatory'] : 'Authorised Signatory') ?></p>
                <?php if ($s['signatory'] !== ''): ?><small class="muted">Authorised Signatory</small><?php endif; ?>
            </div>
        </div>
        <p class="generated">This is a computer-generated invoice.</p>
    </main>
    <script>
        document.querySelector('#print-invoice').addEventListener('click', () => window.print());
        if (new URLSearchParams(location.search).get('print') === '1') window.addEventListener('load', () => window.print());
    </script>
</body>
</html>
