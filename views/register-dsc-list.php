<?php
use FirmFlow\DscRegister;

$tiles = [
    ['expired', 'Expired', 'CalendarX', ['status' => 'expired']],
    ['expiring30', 'Expiring ≤ 30 days', 'Hourglass', ['status' => 'expiring30']],
    ['expiring90', 'Expiring 31–90 days', 'Clock', ['status' => 'expiring90']],
    ['valid', 'Valid', 'BadgeCheck', ['status' => 'valid']],
    ['out', 'Out of office', 'ArrowUpFromLine', ['custody' => 'out']],
];
$base = array_diff_key($filters, ['status' => 1, 'custody' => 1]);
$statusChip = ['expired' => 'chip-red', 'expiring30' => 'chip-amber', 'expiring90' => 'chip-sky', 'valid' => 'chip-emerald'];
$custodyChip = ['office' => 'chip-outline', 'client' => 'chip-amber', 'staff' => 'chip-indigo'];
$filtered = array_filter(array_diff_key($filters, ['active' => 1])) || $filters['active'] !== '';
$clientName = null;
foreach ($clientOptions as $option) {
    if ($option['id'] === $filters['client']) $clientName = $option['name'];
}
?>
<div class="register-strip" role="list" aria-label="DSC expiry summary">
    <?php foreach ($tiles as [$key, $label, $glyph, $set]): ?>
        <?php $active = array_intersect_assoc($set, $filters) === $set; ?>
        <a role="listitem" class="register-tile" data-tone="<?= e($key) ?>" href="<?= e($tabUrl.$query($active ? $base : $base + $set)) ?>"<?= $active ? ' aria-current="true"' : '' ?>
            title="<?= e($active ? 'Clear this filter' : 'Show '.strtolower($label)) ?>">
            <span class="register-tile-icon"><?php icon($glyph); ?></span>
            <span class="register-tile-text"><strong><?= e($summary[$key]) ?></strong><span><?= e($label) ?></span></span>
        </a>
    <?php endforeach; ?>
</div>

<form class="workspace-panel register-filter" method="get" action="<?= e($tabUrl) ?>" data-register-filter>
    <label class="client-search register-search">
        <span class="visually-hidden">Search DSCs</span>
        <?php icon('Search'); ?>
        <input name="search" type="search" placeholder="Search holder, client, token serial or full PAN" autocomplete="off" value="<?= e($filters['search']) ?>">
    </label>
    <?php if ($filters['client'] !== ''): ?><input type="hidden" name="client" value="<?= e($filters['client']) ?>"><?php endif; ?>
    <label>Status
        <select name="status">
            <option value="">All statuses</option>
            <?php foreach (DscRegister::STATUSES as $value => $label): ?><option value="<?= e($value) ?>"<?= $filters['status'] === $value ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
    </label>
    <label>Authority
        <select name="authority">
            <option value="">All authorities</option>
            <?php foreach (DscRegister::AUTHORITIES as $value => $label): ?><option value="<?= e($value) ?>"<?= $filters['authority'] === $value ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
    </label>
    <label>Custody
        <select name="custody">
            <option value="">Anywhere</option>
            <?php foreach (DscRegister::CUSTODY + ['out' => 'Out of office'] as $value => $label): ?><option value="<?= e($value) ?>"<?= $filters['custody'] === $value ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
    </label>
    <label>Show
        <select name="active">
            <option value="">Active</option>
            <option value="inactive"<?= $filters['active'] === 'inactive' ? ' selected' : '' ?>>Inactive</option>
            <option value="all"<?= $filters['active'] === 'all' ? ' selected' : '' ?>>All</option>
        </select>
    </label>
    <span class="register-count"><?= e($total) ?> <?= $total === 1 ? 'DSC' : 'DSCs' ?></span>
    <?php if ($filtered): ?><a class="btn btn-ghost register-clear" href="<?= e($tabUrl) ?>">Clear</a><?php endif; ?>
    <noscript><button type="submit" class="btn-secondary">Apply</button></noscript>
</form>
<?php if ($clientName !== null): ?>
    <p class="register-scope"><?php icon('Building2'); ?> Showing DSCs linked to <strong><?= e($clientName) ?></strong> <a href="<?= e($tabUrl.$query(array_diff_key($filters, ['client' => 1]))) ?>">Show all</a></p>
<?php endif; ?>

<?php if (!$rows): ?>
    <section class="workspace-panel empty-state register-empty">
        <?php icon('Fingerprint'); ?>
        <?php if ($filtered): ?>
            <strong>No DSCs match these filters</strong>
            <span>Try a different status or clear the filters.</span>
        <?php else: ?>
            <strong>No DSCs recorded yet</strong>
            <span>Add the digital signature tokens your office holds to track expiry and custody.</span>
            <a class="action-link" href="<?= e($http->url('/registers/dsc/new')) ?>" data-open-dialog="register-dialog" data-dialog-title="Add DSC"><?php icon('Plus'); ?> Add DSC</a>
        <?php endif; ?>
    </section>
<?php else: ?>
    <div class="workspace-panel register-table table-scroll">
        <table>
            <thead><tr>
                <th scope="col">Holder</th><th scope="col">Linked clients</th><th scope="col">Authority</th>
                <th scope="col">Valid to</th><th scope="col">Token</th><th scope="col">Custody</th>
                <th scope="col" class="register-actions-head"><span class="visually-hidden">Actions</span></th>
            </tr></thead>
            <tbody>
            <?php foreach ($rows as $dsc):
                $url = $http->url('/registers/dsc/'.$dsc['id']);
                $status = DscRegister::status($dsc['valid_to'], $today);
                $days = DscRegister::daysLeft($dsc['valid_to'], $today);
                $out = $dsc['custody'] !== 'office'; ?>
                <tr<?= $dsc['is_active'] ? '' : ' class="is-inactive"' ?>>
                    <td class="register-primary" data-label="Holder">
                        <a href="<?= e($url) ?>" data-open-dialog="register-dialog" data-dialog-title="<?= e($dsc['holder_name']) ?>"><?= e($dsc['holder_name']) ?></a>
                        <?php if (!$dsc['is_active']): ?><span class="client-flag">Inactive</span><?php endif; ?>
                        <small><?= $dsc['holder_pan_masked'] ? '<span class="register-mono">'.e($dsc['holder_pan_masked']).'</span>' : 'PAN not recorded' ?></small>
                    </td>
                    <td class="register-clients" data-label="Clients">
                        <?php foreach (array_slice($dsc['clients'], 0, 2) as $client): ?>
                            <a class="chip chip-outline" href="<?= e($tabUrl.$query(['client' => $client['id']])) ?>" title="DSCs for <?= e($client['name']) ?>"><?= e($client['name']) ?></a>
                        <?php endforeach; ?>
                        <?php if (count($dsc['clients']) > 2): ?><span class="chip" title="<?= e(implode(', ', array_column(array_slice($dsc['clients'], 2), 'name'))) ?>">+<?= e(count($dsc['clients']) - 2) ?></span><?php endif; ?>
                        <?php if (!$dsc['clients']): ?><span class="muted">—</span><?php endif; ?>
                    </td>
                    <td class="register-cert" data-label="Authority">
                        <span><?= e(DscRegister::AUTHORITIES[$dsc['authority']] ?? $dsc['authority']) ?></span>
                        <small><?= e(DscRegister::CLASSES[$dsc['dsc_class']] ?? $dsc['dsc_class']) ?> · <?= e(DscRegister::TYPES[$dsc['dsc_type']] ?? $dsc['dsc_type']) ?></small>
                    </td>
                    <td class="register-expiry" data-label="Valid to">
                        <span><?= e(firmDate($dsc['valid_to'], $firm)) ?></span>
                        <span class="chip <?= e($statusChip[$status]) ?>">
                            <?= e(match ($status) {
                                'expired' => 'Expired'.($days < 0 ? ' '.abs($days).'d ago' : ''),
                                'valid' => 'Valid',
                                default => $days === 0 ? 'Expires today' : $days.($days === 1 ? ' day left' : ' days left'),
                            }) ?>
                        </span>
                    </td>
                    <td class="register-token" data-label="Token">
                        <?php if ($dsc['token_serial']): ?><span class="register-mono"><?= e($dsc['token_serial']) ?></span><?php endif; ?>
                        <small><?= e($dsc['storage_location'] ?: ($dsc['token_serial'] ? 'No slot recorded' : '—')) ?></small>
                    </td>
                    <td class="register-custody" data-label="Custody">
                        <span class="chip <?= e($custodyChip[$dsc['custody']] ?? 'chip-outline') ?>"><?php icon($out ? 'ArrowUpFromLine' : 'Archive'); ?> <?= e(DscRegister::CUSTODY[$dsc['custody']] ?? $dsc['custody']) ?></span>
                        <?php if ($out): ?><small><?= e($dsc['custody_name']) ?><?= $dsc['custody_since'] ? ' · since '.e(firmDate($dsc['custody_since'], $firm)) : '' ?></small><?php endif; ?>
                        <a class="btn btn-sm register-mobile-only" href="<?= e($url.'/'.($out ? 'receive' : 'give')) ?>" data-open-dialog="register-dialog-sm" data-dialog-title="<?= $out ? 'Receive DSC back' : 'Give out DSC' ?>"><?php icon($out ? 'ArrowDownToLine' : 'ArrowUpFromLine'); ?> <?= $out ? 'Receive back' : 'Give out' ?></a>
                    </td>
                    <td class="register-row-actions" data-label="">
                        <?php if ($out): ?>
                            <a class="btn btn-sm" href="<?= e($url.'/receive') ?>" data-open-dialog="register-dialog-sm" data-dialog-title="Receive DSC back"><?php icon('ArrowDownToLine'); ?> Receive back</a>
                        <?php else: ?>
                            <a class="btn btn-sm" href="<?= e($url.'/give') ?>" data-open-dialog="register-dialog-sm" data-dialog-title="Give out DSC"><?php icon('ArrowUpFromLine'); ?> Give out</a>
                        <?php endif; ?>
                        <a class="btn btn-icon" href="<?= e($url.'/edit') ?>" data-open-dialog="register-dialog" data-dialog-title="Edit DSC" title="Edit or renew" aria-label="Edit <?= e($dsc['holder_name']) ?>"><?php icon('Pencil'); ?></a>
                        <?php if ($isAdmin): ?>
                            <form class="register-inline-form" method="post" action="<?= e($http->url('/api/v1/registers/dsc/'.$dsc['id'])) ?>" data-api-form data-method="DELETE" data-reload
                                data-confirm="Delete the DSC of <?= e($dsc['holder_name']) ?> and its movement history? This cannot be undone.">
                                <button type="submit" class="btn-icon is-danger" title="Delete" aria-label="Delete <?= e($dsc['holder_name']) ?>"><?php icon('Trash2'); ?></button>
                                <span role="status" class="register-inline-status" data-form-status></span>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <div class="directory-footer">
            <span>Showing <?= e($offset + 1) ?>–<?= e($offset + count($rows)) ?> of <?= e($total) ?>, soonest expiry first</span>
            <span>Token PINs are never stored — hints only</span>
        </div>
    </div>
<?php endif; ?>
