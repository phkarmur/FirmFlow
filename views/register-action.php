<div class="page-heading workbench-heading">
    <div>
        <h1><?= e($title) ?></h1>
        <p class="muted"><a href="<?= e($backUrl) ?>">← Back to the register</a></p>
    </div>
</div>
<section class="workspace-panel register-action-panel">
    <?php require __DIR__.'/'.$part.'.php'; ?>
</section>
<?php
// Links inside the panel (give out / receive back) open in this dialog when JavaScript runs.
workbenchDialog('register-dialog', 'Register', 'workbench-wide register-dialog');
workbenchDialog('register-dialog-sm', 'Register', 'register-dialog');
?>
