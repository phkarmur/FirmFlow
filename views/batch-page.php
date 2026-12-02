<?php if ($partial === 'batch-editor'): ?>
    <h1><?= e($title) ?></h1>
<?php else: ?>
    <div class="page-heading"><h1><?= e($title) ?></h1><a href="<?= e($http->url('/batches')) ?>">Back to batches</a></div>
<?php endif; ?>
<section class="workspace-panel"><?php require __DIR__.'/'.$partial.'.php'; ?></section>
