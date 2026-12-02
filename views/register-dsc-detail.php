<?php
use FirmFlow\DscRegister;

$status = DscRegister::status($dsc['valid_to'], $today);
$days = DscRegister::daysLeft($dsc['valid_to'], $today);
$statusChip = ['expired' => 'chip-red', 'expiring30' => 'chip-amber', 'expiring90' => 'chip-sky', 'valid' => 'chip-emerald'];
$url = $http->url('/registers/dsc/'.$dsc['id']);
?>
<div class="register-detail">
    <div class="register-detail-head">
        <span class="chip <?= e($statusChip[$status]) ?>"><?= e(DscRegister::STATUSES[$status]) ?><?= $status !== 'valid' && $status !== 'expired' ? ' · '.e($days).'d' : '' ?></span>
        <span class="chip <?= $dsc['custody'] === 'office' ? 'chip-outline' : ($dsc['custody'] === 'client' ? 'chip-amber' : 'chip-indigo') ?>">
            <?= e(DscRegister::CUSTODY[$dsc['custody']]) ?><?= $dsc['custody'] !== 'office' ? ': '.e($dsc['custody_name']) : '' ?></span>
        <?php if (!$dsc['is_active']): ?><span class="chip">Inactive</span><?php endif; ?>
    </div>
    <dl class="register-facts">
        <?php foreach ([
            'Holder PAN' => $dsc['holder_pan_masked'] ?: '—',
            'Certificate' => (DscRegister::CLASSES[$dsc['dsc_class']] ?? '').' · '.(DscRegister::TYPES[$dsc['dsc_type']] ?? ''),
            'Issuing authority' => DscRegister::AUTHORITIES[$dsc['authority']] ?? $dsc['authority'],
            'Validity' => firmDate($dsc['valid_from'], $firm).' → '.firmDate($dsc['valid_to'], $firm),
            'Token serial' => $dsc['token_serial'] ?: '—',
            'Slot / box' => $dsc['storage_location'] ?: '—',
            'Password hint' => $dsc['password_hint'] ?: '—',
            'Notes' => $dsc['notes'] ?: '—',
        ] as $label => $text): ?>
            <div><dt><?= e($label) ?></dt><dd><?= e($text) ?></dd></div>
        <?php endforeach; ?>
        <div class="register-facts-wide"><dt>Linked clients</dt><dd>
            <?php foreach ($dsc['clients'] as $client): ?><a class="chip chip-outline" href="<?= e($http->url('/clients/'.$client['id'])) ?>"><?= e($client['name']) ?></a> <?php endforeach; ?>
            <?php if (!$dsc['clients']): ?>None<?php endif; ?>
        </dd></div>
    </dl>

    <h3 class="register-subhead"><?php icon('History'); ?> Movement history</h3>
    <?php if (!$history): ?>
        <p class="muted">No movements yet. The token has stayed in the office since it was added.</p>
    <?php else: ?>
        <ol class="register-timeline">
            <?php foreach ($history as $move): ?>
                <li data-direction="<?= e($move['direction']) ?>">
                    <span class="register-timeline-icon"><?php icon(['out' => 'ArrowUpFromLine', 'in' => 'ArrowDownToLine', 'renew' => 'RefreshCw'][$move['direction']] ?? 'Clock'); ?></span>
                    <div>
                        <strong><?php if ($move['direction'] === 'renew'): ?>
                            Validity updated: expiry <?= e(firmDate($move['old_valid_to'], $firm)) ?> → <?= e(firmDate($move['new_valid_to'], $firm)) ?>
                        <?php elseif ($move['direction'] === 'out'): ?>
                            Given to <?= e($move['party_name']) ?> <span class="muted">(<?= $move['party_type'] === 'staff' ? 'staff' : 'client'.($move['client_name'] ? ' · '.e($move['client_name']) : '') ?>)</span>
                        <?php else: ?>
                            Received back from <?= e($move['party_name']) ?>
                        <?php endif; ?></strong>
                        <?php if ($move['purpose'] && $move['direction'] !== 'renew'): ?><span><?= e($move['purpose']) ?></span><?php endif; ?>
                        <small><?= e(firmDate($move['occurred_at'], $firm, true)) ?> · recorded by <?= e($move['recorded_by_name'] ?: '—') ?></small>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
    <div class="client-dialog-actions">
        <a class="btn btn-secondary" href="<?= e($url.'/edit') ?>" data-register-swap="register-dialog" data-dialog-title="Edit DSC"><?php icon('Pencil'); ?> Edit / renew</a>
        <?php if ($dsc['custody'] === 'office'): ?>
            <a class="action-link" href="<?= e($url.'/give') ?>" data-open-dialog="register-dialog-sm" data-dialog-title="Give out DSC"><?php icon('ArrowUpFromLine'); ?> Give out</a>
        <?php else: ?>
            <a class="action-link" href="<?= e($url.'/receive') ?>" data-open-dialog="register-dialog-sm" data-dialog-title="Receive DSC back"><?php icon('ArrowDownToLine'); ?> Receive back</a>
        <?php endif; ?>
    </div>
</div>
