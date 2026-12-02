<?php $endpoint=$http->url('/api/v1/bulk/batches/'.$batch['id']); ?>
<div class="page-heading"><h1><?= e($batch['name']) ?></h1><a href="<?= e($http->url('/batches')) ?>">Back to batches</a></div>
<section class="workspace-panel"><h2>Preview a run</h2>
    <form action="<?= e($endpoint.'/preview') ?>" method="post" class="settings-form" data-api-form data-record-label="run" data-record-url="<?= e($http->url('/batches/'.$batch['id'].'/runs')) ?>">
        <?php selectField('Period','period_id',$periodOptions,$suggested['id'] ?? null,['required'=>true]); actionEnd('Preview'); ?>
</section>
<section class="workspace-panel"><h2>Run history</h2>
    <?php if (!$runs): ?><p>No runs yet.</p><?php endif; ?>
    <?php foreach ($runs as $run): ?>
        <p><a href="<?= e($http->url('/batches/'.$batch['id'].'/runs/'.$run['id'])) ?>"><?= e($run['period_label'].' · '.ucfirst($run['status'])) ?></a>
            · <?= e(firmDate($run['run_at'],$firm,true)) ?> · <?= e($run['created_count']) ?> created</p>
    <?php endforeach; ?>
</section>
<details class="workspace-panel"><summary>Edit batch</summary>
    <form action="<?= e($endpoint) ?>" method="post" class="settings-form" data-api-form data-method="PATCH" data-reload>
        <?php require __DIR__.'/batch-form.php'; actionEnd('Save batch'); ?>
    <?php actionStart($endpoint,'DELETE',attributes:['data-reload'=>false,'data-redirect'=>$http->url('/batches'),'data-confirm'=>'Delete this batch and its run history?']);
        actionEnd('Delete batch'); ?>
</details>
