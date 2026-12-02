    <div class="page-heading dashboard-heading">
        <div>
            <h1><?= e($showOffice ? 'Practice Command Center' : 'My Work Dashboard') ?></h1>
            <p class="muted"><?= e($showOffice
                ? 'Real-time overview of compliance deadlines, workflow stages, and firm-wide task delivery.'
                : 'Your assigned statutory tasks, upcoming client due dates, and open checklist items.') ?></p>
        </div>
        <div class="dashboard-header-actions">
            <?php if (\FirmFlow\Auth::isAdmin($actor)): ?>
                <div class="dashboard-controls">
                    <nav class="view-tabs" aria-label="Dashboard scope">
                        <a href="<?= e($http->url('/')) ?>" <?php if ($showOffice): ?> aria-current="page" <?php endif; ?>>Office</a>
                        <a href="<?= e($http->url('/?scope=mine')) ?>" <?php if (!($showOffice)): ?> aria-current="page" <?php endif; ?>>My Work</a>
                    </nav>
                    <?php if ($showOffice): ?>
                        <form method="get" action="<?= e($http->url('/')) ?>" class="dashboard-year">
                            <label for="fy_id">Financial year
                                <select name="fy_id" id="fy_id">
                                <option value="">All financial years</option>
                                <?php foreach ($years as $year): ?><option value="<?= e($year['id']) ?>" <?= ($selectedYear === $year['id']) ? 'selected' : '' ?>><?= e($year['label']) ?></option><?php endforeach; ?>
                                </select>
                            </label>
                            <button type="submit" class="btn-secondary">Apply</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if (\FirmFlow\Auth::mayCreateTasks($actor, $firm)): ?>
                <a class="action-link dashboard-create" href="<?= e($http->url('/tasks/new')) ?>" data-task-create><?php icon('PlusCircle'); ?> Create Task</a>
            <?php endif; ?>
        </div>
    </div>
    <section class="workspace-panel dashboard-calendar">
        <div class="dashboard-section-heading">
            <h2><?php icon('ShieldCheck'); ?> Statutory Compliance Calendar &amp; Due Date Horizon</h2>
            <span>Indian CA / CS Statutory Calendar</span>
        </div>
        <?php if (!$events): ?>
            <p class="dashboard-calendar-empty">No calendar items are enabled.<?php if (\FirmFlow\Auth::isAdmin($actor)): ?> Add them in <a href="<?= e($http->url('/settings')) ?>">Settings</a>.<?php endif; ?></p>
        <?php else: ?>
            <div class="dashboard-calendar-grid">
                <?php foreach ($events as $event): ?>
                    <article data-compliance-state="<?= e($event['state']) ?>">
                        <div>
                            <div class="dashboard-calendar-title"><span class="event-code"><?= e($event['code']) ?></span><strong><?= e($event['title']) ?></strong></div>
                            <?php if ($event['description']): ?><p><?= e($event['description']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <span class="event-date" title="Next due <?= e(firmDate($event['next_due_date'], $firm)) ?>"><?= e($event['due_text']) ?></span>
                            <?php if ($event['state'] !== 'normal'): ?>
                                <small><?= e($event['state'] === 'due_today' ? 'Due today' : 'Due in '.$event['days_left'].($event['days_left'] === 1 ? ' day' : ' days')) ?></small>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php
        $metricIcons = [
            'pending'=>'Clock','overdue'=>'AlertTriangle','due_today'=>'Calendar','due_in_7_days'=>'Calendar',
            'with_issues'=>'AlertCircle','unassigned'=>'Layers','completed_fy'=>'CheckCircle2',
            'not_started'=>'Clock','in_process'=>'Clock','on_hold'=>'AlertCircle','priority_high'=>'Flame',
            'long_due'=>'AlertTriangle','unbilled'=>'ArrowUpRight','completed_this_month'=>'CheckCircle2',
        ];
        $metricHelp = [
            'pending' => 'Open tasks awaiting completion.',
            'overdue' => 'Open tasks with a deadline before today.',
            'due_today' => 'Open tasks due today.',
            'due_in_7_days' => 'Open tasks due over the next seven days.',
            'with_issues' => 'Tasks with an open issue.',
            'unassigned' => 'Open tasks awaiting assignment or pickup.',
            'completed_fy' => 'Tasks completed in the applicable financial year.',
            'completed_this_month' => 'Your assignments completed this month.',
            'not_started' => 'Tasks where work has yet to start.',
            'in_process' => 'Tasks where work has started.',
            'on_hold' => 'Tasks paused with a reason.',
            'priority_high' => 'Open tasks marked high priority.',
            'long_due' => 'Open tasks older than the threshold set by your firm.',
            'unbilled' => 'Completed tasks awaiting billing.',
        ];
    ?>
    <div class="dashboard-tiles">
        <?php foreach ($tiles as [$label,$count,$tile]): ?>
            <a class="dashboard-tile" data-metric="<?= e($tile) ?>" href="<?= e(taskListUrl($http, array_filter(['tile' => $tile, 'role' => (!$showOffice && $tile !== 'unassigned') ? 'assigned' : null, 'fy' => $selectedYear]))) ?>">
                <span class="dashboard-tile-label"><?= e($label) ?> <span class="dashboard-metric-help" title="<?= e($metricHelp[$tile]) ?>"><?php icon('CircleHelp'); ?><span class="visually-hidden"><?= e($metricHelp[$tile]) ?></span></span></span>
                <span class="tile-icon"><?php icon($metricIcons[$tile] ?? 'Clock'); ?></span>
                <strong><?= e($count) ?></strong><small>View list →</small>
            </a>
        <?php endforeach; ?>
        <?php foreach ($registerTiles as [$label, $count, $tile, $link, $glyph, $help]): ?>
            <a class="dashboard-tile" data-metric="<?= e($tile) ?>" href="<?= e($http->url($link)) ?>">
                <span class="dashboard-tile-label"><?= e($label) ?> <span class="dashboard-metric-help" title="<?= e($help) ?>"><?php icon('CircleHelp'); ?><span class="visually-hidden"><?= e($help) ?></span></span></span>
                <span class="tile-icon"><?php icon($glyph); ?></span>
                <strong><?= e($count) ?></strong><small><?= $tile === 'billing_outstanding' ? 'View billing' : 'View register' ?> →</small>
            </a>
        <?php endforeach; ?>
    </div>
    <?php if ($byRole): ?>
        <section class="workspace-panel"><h2>My pending tasks by role</h2>
            <?php foreach ($byRole as $role => $count): ?><a class="role-metric" href="<?= e(taskListUrl($http, ['tile'=>'pending','role'=>$role])) ?>"><?= e(ucfirst($role)) ?> <?= e($count) ?></a><?php endforeach; ?>
        </section>
    <?php endif; ?>
    <?php if ($urgent): ?>
        <section class="workspace-panel dashboard-watchlist">
            <div class="dashboard-section-heading">
                <h2><?php icon('Flame'); ?> Urgent Priority &amp; Upcoming Deadlines</h2>
                <a href="<?= e(taskListUrl($http, array_filter(['fy' => $selectedYear, 'role' => $showOffice ? null : 'assigned']))) ?>">View all tasks <span aria-hidden="true">→</span></a>
            </div>
            <?php foreach ($urgent as $task): ?>
                <a class="dashboard-watch-row" data-task-open href="<?= e($http->url('/tasks/'.$task['id'])) ?>">
                    <span class="task-number"><?= e($task['task_number']) ?></span>
                    <span><strong><?= e($task['client_name']) ?></strong><small><?= e($task['task_type_name_snapshot']) ?></small></span>
                    <span class="watch-assignee">Assignee <strong><?= e($task['assignee'] ?? 'Unassigned Pool') ?></strong></span>
                    <span class="watch-due" data-overdue="<?= e($task['due_date'] < $day ? 'true' : 'false') ?>">Due <?= e(firmDate($task['due_date'], $firm)) ?></span>
                </a>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

<?php require __DIR__.'/personal.php'; ?>
<?php $canCreate = \FirmFlow\Auth::mayCreateTasks($actor, $firm); require __DIR__.'/task-dialogs.php'; ?>
