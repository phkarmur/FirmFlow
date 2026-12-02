<?php if (!$fragment): ?>
    <h1>Create task</h1>
    <section class="workspace-panel">
<?php endif; ?>
<form class="settings-form task-create-form" action="<?= e($http->url('/api/v1/tasks')) ?>" method="post" data-api-form
    data-record-url="<?= e($http->url('/tasks')) ?>" data-record-label="task" data-period-form
    data-suggest-url="<?= e($http->url('/api/v1/periods/periods/suggest')) ?>"
    data-periods-url="<?= e($http->url('/api/v1/periods/periods')) ?>">
    <div class="task-form-pair">
        <div class="task-client-picker" data-task-client-picker data-client-url="<?= e($http->url('/api/v1/clients')) ?>">
            <label for="create-task-client-fallback">Client *
                <select id="create-task-client-fallback" name="client" required>
                    <option value="">Choose a client</option>
                    <?php foreach ($clients as $client): ?><option value="<?= e($client['id']) ?>"><?= e($client['name']) ?></option><?php endforeach; ?>
                </select>
            </label>
            <label hidden>Client *
                <span class="task-picker-field">
                    <?php icon('Search'); ?>
                    <input type="search" data-client-search autocomplete="off" placeholder="Type client name, GSTIN or full PAN"
                        role="combobox" aria-controls="create-task-client-results" aria-expanded="false" aria-autocomplete="list">
                </span>
            </label>
            <div class="task-picker-results" role="listbox" id="create-task-client-results" hidden></div>
            <small class="muted" data-picker-status role="status"></small>
        </div>
        <label for="create-task-task_type">Task type *
            <select id="create-task-task_type" name="task_type" required>
                <option value="">Select service / task type…</option>
                <?php foreach ($types as $type): ?>
                    <option value="<?= e($type['id']) ?>" data-period-kind="<?= e($type['period_kind']) ?>"><?= e(implode(' → ', [$type['category'], $type['service'], $type['name']])) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
    <div class="task-form-pair">
        <label for="create-task-fy">Financial year
            <select id="create-task-fy" name="fy" data-nullable>
                <option value="">Current FY</option>
                <?php foreach ($years as $year): ?><option value="<?= e($year['id']) ?>">FY <?= e($year['label']) ?></option><?php endforeach; ?>
            </select>
        </label>
        <label for="create-task-period">Period <select id="create-task-period" name="period" data-nullable><option value="">Select period…</option></select></label>
    </div>
    <div class="task-form-pair">
        <label for="create-task-due_date">Due date <input id="create-task-due_date" name="due_date" type="date" data-nullable aria-describedby="task-due-help"></label>
        <label for="create-task-priority">Priority <select id="create-task-priority" name="priority"><option value="normal">Normal</option><option value="high">High</option></select></label>
        <small id="task-due-help" class="muted">Leave blank to use the task type rule.</small>
    </div>
    <div class="task-form-roles">
        <?php foreach (['assigned_user' => 'Assigned to', 'leader_user' => 'Leader', 'manager_user' => 'Manager'] as $name => $label): ?>
            <label for="create-task-<?= e($name) ?>"><?= e($label) ?>
                <select id="create-task-<?= e($name) ?>" name="<?= e($name) ?>" data-nullable>
                    <option value=""><?= $name === 'assigned_user' ? 'Unassigned pool' : 'None' ?></option>
                    <?php foreach ($staff as $person): ?><option value="<?= e($person['id']) ?>"><?= e($person['full_name']) ?></option><?php endforeach; ?>
                </select>
            </label>
        <?php endforeach; ?>
    </div>
    <div class="task-form-pair">
        <label for="create-task-title">Title (optional) <input id="create-task-title" name="title" maxlength="255"></label>
        <label for="create-task-branch">Branch
            <select id="create-task-branch" name="branch" data-nullable>
                <option value="">Use my branch</option>
                <?php foreach ($branches as $branch): ?><option value="<?= e($branch['id']) ?>"><?= e($branch['name']) ?></option><?php endforeach; ?>
            </select>
        </label>
    </div>
    <label for="create-task-description">Notes <textarea id="create-task-description" name="description" rows="2"></textarea></label>
    <p role="status" data-form-status></p>
    <footer class="task-form-actions">
        <?php if ($fragment): ?><button class="secondary-link" type="button" data-task-dialog-cancel>Cancel</button>
        <?php else: ?><a class="secondary-link" href="<?= e($http->url('/tasks')) ?>">Cancel</a><?php endif; ?>
        <button type="submit">Create task</button>
    </footer>
</form>
<?php if (!$fragment): ?></section><?php endif; ?>
