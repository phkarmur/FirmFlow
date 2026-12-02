<p>Delete <strong><?= e($client['name']) ?></strong>?</p>
<p class="muted">Clients with associated tasks must be deactivated from their details.</p>
<form class="settings-form" method="post" action="<?= e($http->url('/api/v1/clients/'.$client['id'])) ?>"
    data-api-form data-method="DELETE" data-workbench-close data-redirect="<?= e($http->url('/clients')) ?>">
    <button type="submit" class="btn-danger">Delete Client</button>
    <p role="status" data-form-status></p>
</form>
