<?php $bulkActions = ['assign' => 'Assign', 'priority' => 'Set priority', 'due_date' => 'Change due date', 'delete' => 'Delete tasks']; ?>
<?php $bulkIcons = ['assign' => 'UserCheck', 'priority' => 'Flame', 'due_date' => 'Calendar', 'delete' => 'Trash2']; ?>
<section class="selected-task-panel" aria-labelledby="selected-task-heading" hidden>
    <h2 id="selected-task-heading" data-selection-summary>Selected task actions</h2>
    <div class="selected-task-actions">
        <?php foreach ($bulkActions as $action => $label): ?>
            <button type="button" class="btn-sm<?= $action === 'delete' ? ' is-danger' : '' ?>" data-bulk-action="<?= e($action) ?>" aria-haspopup="dialog"><?php icon($bulkIcons[$action]); ?><?= e($label) ?></button>
        <?php endforeach; ?>
    </div>
    <button type="button" class="selected-task-clear" data-bulk-clear>Clear selection</button>
</section>
<p class="bulk-task-result" data-bulk-result role="status" tabindex="-1"></p>
<dialog class="workbench-dialog" id="bulk-task-confirmation" aria-labelledby="bulk-task-heading">
    <h2 id="bulk-task-heading"></h2>
    <p data-bulk-description></p>
    <form id="selected-task-actions" method="post" action="<?= e($taskApi('bulk_action')) ?>" class="settings-form" data-api-form>
        <input type="hidden" name="action">
        <div data-bulk-field="assign" hidden><?php selectField('Assignee', 'value', ['' => 'Unassigned pool'] + $staff,
            attributes: ['id' => 'bulk-assignee', 'data-nullable' => true, 'disabled' => true]); ?></div>
        <div data-bulk-field="priority" hidden><?php selectField('Priority', 'value', ['normal' => 'Normal', 'high' => 'High'],
            attributes: ['id' => 'bulk-priority', 'required' => true, 'disabled' => true]); ?></div>
        <div data-bulk-field="due_date" hidden><?php inputField('New due date', 'value', attributes: [
            'id' => 'bulk-due-date', 'type' => 'date', 'required' => true, 'disabled' => true]); ?></div>
        <div data-bulk-field="assign,due_date,delete" hidden><?php inputField('Reason', 'reason', attributes: [
            'minlength' => 3, 'required' => true, 'disabled' => true]); ?></div>
        <p role="status" data-form-status></p>
        <div class="dialog-actions">
            <button type="button" class="secondary-link" data-bulk-cancel autofocus>Cancel</button>
            <button type="submit" data-bulk-confirm>Confirm</button>
        </div>
    </form>
</dialog>
