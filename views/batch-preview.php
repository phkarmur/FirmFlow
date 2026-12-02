<?php $endpoint=$http->url('/api/v1/bulk/batches/'.$batch['id']); ?>
<form action="<?= e($endpoint.'/preview') ?>" method="post" class="batch-preview-form" data-api-form data-batch-preview>
    <?php selectField('Period','period_id',$periodOptions,$suggested['id'] ?? null,['required'=>true]); actionEnd('Preview'); ?>
<section data-batch-result hidden>
    <p class="batch-warning" data-batch-count role="status"></p>
    <div class="batch-results-table"><div class="workspace-panel table-scroll"><table>
        <thead><tr><th scope="col">Client</th><th scope="col">Outcome</th><th scope="col">Details</th></tr></thead><tbody></tbody>
    </table></div></div>
    <form action="<?= e($endpoint.'/commit') ?>" method="post" data-api-form data-workbench-close data-batch-commit>
        <input type="hidden" name="run_id"><p role="status" data-form-status></p>
        <div class="team-dialog-actions"><button type="button" data-close-dialog>Cancel</button><button type="submit" data-batch-create disabled>Create tasks</button></div>
    </form>
</section>
