<?php $endpoint=$http->url('/api/v1/bulk/batches'.($batch ? '/'.$batch['id'] : '')); ?>
<form class="batch-editor" method="post" action="<?= e($endpoint) ?>" data-api-form<?= $batch ? ' data-method="PATCH"' : '' ?> data-workbench-close data-redirect="<?= e($http->url('/batches')) ?>">
    <?php require __DIR__.'/batch-form.php'; ?>
    <p role="status" data-form-status></p>
    <div class="team-dialog-actions">
        <button type="button" data-close-dialog data-return-url="<?= e($http->url('/batches')) ?>">Cancel</button>
        <button type="submit">Save</button>
    </div>
</form>
