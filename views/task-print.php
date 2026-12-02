<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($task['task_number']) ?></title>
    <style>
        body { font: .8125rem system-ui, sans-serif; color: #111; margin: 1.5rem; }
        h1 { font-size: 1.2rem; margin: 0 0 .25rem; }
        h2 { font-size: .875rem; margin: 1.125rem 0 .4rem; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #ddd; padding: .3rem .4rem; text-align: left; vertical-align: top; }
        tr { break-inside: avoid; }
        dt, p { margin: .25rem 0; }
        dd { margin-left: 0; font-weight: 600; }
        dl { display: grid; grid-template-columns: repeat(3, 1fr); gap: .5rem; }
        .notes { white-space: pre-wrap; overflow-wrap: anywhere; }
        .muted { color: #555; }
        @media screen and (max-width: 30rem) {
            body { margin: 1rem; overflow-wrap: anywhere; }
            dl { grid-template-columns: repeat(3, minmax(0, 1fr)); }
            table { table-layout: fixed; }
        }
        @media print { button { display: none; } }
    </style>
</head>
<body>
    <?php $format = fn (?string $date, bool $withTime = false): string => firmDate($date, $firm, $withTime); ?>
    <header>
        <h1><?= e($task['task_number']) ?> · <?= e($task['title']) ?></h1>
        <p class="muted"><?= e($task['client_name']) ?> · <?= e($task['task_type_name']) ?>
            <?php if ($period = $task['period_label'] ?: $task['fy_label']): ?> · <?= e($period) ?><?php endif; ?>
        </p>
        <button type="button" id="print-task">Print / Save as PDF</button>
    </header>
    <dl>
        <?php foreach (['Status' => ucwords(str_replace('_', ' ', $task['status'])), 'Due' => $format($task['due_date']),
            'Priority' => ucfirst($task['priority']), 'Assigned to' => $task['assigned_user_name'],
            'Leader' => $task['leader_user_name'] ?: '—', 'Manager' => $task['manager_user_name'] ?: '—'] as $label => $value): ?>
            <div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <?php if ($task['description']): ?><h2>Notes</h2><p class="notes"><?= e($task['description']) ?></p><?php endif; ?>
    <?php
    $sections = [
        'Milestones' => [['Milestone', 'Status', 'Completed by', 'Completed at'],
            array_map(fn ($step) => [$step['milestone_name'], ucfirst($step['status']), $step['done_by_name'], $format($step['done_at'], true)], $task['milestones'])],
        'Checklist' => [['Status', 'Item', 'Requirement'],
            array_map(fn ($item) => [$item['is_done'] ? 'Done' : 'Open', $item['text'], $item['is_mandatory'] ? 'Mandatory' : ''], $task['todos'])],
        'Issues' => [['Issue', 'Status', 'Details', 'Resolution'],
            array_map(fn ($item) => [$item['label_name'], ucfirst($item['status']), $item['detail'], $item['resolution_note']], $task['issues'])],
        'Comments' => [['Date', 'Author', 'Comment'],
            array_map(fn ($item) => [$format($item['created_at'], true), $item['user_name'], $item['body']], $task['comments'])],
        'Time logs' => [['Work date', 'Team member', 'Minutes', 'Note'],
            array_map(fn ($item) => [$format($item['work_date']), $item['user_name'], $item['minutes'], $item['note']], $task['time_logs'])],
    ];
    ?>
    <?php foreach ($sections as $heading => [$columns, $rows]): ?>
        <section>
            <h2><?= e($heading) ?></h2>
            <?php if (!$rows): ?><p class="muted">No entries.</p><?php else: ?>
                <table>
                    <thead><tr><?php foreach ($columns as $column): ?><th scope="col"><?= e($column) ?></th><?php endforeach; ?></tr></thead>
                    <tbody><?php foreach ($rows as $row): ?><tr><?php foreach ($row as $value): ?><td class="notes"><?= e($value) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
                </table>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
    <p class="muted">Printed <?= e($format(gmdate('c'), true)) ?></p>
    <script>
        document.querySelector('#print-task').addEventListener('click', () => window.print());
        if (new URLSearchParams(location.search).get('print') === '1') window.addEventListener('load', () => window.print());
    </script>
</body>
</html>
