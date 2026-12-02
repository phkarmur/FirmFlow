<?php
$board = ($_GET['view'] ?? null) === 'board';
$isAdmin = \FirmFlow\Auth::isAdmin($actor);
$statuses = ['not_started' => 'Not Started', 'in_process' => 'In Process', 'on_hold' => 'On Hold', 'completed' => 'Completed', 'deleted' => 'Deleted'];
$filters = ['' => 'All open & done', 'pending' => 'Pending', 'unassigned' => 'Unassigned pool', 'due_today' => 'Due today',
    'overdue' => 'Overdue', 'with_issues' => 'With issues', 'on_hold' => 'On hold', 'completed' => 'Completed'];
$value = static fn (string $key): string => is_string($_GET[$key] ?? null) ? $_GET[$key] : '';
$activeTile = filter_var($value('unassigned'), FILTER_VALIDATE_BOOLEAN) ? 'unassigned' : ($value('tile') ?: $value('date_filter'));
$preserved = ['view' => $board ? 'board' : '', 'tile' => $activeTile];
foreach (['client', 'service', 'period', 'billing_state', 'ordering'] as $field) {
    $preserved[$field] = $value($field);
}
$types = array_column($options['types'], 'name', 'id');
$years = array_column($options['years'], 'label', 'id');
$staff = array_column($options['staff'], 'full_name', 'id');
$moreFilterFields = ['task_type', 'fy', 'user_id', 'role', 'assignee', 'assigner', 'due_from', 'due_to', 'status', 'show_deleted', 'client'];
$activeMore = array_values(array_filter($moreFilterFields, static fn (string $field): bool => $value($field) !== ''));
$exportQuery = array_diff_key($_GET, array_flip(['page', 'format_type']));
$taskApi = static fn (string $operation): string => $http->url('/api/v1/tasks/'.$operation);
$pagination = static function () use ($listing): void {
    if ($listing['total_pages'] <= 1) return;
    ?>
    <nav class="pagination" aria-label="Task pages">
        <?php if ($listing['previous']): ?><a href="<?= e($listing['previous']) ?>">Previous</a><?php endif; ?>
        <span>Page <?= e($listing['current_page']) ?> of <?= e($listing['total_pages']) ?></span>
        <?php if ($listing['next']): ?><a href="<?= e($listing['next']) ?>">Next</a><?php endif; ?>
    </nav>
    <?php
};
?>
<section class="task-workspace">
    <div class="page-heading workbench-heading">
        <div>
            <h1>Practice Tasks</h1>
            <p class="muted">Track, assign, and advance tasks across all services and clients in List or Kanban view.</p>
        </div>
        <div class="workbench-actions task-workspace-actions">
            <a class="secondary-link" href="<?= e($http->url('/reports')) ?>"><?php icon('BarChart3'); ?> Task report</a>
            <nav class="task-view-switch" aria-label="Task layout">
                <?php foreach (['list' => ['List', 'List'], 'board' => ['Kanban', 'Kanban']] as $mode => [$label, $glyph]): ?>
                    <a href="<?= e(taskListUrl($http, array_replace($_GET, ['view' => $mode, 'page' => 1]))) ?>"
                        <?= ($board ? $mode === 'board' : $mode === 'list') ? 'aria-current="page"' : '' ?>><?php icon($glyph); ?><?= e($label) ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if ($isAdmin): ?><button type="button" class="secondary-link" data-open-dialog="task-import"><?php icon('Upload'); ?> Import</button><?php endif; ?>
            <?php if ($canCreate): ?><a class="action-link" href="<?= e($http->url('/tasks/new')) ?>" data-task-create><?php icon('PlusCircle'); ?> New Task</a><?php endif; ?>
        </div>
    </div>
    <form class="task-filters" method="get" action="<?= e($http->url('/tasks')) ?>" data-task-filter-form>
        <?php foreach ($preserved as $field => $saved): ?>
            <?php if ($saved !== ''): ?><input type="hidden" name="<?= e($field) ?>" value="<?= e($saved) ?>"><?php endif; ?>
        <?php endforeach; ?>
        <div class="workspace-panel task-filter-bar">
            <label class="client-search">
                <span class="visually-hidden">Search tasks</span><?php icon('Search'); ?>
                <input name="search" type="search" placeholder="Search task number, title, client, GSTIN or full PAN" value="<?= e($value('search')) ?>" data-task-search autocomplete="off">
                <button type="button" class="btn-icon task-search-clear" data-task-search-clear aria-label="Clear search" title="Clear search"<?= $value('search') === '' ? ' hidden' : '' ?>><?php icon('X'); ?></button>
            </label>
            <label class="task-priority-filter">Priority
                <select name="priority">
                    <?php foreach (['' => 'All Priorities', 'high' => 'High Priority', 'normal' => 'Normal'] as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $value('priority') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <span class="muted" data-task-count><?= e($listing['count']) ?> <?= $listing['count'] === 1 ? 'task' : 'tasks' ?></span>
            <button type="submit" class="secondary-link" data-task-filter-submit>Apply filters</button>
        </div>
        <details class="workspace-panel task-more-filters" data-more-filters<?= $activeMore ? ' open' : '' ?>>
        <summary data-more-filters-summary>
            <span class="task-more-filters-label"><?php icon('SlidersHorizontal'); ?> More filters<?= $activeMore ? ' ('.count($activeMore).' on)' : '' ?><?php icon('ChevronDown', 'task-more-filters-caret'); ?></span>
            <?php if ($activeMore): ?>
                <a class="task-more-filters-clear" href="<?= e(taskListUrl($http, array_diff_key($_GET, array_flip([...$moreFilterFields, 'page'])))) ?>" data-more-filters-clear><?php icon('X'); ?> Clear</a>
            <?php endif; ?>
        </summary>
        <div class="task-filter-fields" role="group" aria-label="Task filters">
            <?php
            selectField('Task type', 'task_type', ['' => 'All task types'] + $types, $value('task_type'));
            selectField('Financial year', 'fy', ['' => 'All financial years'] + $years, $value('fy'));
            if ($isAdmin) selectField('Person', 'user_id', ['' => 'Everyone'] + $staff, $value('user_id'));
            selectField('Task role', 'role', ['' => 'Any role', 'assigned' => 'Assigned', 'leader' => 'Leader', 'manager' => 'Manager', 'member' => 'Member'], $value('role'));
            selectField('Assignee', 'assignee', ['' => 'Any assignee', 'unassigned' => 'Unassigned'] + $staff, $value('assignee'));
            selectField('Assigner', 'assigner', ['' => 'Any assigner'] + $staff, $value('assigner'));
            inputField('Due from', 'due_from', $value('due_from'), ['type' => 'date']);
            inputField('Due to', 'due_to', $value('due_to'), ['type' => 'date']);
            selectField('Status', 'status', ['' => 'All statuses'] + ($isAdmin ? $statuses : array_diff_key($statuses, ['deleted' => true])), $value('status'));
            if ($isAdmin) checkboxField('Include deleted', 'show_deleted', filter_var($value('show_deleted'), FILTER_VALIDATE_BOOLEAN));
            ?>
        </div>
        </details>
    </form>
    <div class="task-navigation">
        <nav class="task-filter-tabs" aria-label="Task filters">
            <?php $tabs = array_replace($_GET, ['page' => 1, 'unassigned' => null, 'date_filter' => null]); ?>
            <?php if ($activeTile && !isset($filters[$activeTile])): ?>
                <a href="<?= e(taskListUrl($http, array_replace($tabs, ['tile' => null]))) ?>" aria-current="page"><?= e(ucwords(str_replace('_', ' ', $activeTile))) ?> ×</a>
            <?php endif; ?>
            <?php foreach ($filters as $key => $label): ?>
                <a href="<?= e(taskListUrl($http, array_replace($tabs, ['tile' => $key ?: null]))) ?>" <?= $activeTile === $key ? 'aria-current="page"' : '' ?>
                    <?= $key === 'unassigned' ? 'class="task-pool-tab"' : '' ?>><?= e($label) ?><?= $activeTile === $key ? ' ('.e($listing['count']).')' : '' ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="workbench-actions task-exports">
            <?php foreach (['csv' => 'CSV', 'xlsx' => 'Excel'] as $format => $name): ?>
                <a class="secondary-link" href="<?= e($taskApi('export').'?'.http_build_query($exportQuery + ['format_type' => $format])) ?>"><?php icon('Download'); ?> <?= e($name) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="task-results" data-task-results>
    <?php if ($board): ?>
        <?php require __DIR__.'/task-board.php'; $pagination(); ?>
    <?php else: ?>
        <div class="workspace-panel table-scroll directory-table task-list-table">
            <table>
                <thead><tr>
                    <?php if ($isAdmin): ?><th scope="col"><input type="checkbox" aria-label="Select all on this page" data-select-page></th><?php endif; ?>
                    <th scope="col">Task Number</th><th scope="col">Client Legal Name</th><th scope="col">Service / Task Type</th><th scope="col">Period</th>
                    <th scope="col">Due Date</th><th scope="col">Assignee</th><th scope="col">Status</th><th scope="col">Action</th>
                </tr></thead>
                <tbody>
                    <?php if (!$listing['results']): ?>
                        <tr><td colspan="<?= $isAdmin ? 9 : 8 ?>"><div class="directory-empty"><?php icon('CheckCircle2'); ?><h2>No matching tasks found</h2><p class="muted">Try clearing your search query or switching tabs.</p></div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($listing['results'] as $task): ?>
                        <?php $href = $http->url('/tasks/'.$task['id']); ?>
                        <tr data-task-row>
                            <?php if ($isAdmin): ?><td><input type="checkbox" form="selected-task-actions" name="ids" value="<?= e($task['id']) ?>" data-array aria-label="Select <?= e($task['task_number']) ?>"></td><?php endif; ?>
                            <td><a class="task-reference" href="<?= e($href) ?>" data-task-open title="<?= e($task['title']) ?>"><?php if ($task['priority'] === 'high'): ?><span class="task-priority-dot" aria-label="High priority"></span><?php endif; ?><?= e($task['task_number']) ?></a></td>
                            <td><strong><?= e($task['client_name']) ?></strong><br><small class="muted"><?= e($task['client_pan'] ?: 'No PAN') ?></small></td>
                            <td><?= e($task['task_type_name']) ?><?php if ($task['title'] && $task['title'] !== $task['task_type_name']): ?><br><small class="muted"><?= e($task['title']) ?></small><?php endif; ?></td>
                            <td><?= e($task['period_label'] ?: ($task['fy_label'] ?: '—')) ?></td>
                            <td><?php require __DIR__.'/task-due-chip.php'; ?></td>
                            <td><?php if ($task['assigned_user']): ?><?= e($task['assigned_user_name']) ?><?php else: ?><span class="task-state task-unassigned">Unassigned</span><?php endif; ?></td>
                            <td><span class="task-state" data-state="<?= e($task['status']) ?>"><?= e($statuses[$task['status']]) ?></span></td>
                            <td><?php if (\FirmFlow\Auth::mayPickUpTask($firm, $task)): require __DIR__.'/task-pickup.php'; else: ?><a href="<?= e($href) ?>" data-task-open>View details →</a><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <div class="directory-footer">
                <?php if ($listing['results']): $first = 1 + ($listing['current_page'] - 1) * $listing['page_size']; ?><span>Showing <?= e($first) ?>–<?= e($first + count($listing['results']) - 1) ?> of <?= e($listing['count']) ?></span><?php endif; ?>
                <?php $pagination(); ?>
            </div>
        </div>
    <?php endif; ?>
    </div>
    <?php if (!$board && $isAdmin) require __DIR__.'/task-bulk-form.php'; ?>
    <?php if ($isAdmin) require __DIR__.'/task-list-tools.php'; ?>
</section>
<?php require __DIR__.'/task-dialogs.php'; ?>
