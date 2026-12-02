<div class="page-heading workbench-heading">
    <div>
        <h1>Clients Directory</h1>
        <p class="muted">Manage practice clients, AES-256 masked PANs, GSTINs, and compliance contacts.</p>
    </div>
    <?php if ($canManage): ?>
        <div class="workbench-actions">
            <a class="secondary-link" href="<?= e($http->url('/clients/groups')) ?>" data-open-dialog="client-groups"><?php icon('Users'); ?> Groups</a>
            <button type="button" class="secondary-link" data-open-dialog="client-import"><?php icon('Upload'); ?> Import</button>
            <a class="action-link" href="<?= e($http->url('/clients/new')) ?>" data-open-dialog="client-create"><?php icon('Plus'); ?> New Client</a>
        </div>
    <?php endif; ?>
</div>
<form class="workspace-panel client-directory-filter" method="get" action="<?= e($http->url('/clients')) ?>" data-client-filter>
    <label class="client-search">
        <span class="visually-hidden">Search clients</span>
        <?php icon('Search'); ?>
        <input name="search" type="search" placeholder="Search client name, GSTIN, email, phone or full PAN"
            autocomplete="off" value="<?= e(is_string($params['search'] ?? null) ? $params['search'] : '') ?>">
    </label>
    <label class="client-type-filter">Entity
        <select name="client_type">
            <option value="">All Entity Types</option>
            <?php foreach ($types as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= ($params['client_type'] ?? null) === $value ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <span class="client-type-count" data-client-count><?= e($total) ?> <?= $total === 1 ? 'client' : 'clients' ?></span>
    <noscript><button type="submit">Apply</button></noscript>
</form>
<p class="visually-hidden" role="status" data-directory-status></p>
<div data-client-directory>
    <?php require __DIR__.'/client-directory-rows.php'; ?>
</div>
<?php
workbenchDialog('client-details', 'Client details', 'workbench-wide');
if ($canManage) {
    workbenchDialog('client-groups', 'Client groups');
    workbenchDialog('client-create', 'Add New Practice Client');
    workbenchDialog('client-reveal', 'Admin PAN Decryption');
    workbenchDialog('client-delete', 'Delete client');
    workbenchDialog('client-import', 'Import Client Spreadsheet', content: static function () use ($http): void {
        require __DIR__.'/client-import.php';
    });
}
?>
