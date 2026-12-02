<div class="page-heading">
    <h1>Compliance calendar</h1>
    <?php if ($canManage): ?>
        <a class="action-link" href="<?= e($http->url('/services/compliance-calendar/new')) ?>" data-open-dialog="catalog-editor" data-dialog-title="Add calendar event">Add event</a>
    <?php endif; ?>
</div>
<?php require __DIR__.'/catalog-calendar-table.php'; ?>
<?php if ($canManage) workbenchDialog('catalog-editor', 'Calendar event'); ?>
