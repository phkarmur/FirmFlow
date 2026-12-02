<div class="client-groups">
    <form class="client-group-add" action="<?= e($http->url('/api/v1/clients/groups')) ?>" method="post" data-api-form data-reload>
        <div class="client-group-add-row">
            <label for="new-group-name" class="visually-hidden">New group name</label>
            <input id="new-group-name" name="name" maxlength="150" required placeholder="e.g. Sharma family">
            <button type="submit"><?php icon('Plus'); ?> Add</button>
        </div>
        <p role="status" data-form-status></p>
    </form>
    <ul class="client-group-list">
        <?php if (!$groups): ?>
            <li class="client-group-empty muted">No groups yet. Put a client in a group from the client's Details tab.</li>
        <?php endif; ?>
        <?php foreach ($groups as $group): ?>
            <?php $url = $http->url('/api/v1/clients/groups/'.$group['id']); $count = (int) ($group['client_count'] ?? 0); ?>
            <li class="client-group-item" data-group-item>
                <div class="client-group-row" data-group-view>
                    <span class="client-group-name"><?= e($group['name']) ?> <span class="muted">(<?= e($count) ?>)</span></span>
                    <span class="client-row-icons">
                        <button type="button" class="btn-icon" data-group-rename aria-label="Rename <?= e($group['name']) ?>" title="Rename"><?php icon('Pencil'); ?></button>
                        <form class="client-inline-form" action="<?= e($url) ?>" method="post" data-api-form data-method="DELETE" data-reload
                            data-confirm="Delete group &quot;<?= e($group['name']) ?>&quot;? Its <?= e($count) ?> client(s) stay, without a group.">
                            <button type="submit" class="btn-icon is-danger" aria-label="Delete <?= e($group['name']) ?>" title="Delete"><?php icon('Trash2'); ?></button>
                            <span role="status" class="client-inline-status" data-form-status></span>
                        </form>
                    </span>
                </div>
                <form class="client-group-rename" action="<?= e($url) ?>" method="post" data-api-form data-method="PATCH" data-reload data-group-form hidden>
                    <div class="client-group-add-row">
                        <label class="visually-hidden" for="group-<?= e($group['id']) ?>">Group name</label>
                        <input id="group-<?= e($group['id']) ?>" name="name" value="<?= e($group['name']) ?>" maxlength="150" required>
                        <button type="submit" class="btn-sm btn-primary">Save</button>
                        <button type="button" class="btn-sm" data-group-cancel>Cancel</button>
                    </div>
                    <p role="status" data-form-status></p>
                </form>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
