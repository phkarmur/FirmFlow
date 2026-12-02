<?php
// Read-only DSC list from the DSC register (rendered inside ClientPages::render, so $this->db is the request's PDO).
try {
    $clientDscs = $firm ? (new \FirmFlow\DscRegister($this->db, $firm))->forClient($client['id']) : [];
} catch (\PDOException) {
    $clientDscs = [];
}
?>
<div data-client-tabs>
    <nav class="task-tab-list" aria-label="Client information">
        <a href="#client-panel-details" data-client-tab="details">Details</a>
        <a href="#client-panel-contacts" data-client-tab="contacts">Contacts (<?= e(count($detail['contacts'])) ?>)</a>
        <a href="#client-panel-tasks" data-client-tab="tasks">Tasks</a>
        <a href="#client-panel-dscs" data-client-tab="dscs">DSCs (<?= e(count($clientDscs)) ?>)</a>
    </nav>
    <section id="client-panel-details" data-client-panel="details">
        <?php if ($detail['pan_warning']): ?><p class="workbench-warning"><?= e($detail['pan_warning']) ?></p><?php endif; ?>
        <?php if ($canManage): ?>
            <?php require __DIR__.'/client-edit.php'; ?>
        <?php else: ?>
            <dl class="detail-list">
                <?php foreach ([
                    'Name' => $client['name'], 'Client type' => $types[$client['client_type']] ?? $client['client_type'],
                    'Group' => $client['group_name'], 'PAN' => $client['pan_masked'], 'GSTIN' => $client['gstin'],
                    'TAN' => $client['tan'], 'CIN' => $client['cin'], 'Email' => $client['email'], 'Phone' => $client['phone'],
                    'Address' => $client['address'], 'State code' => $client['state_code'], 'Notes' => $client['notes'],
                ] as $label => $value): ?>
                    <div><dt><?= e($label) ?></dt><dd><?= e($value ?: '—') ?></dd></div>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
    </section>
    <section id="client-panel-contacts" data-client-panel="contacts">
        <div class="client-contacts" data-client-contacts>
            <?php if ($canManage): ?>
                <div class="client-contacts-head">
                    <button type="button" class="btn-sm" data-contact-edit data-contact-primary="<?= $detail['contacts'] ? '0' : '1' ?>"><?php icon('Plus'); ?> Contact</button>
                </div>
            <?php endif; ?>
            <?php if (!$detail['contacts']): ?><p class="muted client-contacts-empty">No contacts. E-mail to the client is not possible without one.</p><?php endif; ?>
            <ul class="client-contact-list">
                <?php foreach ($detail['contacts'] as $contact): ?>
                    <?php $url = $http->url('/api/v1/clients/contacts/'.$contact['id']); ?>
                    <li class="client-contact-card">
                        <div class="client-contact-text">
                            <strong><?= e($contact['name']) ?></strong>
                            <?php if ($contact['is_primary']): ?><span class="chip chip-emerald">Primary</span><?php endif; ?>
                            <span class="client-contact-meta"><?= e($contactRoles[$contact['role']] ?? $contact['role']) ?> · <?= e($contact['email'] ?: 'no email') ?> · <?= e($contact['phone'] ?: 'no phone') ?></span>
                        </div>
                        <?php if ($canManage): ?>
                            <span class="client-row-icons">
                                <button type="button" class="btn-icon" aria-label="Edit <?= e($contact['name']) ?>" title="Edit contact"
                                    data-contact-edit="<?= e($url) ?>" data-contact-name="<?= e($contact['name']) ?>" data-contact-role="<?= e($contact['role']) ?>"
                                    data-contact-email="<?= e($contact['email']) ?>" data-contact-phone="<?= e($contact['phone']) ?>"
                                    data-contact-primary="<?= $contact['is_primary'] ? '1' : '0' ?>" data-contact-emails="<?= $contact['receives_task_emails'] ? '1' : '0' ?>"><?php icon('Pencil'); ?></button>
                                <form class="client-inline-form" action="<?= e($url) ?>" method="post" data-api-form data-method="DELETE"
                                    data-reload data-confirm="Delete contact <?= e($contact['name']) ?>?">
                                    <button type="submit" class="btn-icon is-danger" aria-label="Delete <?= e($contact['name']) ?>" title="Delete contact"><?php icon('Trash2'); ?></button>
                                    <span role="status" class="client-inline-status" data-form-status></span>
                                </form>
                            </span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($canManage): ?>
                <?php $createUrl = $http->url('/api/v1/clients/contacts'); ?>
                <form class="client-contact-form" action="<?= e($createUrl) ?>" method="post" data-api-form data-reload
                    data-contact-form data-create-url="<?= e($createUrl) ?>" hidden>
                    <input type="hidden" name="client" value="<?= e($client['id']) ?>">
                    <p class="client-contact-form-title" data-contact-form-title>New contact</p>
                    <?php $contact = null; $fieldPrefix = 'contact-'; $primaryDefault = !$detail['contacts']; require __DIR__.'/client-contact-fields.php'; ?>
                    <p role="status" data-form-status></p>
                    <div class="client-dialog-actions">
                        <button type="button" class="btn-secondary" data-contact-cancel>Cancel</button>
                        <button type="submit">Save contact</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>
    <section id="client-panel-tasks" data-client-panel="tasks">
        <p class="client-task-summary">Open: <strong><?= e($summary['open_tasks']) ?></strong> · Overdue: <strong class="text-overdue"><?= e($summary['overdue']) ?></strong></p>
        <?php if ($summary['by_fy']): ?>
            <div class="client-fy-table table-scroll"><table>
                <thead><tr><th scope="col">Financial year</th><th scope="col" class="num">Total</th><th scope="col" class="num">Pending</th><th scope="col" class="num">Completed</th><th scope="col" class="num">Unbilled</th></tr></thead>
                <tbody>
                    <?php foreach ($summary['by_fy'] as $year): ?>
                        <tr><th scope="row"><?= e($year['fy__label'] ? 'FY '.$year['fy__label'] : 'No FY') ?></th><td class="num"><?= e($year['total']) ?></td><td class="num"><?= e($year['pending']) ?></td><td class="num"><?= e($year['completed']) ?></td><td class="num"><?= e($year['unbilled']) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php else: ?><p class="muted">No tasks.</p><?php endif; ?>
        <a class="btn btn-secondary" href="<?= e(taskListUrl($http, ['client' => $client['id']])) ?>"><?php icon('ExternalLink'); ?> Open this client's tasks</a>
    </section>
    <section id="client-panel-dscs" data-client-panel="dscs">
        <?php if (!$clientDscs): ?>
            <p class="muted">No DSCs are linked to this client.</p>
        <?php else: ?>
            <?php $dscToday = \FirmFlow\RegisterSupport::today($firm); ?>
            <ul class="client-dsc-list">
                <?php foreach ($clientDscs as $dsc): ?>
                    <?php $dscStatus = \FirmFlow\DscRegister::status($dsc['valid_to'], $dscToday); ?>
                    <li>
                        <div>
                            <strong><?= e($dsc['holder_name']) ?></strong>
                            <small><?= e($dsc['holder_pan_masked'] ?: 'PAN not recorded') ?> · <?= e(\FirmFlow\DscRegister::AUTHORITIES[$dsc['authority']] ?? $dsc['authority']) ?> · valid to <?= e(firmDate($dsc['valid_to'], $firm)) ?></small>
                        </div>
                        <span class="register-chips">
                            <span class="chip <?= e(['expired' => 'chip-red', 'expiring30' => 'chip-amber', 'expiring90' => 'chip-sky', 'valid' => 'chip-emerald'][$dscStatus]) ?>"><?= e(\FirmFlow\DscRegister::STATUSES[$dscStatus]) ?></span>
                            <span class="chip <?= $dsc['custody'] === 'office' ? 'chip-outline' : 'chip-amber' ?>"><?= e(\FirmFlow\DscRegister::CUSTODY[$dsc['custody']] ?? $dsc['custody']) ?><?= $dsc['custody'] !== 'office' ? ': '.e($dsc['custody_name']) : '' ?></span>
                            <?php if (!$dsc['is_active']): ?><span class="chip">Inactive</span><?php endif; ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <a class="btn btn-secondary" href="<?= e($http->url('/registers/dsc?'.http_build_query(['client' => $client['id'], 'active' => 'all']))) ?>"><?php icon('Fingerprint'); ?> Open in DSC register</a>
    </section>
</div>
