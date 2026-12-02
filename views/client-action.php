<?php if ($part === 'client-detail'): ?>
    <h1><?= e($heading) ?></h1>
    <?php require __DIR__.'/client-detail.php'; ?>
    <?php if ($canManage && $client['pan_masked']): ?>
        <p><a class="btn btn-secondary" href="<?= e($http->url('/clients/'.$client['id'].'/reveal')) ?>" data-open-dialog="client-reveal"><?php icon('Eye'); ?> Reveal PAN</a></p>
        <?php workbenchDialog('client-reveal', 'Admin PAN Decryption'); ?>
    <?php endif; ?>
<?php else: ?>
    <h1><?= e($heading) ?></h1>
    <section class="workspace-panel">
        <?php require __DIR__.'/'.$part.'.php'; ?>
    </section>
    <?php if ($part === 'client-edit' && $client): ?>
        <a href="<?= e($http->url('/clients/'.$client['id'])) ?>">View client</a>
    <?php elseif ($part !== 'client-edit'): ?>
        <a href="<?= e($http->url('/clients')) ?>">Back to Clients Directory</a>
    <?php endif; ?>
<?php endif; ?>
