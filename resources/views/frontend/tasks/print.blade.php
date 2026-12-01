<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $task->task_number }}</title>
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
        @media print { button { display: none; } }
    </style>
</head>
<body>
    @php
        $format = fn ($date, $withTime = false) => \App\Helpers\FirmDate::display($date, $task->firm, $withTime);
    @endphp
    <header>
        <h1>{{ $task->task_number }} · {{ $task->title }}</h1>
        <p class="muted">{{ $task->client->name }} · {{ $task->task_type_name_snapshot }} @if ($period = $task->period?->label ?? $task->financialYear?->label) · {{ $period }} @endif</p>
        <button type="button" id="print-task">Print / Save as PDF</button>
    </header>
    <dl>
        <div><dt>Status</dt><dd>{{ ucwords(str_replace('_', ' ', $task->status)) }}</dd></div>
        <div><dt>Due</dt><dd>{{ $format($task->due_date) }}</dd></div>
        <div><dt>Priority</dt><dd>{{ ucfirst($task->priority) }}</dd></div>
        <div><dt>Assigned to</dt><dd>{{ $task->assignedUser?->full_name ?? 'Unassigned' }}</dd></div>
        <div><dt>Leader</dt><dd>{{ $task->leaderUser?->full_name ?? '—' }}</dd></div>
        <div><dt>Manager</dt><dd>{{ $task->managerUser?->full_name ?? '—' }}</dd></div>
    </dl>
    @if ($task->description)
        <h2>Notes</h2><p class="notes">{{ $task->description }}</p>
    @endif
    @php
        $sections = [
            'Milestones' => [
                ['Milestone', 'Status', 'Completed by', 'Completed at'],
                $task->milestoneProgress->map(fn ($step) => [$step->milestone->name, ucfirst($step->status), $step->doneBy?->full_name, $format($step->done_at, true)]),
            ],
            'Checklist' => [
                ['Status', 'Item', 'Requirement'],
                $task->todos->map(fn ($item) => [$item->is_done ? 'Done' : 'Open', $item->text, $item->is_mandatory ? 'Mandatory' : '']),
            ],
            'Issues' => [
                ['Issue', 'Status', 'Details', 'Resolution'],
                $task->issues->map(fn ($issue) => [$issue->label->name, ucfirst($issue->status), $issue->detail, $issue->resolution_note]),
            ],
            'Comments' => [
                ['Date', 'Author', 'Comment'],
                $task->comments->map(fn ($comment) => [$format($comment->created_at, true), $comment->user?->full_name, $comment->body]),
            ],
            'Time logs' => [
                ['Work date', 'Team member', 'Minutes', 'Note'],
                $task->timeLogs->map(fn ($entry) => [$format($entry->work_date), $entry->user?->full_name, $entry->minutes, $entry->note]),
            ],
        ];
    @endphp
    @foreach ($sections as $heading => [$columns, $rows])
        <section>
            <h2>{{ $heading }}</h2>
            @if ($rows->isEmpty())
                <p class="muted">No entries.</p>
            @else
                <table>
                    <thead><tr>@foreach ($columns as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>@foreach ($row as $value)<td class="notes">{{ $value }}</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    @endforeach
    <p class="muted">Printed {{ $format(now(), true) }}</p>
    <script>
        document.querySelector('#print-task').addEventListener('click', () => window.print());
        if (new URLSearchParams(location.search).get('print') === '1') window.addEventListener('load', () => window.print());
    </script>
</body>
</html>
