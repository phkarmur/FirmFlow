<?php

use FirmFlow\TaskOverviewReport;

$scope = ['firm' => 'Whole firm', 'mine' => 'My work'];
foreach ($people as $person) {
    $scope[$person['id']] = $person['full_name'].($person['is_active'] ? '' : ' (inactive)');
}
// Theme palette: emerald-600 first, then Tailwind blue / amber / violet / cyan / pink, slate for "Other".
$palette = ['#059669', '#3b82f6', '#f59e0b', '#8b5cf6', '#06b6d4', '#ec4899', '#94a3b8'];
// Status keeps the meaning of the status chips: slate, blue, amber, emerald.
$statusPalette = ['#94a3b8', '#3b82f6', '#f59e0b', '#059669'];
$metricIcons = ['completed' => 'CheckCircle2', 'updated' => 'RefreshCw', 'created' => 'PlusCircle', 'due' => 'CalendarClock'];
$total = $data['counts']['total'];
?>
<section class="task-report">
    <div class="page-heading workbench-heading">
        <div><h1>Reports &amp; Analytics</h1><p class="muted">Task overview · <?= e($scope[$data['scope']]) ?></p></div>
        <form class="task-report-filters" method="get" action="<?= e($http->url('/reports')) ?>" data-report-filters>
            <?php if ($admin) selectField('Report for', 'scope', $scope, $data['scope']); ?>
            <?php selectField('Trend period', 'weeks', TaskOverviewReport::WEEKS, (string) $data['weeks']); ?>
            <button type="submit" class="btn-sm btn-primary" data-report-run>Apply</button>
        </form>
    </div>
    <?php if ($admin): ?>
        <nav class="report-switcher" aria-label="Reports">
            <a href="<?= e($http->url('/reports')) ?>" aria-current="page"><?php icon('BarChart3'); ?> Task overview</a>
            <?php foreach ($labels as $key => $caption): ?>
                <a href="<?= e($http->url('/reports?report='.rawurlencode($key))) ?>"><?= e($caption) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
    <div class="task-report-metrics" aria-label="Seven-day summary">
        <?php foreach (['completed' => ['Completed', 'Last 7 days'], 'updated' => ['Updated', 'Last 7 days'],
            'created' => ['Created', 'Last 7 days'], 'due' => ['Due soon', 'Next 7 days']] as $key => [$label, $period]): ?>
            <section class="workspace-panel task-report-metric task-report-metric-<?= e($key) ?>">
                <span class="task-report-metric-icon" aria-hidden="true"><?php icon($metricIcons[$key]); ?></span>
                <div>
                    <h2><?= e($label) ?></h2>
                    <strong><?= e($data['counts'][$key]) ?></strong>
                    <span class="muted"><?= e($period) ?></span>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
    <div class="task-report-breakdowns">
        <?php foreach ([
            'status' => ['Status overview', 'A snapshot of where tasks stand.'],
            'type' => ['Types of work', 'Breakdown of tasks by task type.'],
            'assignee' => ['Team workload', 'How tasks are spread across assignees.'],
        ] as $key => [$label, $description]): ?>
            <section class="workspace-panel task-report-card">
                <h2><?= e($label) ?></h2>
                <p class="muted"><?= e($description) ?></p>
                <?php if (!$total): ?>
                    <p class="muted task-report-empty">No tasks in this view.</p>
                <?php else:
                    $segments = [];
                    $offset = 0;
                    $colors = $key === 'status' ? $statusPalette : $palette;
                    foreach ($data['breakdowns'][$key] as $index => $entry) {
                        if (!$entry['total']) continue;
                        $next = $offset + $entry['total'];
                        $segments[] = $colors[$index].' '.round($offset * 100 / $total, 4).'% '.round($next * 100 / $total, 4).'%';
                        $offset = $next;
                    }
                    $summary = implode(', ', array_map(static fn ($entry) => $entry['label'].' '.$entry['total'], $data['breakdowns'][$key]));
                ?>
                    <div class="task-report-donut">
                        <div class="task-report-ring" role="img" aria-label="<?= e($label.': '.$summary) ?>" style="--segments:<?= e(implode(', ', $segments)) ?>">
                            <div><strong><?= e($total) ?></strong><span>Total tasks</span></div>
                        </div>
                        <ul class="task-report-key">
                            <?php foreach ($data['breakdowns'][$key] as $index => $entry): ?>
                                <li<?= $entry['total'] ? '' : ' class="is-empty"' ?>>
                                    <span class="task-report-swatch" style="--swatch:<?= e($colors[$index]) ?>" aria-hidden="true"></span>
                                    <span class="task-report-key-label" title="<?= e($entry['label']) ?>"><?= e($entry['label']) ?></span>
                                    <strong><?= e((string) $entry['total']) ?></strong>
                                    <span class="task-report-key-share"><?= e((string) round($entry['total'] * 100 / $total)) ?>%</span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
    <div class="task-report-trends">
        <?php foreach ([
            'created' => ['Task creation trend', 'Tasks created each week.'],
            'completed' => ['Task completion trend', 'Completed tasks by week of completion.'],
            'cycle' => ['Average cycle time', 'Days from first recorded In progress status to completion.'],
            'lead' => ['Average lead time', 'Days from creation to completion.'],
        ] as $key => [$label, $description]): ?>
            <?php $series = array_column($data['trends'], $key);
            $max = max(1, ...$series);
            $hasData = in_array($key, ['cycle', 'lead'], true) ? count(array_filter($series, static fn ($value) => $value !== null)) > 0 : array_sum($series) > 0; ?>
            <section class="workspace-panel task-report-card task-report-trend">
                <h2><?= e($label) ?></h2>
                <p class="muted"><?= e($description) ?></p>
                <?php if (!$hasData): ?>
                    <p class="muted task-report-empty">No activity in this period.</p>
                <?php else: ?>
                    <div class="task-report-plot" aria-hidden="true">
                        <div class="task-report-scale"><span><?= e((string) $max) ?></span><span><?= e((string) round($max / 2, 1)) ?></span><span>0</span></div>
                        <div class="task-report-bars">
                            <?php foreach ($data['trends'] as $week): ?>
                                <div class="task-report-week" title="<?= e($week['week'].': '.($week[$key] ?? 'No data')) ?>">
                                    <?php if ($week[$key] !== null): ?>
                                        <div class="task-report-bar" style="--value:<?= e((string) round($week[$key] * 100 / $max, 3)) ?>%"><b><?= e((string) $week[$key]) ?></b></div>
                                    <?php endif; ?>
                                    <span><?= e((new DateTimeImmutable($week['week']))->format('j M')) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <details class="task-report-values">
                        <summary>Weekly values</summary>
                        <table>
                            <thead><tr><th scope="col">Week of</th><th scope="col"><?= in_array($key, ['cycle','lead'], true) ? 'Days' : 'Tasks' ?></th></tr></thead>
                            <tbody>
                                <?php foreach ($data['trends'] as $week): ?>
                                    <tr><th scope="row"><?= e(firmDate($week['week'], $firm)) ?></th><td><?= e((string) ($week[$key] ?? '—')) ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </details>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
    <section class="workspace-panel task-report-card">
        <h2>Task details</h2>
        <?php $listing = $data['tasks']; ?>
        <?php if (!$listing['results']): ?>
            <p class="muted">No tasks in this view.</p>
        <?php else: ?>
            <div class="table-scroll" role="region" aria-label="Task details table" tabindex="0">
                <table>
                    <thead><tr><th scope="col">Task</th><th scope="col">Client</th><th scope="col">Type</th>
                        <th scope="col">Status</th><th scope="col">Priority</th><th scope="col">Assignee</th><th scope="col">Due date</th></tr></thead>
                    <tbody>
                    <?php foreach ($listing['results'] as $task): ?>
                        <tr>
                            <td><a href="<?= e($http->url('/tasks/'.$task['id'])) ?>"><?= e($task['task_number']) ?></a><br><?= e($task['title']) ?></td>
                            <td><?= e($task['client']) ?></td><td><?= e($task['task_type']) ?></td>
                            <td><span class="task-state" data-state="<?= e($task['status']) ?>"><?= e(TaskOverviewReport::STATUS[$task['status']]) ?></span></td>
                            <td><?= e(ucfirst($task['priority'])) ?></td><td><?= e($task['assignee']) ?></td>
                            <td><?= e(firmDate($task['due_date'], $firm)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($listing['total_pages'] > 1): ?>
                <nav class="pagination" aria-label="Report pages">
                    <?php if ($listing['previous']): ?><a href="<?= e($listing['previous']) ?>">Previous</a><?php endif; ?>
                    <span>Page <?= e($listing['current_page']) ?> of <?= e($listing['total_pages']) ?></span>
                    <?php if ($listing['next']): ?><a href="<?= e($listing['next']) ?>">Next</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</section>
