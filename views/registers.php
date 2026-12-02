<?php
/** @var string $tab 'dsc' | 'documents' */
$query = static fn (array $values): string => ($values = array_filter($values, static fn ($value) => $value !== '' && $value !== null)) ? '?'.http_build_query($values) : '';
$tabUrl = $http->url('/registers/'.$tab);
?>
<div class="page-heading workbench-heading register-heading">
    <div>
        <h1>DSC &amp; Documents</h1>
        <p class="muted">Digital signature tokens held for clients, and the inward / outward register of physical documents.</p>
    </div>
    <div class="workbench-actions">
        <?php if ($tab === 'dsc'): ?>
            <a class="action-link" href="<?= e($http->url('/registers/dsc/new')) ?>" data-open-dialog="register-dialog" data-dialog-title="Add DSC"><?php icon('Plus'); ?> Add DSC</a>
        <?php else: ?>
            <a class="secondary-link" href="<?= e($http->url('/api/v1/registers/documents').$query($filters + ['export' => 'csv'])) ?>" download><?php icon('Download'); ?> Export CSV</a>
            <a class="action-link" href="<?= e($http->url('/registers/documents/new').$query(['client' => $filters['client'], 'task' => $filters['task']])) ?>" data-open-dialog="register-dialog" data-dialog-title="Record document"><?php icon('Plus'); ?> Record document</a>
        <?php endif; ?>
    </div>
</div>
<nav class="register-tabs" aria-label="Registers">
    <a href="<?= e($http->url('/registers/dsc')) ?>"<?= $tab === 'dsc' ? ' aria-current="page"' : '' ?>><?php icon('Fingerprint'); ?> DSC register</a>
    <a href="<?= e($http->url('/registers/documents')) ?>"<?= $tab === 'documents' ? ' aria-current="page"' : '' ?>><?php icon('FolderOpen'); ?> Document register</a>
</nav>
<?php require __DIR__.'/register-'.($tab === 'dsc' ? 'dsc' : 'document').'-list.php'; ?>
<?php if ($lastPage > 1): ?>
    <nav class="pagination register-pagination workspace-panel" aria-label="Register pages">
        <?php if ($pageNumber > 1): ?><a href="<?= e($tabUrl.$query(array_replace($filters, ['page' => $pageNumber - 1]))) ?>">Previous</a><?php else: ?><span></span><?php endif; ?>
        <span>Page <?= e($pageNumber) ?> of <?= e($lastPage) ?></span>
        <?php if ($pageNumber < $lastPage): ?><a href="<?= e($tabUrl.$query(array_replace($filters, ['page' => $pageNumber + 1]))) ?>">Next</a><?php else: ?><span></span><?php endif; ?>
    </nav>
<?php endif; ?>
<?php
workbenchDialog('register-dialog', 'Register', 'workbench-wide register-dialog');
workbenchDialog('register-dialog-sm', 'Register', 'register-dialog');
?>
