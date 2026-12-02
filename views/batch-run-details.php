<p><?= e(ucfirst($run['status'])) ?> · <?= e($run['created_count']) ?> <?= $run['status']==='preview' ? 'to create' : 'created' ?> · <?= e($run['skipped_count']) ?> skipped · <?= e($run['error_count']) ?> errors</p>
<?php if ($run['status']==='preview' && $run['created_count']>0): ?>
    <?php actionStart($http->url('/api/v1/bulk/batches/'.$batch['id'].'/commit'),hidden:['run_id'=>$run['id']],attributes:['data-confirm'=>'Create tasks for the clients in this preview?']);
        echo '<button type="submit">'; icon('CheckCircle2'); echo ' Commit run</button>'; actionEnd(); ?>
<?php endif; ?>
<div class="batch-results-table"><div class="workspace-panel table-scroll"><table>
    <thead><tr><th>Client</th><th>Task</th><th>Outcome</th><th>Details</th></tr></thead>
    <tbody>
        <?php foreach ($run['items'] as $item): ?>
            <tr><td><?= e($item['client_name']) ?></td>
                <td><?php if ($item['task']): ?><a href="<?= e($http->url('/tasks/'.$item['task'])) ?>"><?= e($item['task_number']) ?></a><?php endif; ?></td>
                <td><span class="batch-outcome" data-outcome="<?= e($item['outcome']) ?>"><?= e(ucfirst(str_replace('_',' ',$item['outcome']))) ?></span></td>
                <td><?= e($item['message']) ?></td></tr>
        <?php endforeach; ?>
    </tbody>
</table></div></div>
