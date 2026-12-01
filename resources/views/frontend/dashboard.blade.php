@extends('layouts.frontend')
@section('title', 'Dashboard')
@section('content')
    <div class="page-heading dashboard-heading">
        <div>
            <h1>{{ $showOffice ? 'Practice Command Center' : 'My Work Dashboard' }}</h1>
            <p class="muted">{{ $showOffice
                ? 'Real-time overview of compliance deadlines, workflow stages, and firm-wide task delivery.'
                : 'Your assigned statutory tasks, upcoming client due dates, and open checklist items.' }}</p>
        </div>
        <div class="dashboard-header-actions">
            @if (auth()->user()->isAdmin())
                <div class="dashboard-controls">
                    <nav class="view-tabs" aria-label="Dashboard scope">
                        <a href="{{ route('dashboard.index') }}" @if($showOffice) aria-current="page" @endif>Office</a>
                        <a href="{{ route('dashboard.index', ['scope' => 'mine']) }}" @unless($showOffice) aria-current="page" @endunless>My Work</a>
                    </nav>
                    @if ($showOffice)
                        <form method="get" action="{{ route('dashboard.index') }}" class="dashboard-year">
                            <x-forms.select label="Financial year" name="fy_id">
                                <option value="">All financial years</option>
                                @foreach ($years as $year)<option value="{{ $year->id }}" @selected($selectedYear === $year->id)>{{ $year->label }}</option>@endforeach
                            </x-forms.select>
                            <x-button>Apply</x-button>
                        </form>
                    @endif
                </div>
            @endif
            @if (auth()->user()->mayCreateTasks())
                <a class="action-link dashboard-create" href="{{ route('tasks.create') }}" data-task-create><x-theme::icon name="PlusCircle" /> Create Task</a>
            @endif
        </div>
    </div>
    <section class="workspace-panel dashboard-calendar">
        <div class="dashboard-section-heading">
            <h2><x-theme::icon name="ShieldCheck" /> Statutory Compliance Calendar &amp; Due Date Horizon</h2>
            <span>Indian CA / CS Statutory Calendar</span>
        </div>
        @if ($events->isEmpty())
            <p>No calendar items are enabled.</p>
        @else
            <div class="dashboard-calendar-grid">
                @foreach ($events as [$event, $details])
                    <article data-compliance-state="{{ $details['state'] }}">
                        <div>
                            <div class="dashboard-calendar-title"><span class="event-code">{{ $event->code }}</span><strong>{{ $event->title }}</strong></div>
                            @if ($event->description)<p>{{ $event->description }}</p>@endif
                        </div>
                        <div>
                            <span class="event-date" title="Next due {{ \App\Helpers\FirmDate::display($details['next_due_date'], auth()->user()->firm) }}">{{ $details['due_text'] }}</span>
                            @if ($details['state'] !== 'normal')
                                <small>{{ $details['state'] === 'due_today' ? 'Due today' : 'Due in '.trans_choice(':count day|:count days', $details['days_left']) }}</small>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
    @php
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
    @endphp
    <div class="dashboard-tiles">
        @foreach ($tiles as [$label,$count,$tile])
            <a class="dashboard-tile" data-metric="{{ $tile }}" href="{{ route('tasks.index', array_filter(['tile' => $tile, 'role' => (!$showOffice && $tile !== 'unassigned') ? 'assigned' : null, 'fy' => $selectedYear])) }}">
                <span class="dashboard-tile-label">{{ $label }} <span class="dashboard-metric-help" title="{{ $metricHelp[$tile] }}"><x-theme::icon name="CircleHelp" /><span class="visually-hidden">{{ $metricHelp[$tile] }}</span></span></span>
                <span class="tile-icon"><x-theme::icon :name="$metricIcons[$tile] ?? 'Clock'" /></span>
                <strong>{{ $count }}</strong><small>View list →</small>
            </a>
        @endforeach
    </div>
    @if ($byRole)
        <x-theme::card heading="My pending tasks by role">
            @foreach ($byRole as $role => $count)<a class="role-metric" href="{{ route('tasks.index', ['tile'=>'pending','role'=>$role]) }}">{{ ucfirst($role) }} {{ $count }}</a>@endforeach
        </x-theme::card>
    @endif
    @if ($urgent->isNotEmpty())
        <section class="workspace-panel dashboard-watchlist">
            <div class="dashboard-section-heading">
                <h2><x-theme::icon name="Flame" /> Urgent Priority &amp; Upcoming Deadlines</h2>
                <a href="{{ route('tasks.index', array_filter(['fy' => $selectedYear, 'role' => $showOffice ? null : 'assigned'])) }}">View all tasks <span aria-hidden="true">→</span></a>
            </div>
            @foreach ($urgent as $task)
                <a class="dashboard-watch-row" data-task-open href="{{ route('tasks.show', $task->id) }}">
                    <span class="task-number">{{ $task->task_number }}</span>
                    <span><strong>{{ $task->client->name }}</strong><small>{{ $task->task_type_name_snapshot }}</small></span>
                    <span class="watch-assignee">Assignee <strong>{{ $task->assignedUser?->full_name ?? 'Unassigned Pool' }}</strong></span>
                    <span class="watch-due" data-overdue="{{ $task->due_date->toDateString() < $today ? 'true' : 'false' }}">Due {{ \App\Helpers\FirmDate::display($task->due_date, auth()->user()->firm) }}</span>
                </a>
            @endforeach
        </section>
    @endif
    <div class="task-detail-grid">
        <x-theme::card heading="Personal to-dos">
            @foreach ($todos as $todo)
                <div class="task-detail-item">
                    <span @if($todo->is_done) style="text-decoration: line-through" @endif>{{ $todo->text }}</span>
                    @if ($todo->due_date)<small>{{ \App\Helpers\FirmDate::display($todo->due_date, auth()->user()->firm) }}</small>@endif
                    <x-task-action :endpoint="route('api.tasks.personal.update',['section'=>'personal-todos','id'=>$todo->id])" method="PATCH">
                        <input type="hidden" name="is_done" value="{{ $todo->is_done ? 0 : 1 }}">
                        <x-button>{{ $todo->is_done ? 'Reopen' : 'Done' }}</x-button>
                    </x-task-action>
                    <x-task-action :endpoint="route('api.tasks.personal.destroy',['section'=>'personal-todos','id'=>$todo->id])" method="DELETE" data-confirm="Remove this to-do?">
                        <x-button>Remove</x-button>
                    </x-task-action>
                </div>
            @endforeach
            <x-task-action :endpoint="route('api.tasks.personal.store','personal-todos')">
                <x-forms.input label="New to-do" name="text" maxlength="255" required />
                <x-forms.input label="Due date (optional)" name="due_date" type="date" data-nullable />
                <x-button>Add to-do</x-button>
            </x-task-action>
        </x-theme::card>
        <x-theme::card heading="Sticky notes">
            @foreach ($notes as $note)
                <details class="task-detail-item">
                    <summary>{{ $note->title ?: 'Note' }}</summary><p class="preserve-lines">{{ $note->content }}</p>
                    <x-task-action :endpoint="route('api.tasks.personal.update',['section'=>'sticky-notes','id'=>$note->id])" method="PATCH">
                        <label>Title <input name="title" value="{{ $note->title }}" maxlength="100"></label>
                        <label>Note <textarea name="content">{{ $note->content }}</textarea></label>
                        <x-button>Save</x-button>
                    </x-task-action>
                    <x-task-action :endpoint="route('api.tasks.personal.destroy',['section'=>'sticky-notes','id'=>$note->id])" method="DELETE" data-confirm="Remove this note?"><x-button>Remove</x-button></x-task-action>
                </details>
            @endforeach
            <x-task-action :endpoint="route('api.tasks.personal.store','sticky-notes')">
                <x-forms.input label="Title" name="title" maxlength="100" />
                <x-forms.textarea label="New note" name="content" />
                <x-button>Add note</x-button>
            </x-task-action>
        </x-theme::card>
    </div>
    @if (auth()->user()->mayCreateTasks())
        @include('frontend.tasks.create-dialog')
    @endif
    @include('frontend.tasks.detail-dialog')
@endsection
