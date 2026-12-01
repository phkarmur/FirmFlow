@extends('layouts.admin')
@section('title', 'Bulk and recurring batches')
@section('content')
    <div class="page-heading batch-heading">
        <div>
            <h1>Bulk &amp; recurring tasks</h1>
            <p>Create the same task for many clients at once, by hand or on a schedule. Always preview before tasks are created.</p>
        </div>
        <a class="batch-run-button" href="{{ route('batches.create') }}" data-open-dialog="batch-editor" data-dialog-title="New batch"><x-theme::icon name="Plus" /> New batch</a>
    </div>
    <p class="batch-notice" role="status" data-batch-notice hidden></p>
    <div class="batch-stack">
        @forelse ($batches as $batch)
            @php
                $months = $batch->schedule['months'] ?? [];
                $next = $batch->nextRunDate();
                $selection = $batch->client_selection;
                $clients = $selection === 'all' ? 'all active' : (str_starts_with($selection, 'group:') ? 'group '.($groups[substr($selection, 6)] ?? '') : 'selected list');
            @endphp
            <article class="workspace-panel batch-card" data-batch-card @if(!$batch->is_active) data-batch-inactive @endif>
                <div class="page-heading">
                    <div>
                        <h2><x-theme::icon name="Repeat" /> {{ $batch->name }}</h2>
                        <p>{{ $batch->taskType->name }} · clients: {{ $clients }}</p>
                        <p>Schedule:
                            @if (isset($batch->schedule['day_of_month']))
                                Day {{ $batch->schedule['day_of_month'] }},
                                {{ $months ? collect($months)->map(fn ($month) => date('M', mktime(0, 0, 0, $month, 1)))->implode(', ') : 'every month' }}
                                · {{ ($batch->schedule['period_offset'] ?? -1) === -1 ? 'previous' : 'current' }} period
                            @else
                                Manual only
                            @endif
                            @if ($next) · next run {{ \App\Helpers\FirmDate::display($next, auth()->user()->firm) }} @endif
                        </p>
                    </div>
                    <div class="batch-card-actions">
                        <a class="batch-secondary" href="{{ route('batches.show', [$batch->id, 'action' => 'edit']) }}" data-open-dialog="batch-editor" data-dialog-title="Edit batch"><x-theme::icon name="Pencil" /> Edit</a>
                        @if ($batch->is_active)
                            <a class="batch-run-button" href="{{ route('batches.show', [$batch->id, 'action' => 'run']) }}" data-open-dialog="batch-run" data-dialog-title="Run: {{ $batch->name }}">Run</a>
                        @else
                            <x-button type="button" disabled>Run</x-button>
                        @endif
                    </div>
                </div>
                @if ($batch->recentRuns->isNotEmpty())
                    <div class="batch-history">
                        @foreach ($batch->recentRuns as $run)
                            <a class="batch-secondary" href="{{ route('batches.run', [$batch->id, $run->id]) }}" data-open-dialog="batch-history" data-dialog-title="{{ $batch->name }} · {{ $run->period->label }}">
                                {{ $run->period->label }}: <strong>{{ $run->created_count }}</strong> created, {{ $run->skipped_count }} skipped
                                @if ($run->error_count), {{ $run->error_count }} errors @endif
                            </a>
                        @endforeach
                    </div>
                @endif
            </article>
        @empty
            <div class="workspace-panel batch-empty">No batches yet. Example: “GSTR-3B for all GST clients, day 1 of every month, previous month”.</div>
        @endforelse
    </div>
    <x-theme::pagination :pages="$batches" />
    <x-workbench-dialog id="batch-editor" heading="New batch" class="workbench-wide" />
    <x-workbench-dialog id="batch-run" heading="Run batch" class="workbench-wide" />
    <x-workbench-dialog id="batch-history" heading="Run history" class="workbench-wide" />
@endsection
