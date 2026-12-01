@php
    $due = $task->due_date->toDateString();
    $pending = in_array($task->status, ['not_started', 'in_process', 'on_hold'], true);
    $warning = $pending && $due === $today ? 'today' : ($pending && $task->status !== 'on_hold' && $due < $today ? 'overdue' : null);
@endphp
<span class="task-due" @if($warning) data-due="{{ $warning }}" @endif>{{ \App\Helpers\FirmDate::display($task->due_date, $actor->firm) }}</span>
