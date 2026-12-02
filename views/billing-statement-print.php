<?php
use FirmFlow\BillingMoney;

$s = $statement;
$inr = static fn (int $paise, bool $symbol = true): string => BillingMoney::format($paise, $symbol);
$format = static fn (?string $date): string => firmDate($date, $firm);
$firmName = $firm['legal_name'] !== '' ? $firm['legal_name'] : $firm['name'];
$types = ['invoice' => 'Invoice', 'receipt' => 'Receipt', 'tds' => 'TDS'];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e('Statement · '.$client['name']) ?></title>
    <style>
        @page { size: A4; margin: 12mm; }
        body { margin: 1.5rem; color: #0f172a; font: 12px/1.45 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        header { display: flex; justify-content: space-between; gap: 1rem; border-bottom: 2px solid #059669; padding-bottom: 8px; margin-bottom: 12px; }
        h1 { margin: 0; font-size: 17px; } h2 { margin: 0; font-size: 15px; color: #047857; text-transform: uppercase; letter-spacing: .06em; }
        .muted { color: #475569; } .pre { white-space: pre-line; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #e2e8f0; padding: 5px 7px; text-align: left; vertical-align: top; }
        th { background: #f8fafc; color: #475569; font-size: 10px; text-transform: uppercase; letter-spacing: .05em; }
        .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        tfoot td, tfoot th { font-weight: 700; }
        tr { break-inside: avoid; }
        .summary { display: flex; flex-wrap: wrap; gap: 18px; margin: 10px 0 12px; }
        .summary strong { display: block; font-size: 14px; }
        button { font: 600 13px system-ui, sans-serif; padding: .45rem .9rem; border-radius: .5rem; border: 0; background: #059669; color: #fff; cursor: pointer; }
        @media print { button { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <header>
        <div>
            <h1><?= e($firmName) ?></h1>
            <?php if ($settings['address'] !== ''): ?><div class="muted pre"><?= e($settings['address']) ?></div><?php endif; ?>
            <?php if ($settings['firm_gstin'] !== ''): ?><div class="muted">GSTIN <?= e($settings['firm_gstin']) ?></div><?php endif; ?>
        </div>
        <div style="text-align:right">
            <h2>Statement of account</h2>
            <div><strong><?= e($client['name']) ?></strong></div>
            <?php if ($client['gstin'] !== ''): ?><div class="muted">GSTIN <?= e($client['gstin']) ?></div><?php endif; ?>
            <div class="muted"><?= e(($from ? $format($from) : 'Beginning').' to '.($to ? $format($to) : $format($today))) ?></div>
            <button type="button" id="print-statement">Print / Save as PDF</button>
        </div>
    </header>
    <div class="summary">
        <div><span class="muted">Opening</span><strong><?= e($inr($s['opening'])) ?></strong></div>
        <div><span class="muted">Invoiced</span><strong><?= e($inr($s['debits'])) ?></strong></div>
        <div><span class="muted">Received + TDS</span><strong><?= e($inr($s['credits'])) ?></strong></div>
        <div><span class="muted">Balance due</span><strong><?= e($inr($s['closing'])) ?></strong></div>
    </div>
    <table>
        <thead><tr><th>Date</th><th>Type</th><th>Reference</th><th>Particulars</th><th class="num">Debit</th><th class="num">Credit</th><th class="num">Balance</th></tr></thead>
        <tbody>
            <tr><td><?= $from ? e($format($from)) : '' ?></td><td></td><td></td><td>Opening balance</td><td></td><td></td><td class="num"><?= e($inr($s['opening'], false)) ?></td></tr>
            <?php foreach ($s['rows'] as $row): ?>
                <tr>
                    <td><?= e($format($row['date'])) ?></td><td><?= e($types[$row['type']]) ?></td><td><?= e($row['reference']) ?></td>
                    <td><?= e($row['description']) ?><?= isset($row['due_date']) ? ' · due '.e($format($row['due_date'])) : '' ?></td>
                    <td class="num"><?= $row['debit'] ? e($inr($row['debit'], false)) : '' ?></td>
                    <td class="num"><?= $row['credit'] ? e($inr($row['credit'], false)) : '' ?></td>
                    <td class="num"><?= e($inr($row['balance'], false)) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th colspan="4">Closing balance</th><td class="num"><?= e($inr($s['debits'], false)) ?></td><td class="num"><?= e($inr($s['credits'], false)) ?></td>
            <td class="num"><?= e($inr($s['closing'])) ?></td></tr></tfoot>
    </table>
    <p class="muted">Printed <?= e(firmDate(gmdate('c'), $firm, true)) ?></p>
    <script>
        document.querySelector('#print-statement').addEventListener('click', () => window.print());
        if (new URLSearchParams(location.search).get('print') === '1') window.addEventListener('load', () => window.print());
    </script>
</body>
</html>
