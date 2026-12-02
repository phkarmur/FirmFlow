<details class="workspace-panel">
    <summary>Shift statutory due dates</summary>
    <form method="post" action="<?= e($taskApi('bulk_shift_due_date')) ?>" class="toolbar filters" data-api-form data-confirm="Shift due dates for matching pending tasks?">
        <?php selectField('Task type', 'task_type_id', ['' => 'Choose a task type'] + $types, attributes: ['id' => 'shift-task-type', 'required' => true]); ?>
        <?php if ($value('period') !== ''): ?><input type="hidden" name="period_id" value="<?= e($value('period')) ?>"><?php endif; ?>
        <?php inputField('New due date', 'new_due_date', attributes: ['type' => 'date', 'required' => true]);
        inputField('Reason', 'reason', attributes: ['id' => 'shift-reason']); ?>
        <button type="submit">Shift due dates</button>
        <p role="status" data-form-status></p>
    </form>
</details>
<?php workbenchDialog('task-import', 'Import tasks', content: static function () use ($taskApi): void { ?>
    <form action="<?= e($taskApi('import_spreadsheet')) ?>" class="settings-form" method="post" enctype="multipart/form-data" data-api-form data-import-results data-reset-on-close>
        <a href="<?= e($taskApi('download_template')) ?>">Download task template</a>
        <?php inputField('CSV or Excel file', 'file', attributes: ['type' => 'file', 'accept' => '.csv,.xlsx,.xls', 'required' => true]); ?>
        <button type="submit">Import tasks</button>
        <p role="status" data-form-status></p>
    </form>
<?php }); ?>
