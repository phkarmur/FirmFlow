@extends('layouts.frontend')
@section('title', 'Tasks')
@section('content')
    @php
        $actor = auth()->user();
        $isAdmin = $actor->isAdmin();
        $today = \App\Helpers\FirmDate::today($actor->firm->timezone)->toDateString();
        $captions = ['not_started' => 'Not Started', 'in_process' => 'In Process', 'on_hold' => 'On Hold', 'completed' => 'Completed', 'deleted' => 'Deleted'];
        $filters = ['' => 'All open & done', 'pending' => 'Pending', 'unassigned' => 'Unassigned pool', 'due_today' => 'Due today', 'overdue' => 'Overdue', 'with_issues' => 'With issues', 'on_hold' => 'On hold', 'completed' => 'Completed'];
        $activeTile = request()->boolean('unassigned') ? 'unassigned' : (request()->string('tile')->toString() ?: request()->string('date_filter')->toString());
        $advanced = ['status','due_from','due_to','task_type','fy','user_id','role','show_deleted','service','period'];
    @endphp
    <section class="task-workspace">
    <div class="page-heading workbench-heading">
        <div>
            <h1>Practice Tasks</h1>
            <p class="muted">Track, assign, and advance tasks across all services and clients in List or Kanban view.</p>
        </div>
        <div class="workbench-actions task-workspace-actions">
            <nav class="task-view-switch" aria-label="Task layout">
                <a href="{{ request()->fullUrlWithQuery(['view' => 'list', 'page' => 1]) }}" @unless($board) aria-current="page" @endunless>List</a>
                <a href="{{ request()->fullUrlWithQuery(['view' => 'board', 'page' => 1]) }}" @if($board) aria-current="page" @endif>Kanban</a>
            </nav>
            @if ($isAdmin)<button type="button" class="secondary-link" data-open-dialog="task-import">Import</button>@endif
            @if ($canCreate)<a class="action-link" href="{{ route('tasks.create') }}" data-task-create><x-theme::icon name="PlusCircle" /> New Task</a>@endif
        </div>
    </div>
    <form class="task-filters" method="get" action="{{ route('tasks.index') }}">
        @if ($board)<input type="hidden" name="view" value="board">@endif
        @if ($activeTile !== '')<input type="hidden" name="tile" value="{{ $activeTile }}">@endif
        @foreach (['client', 'service', 'period', 'billing_state', 'ordering'] as $preserved)
            @if (request()->filled($preserved))<input type="hidden" name="{{ $preserved }}" value="{{ request()->string($preserved) }}">@endif
        @endforeach
        <div class="workspace-panel task-filter-bar">
            <label class="client-search">
                <span class="visually-hidden">Search tasks</span>
                <x-theme::icon name="Search" />
                <input name="search" type="search" placeholder="Search task number, title, client, GSTIN or full PAN" value="{{ request()->string('search') }}">
            </label>
            <label class="task-priority-filter">Priority
                <select name="priority">
                    <option value="">All Priorities</option>
                    <option value="high" @selected(request('priority') === 'high')>High Priority</option>
                    <option value="normal" @selected(request('priority') === 'normal')>Normal</option>
                </select>
            </label>
            <span class="muted">{{ $tasks->total() }} {{ Str::plural('task', $tasks->total()) }}</span>
            <button type="submit" class="secondary-link">Apply filters</button>
        </div>
        <details class="workspace-panel task-more-filters" @if(request()->anyFilled($advanced)) open @endif>
            <summary>More filters</summary>
            <div class="task-filter-fields">
                <x-forms.select label="Task type" name="task_type">
                    <option value="">All task types</option>
                    @foreach ($types as $type)<option value="{{ $type->id }}" @selected(request('task_type') === $type->id)>{{ $type->name }}</option>@endforeach
                </x-forms.select>
                <x-forms.select label="Financial year" name="fy">
                    <option value="">All financial years</option>
                    @foreach ($years as $year)<option value="{{ $year->id }}" @selected(request('fy') === $year->id)>{{ $year->label }}</option>@endforeach
                </x-forms.select>
                @if ($isAdmin)
                    <x-forms.select label="Person" name="user_id">
                        <option value="">Everyone</option>
                        @foreach ($staff as $person)<option value="{{ $person->id }}" @selected(request('user_id') === $person->id)>{{ $person->full_name }}</option>@endforeach
                    </x-forms.select>
                @endif
                <x-forms.select label="Task role" name="role">
                    <option value="">Any role</option>
                    @foreach (['assigned','leader','manager','member'] as $role)<option value="{{ $role }}" @selected(request('role') === $role)>{{ ucfirst($role) }}</option>@endforeach
                </x-forms.select>
                <x-forms.input label="Due from" name="due_from" type="date" :value="request()->string('due_from')->toString()" />
                <x-forms.input label="Due to" name="due_to" type="date" :value="request()->string('due_to')->toString()" />
                <x-forms.select label="Status" name="status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $status)
                        @if ($status !== 'deleted' || $isAdmin)
                            <option value="{{ $status }}" @selected(request('status') === $status)>{{ $captions[$status] }}</option>
                        @endif
                    @endforeach
                </x-forms.select>
                @if ($isAdmin)<x-forms.checkbox name="show_deleted" label="Include deleted" :checked="request()->boolean('show_deleted')" />@endif
            </div>
        </details>
    </form>
    <div class="task-navigation">
        <nav class="task-filter-tabs" aria-label="Task filters">
            @if ($activeTile && !isset($filters[$activeTile]))
                <a href="{{ request()->fullUrlWithQuery(['tile' => null, 'page' => 1]) }}" aria-current="page">{{ ucwords(str_replace('_', ' ', $activeTile)) }} ×</a>
            @endif
            @foreach ($filters as $key => $caption)
                <a href="{{ request()->fullUrlWithQuery(['tile' => $key ?: null, 'unassigned' => null, 'date_filter' => null, 'page' => 1]) }}"
                    @if ($key === $activeTile) aria-current="page" @endif @if($key === 'unassigned') class="task-pool-tab" @endif>
                    {{ $caption }}@if($key === $activeTile) ({{ $tasks->total() }})@endif
                </a>
            @endforeach
        </nav>
        <div class="workbench-actions task-exports">
            <a class="secondary-link" href="{{ route('api.tasks.export', request()->except(['page','format_type']) + ['format_type' => 'csv']) }}">CSV</a>
            <a class="secondary-link" href="{{ route('api.tasks.export', request()->except(['page','format_type']) + ['format_type' => 'xlsx']) }}">Excel</a>
        </div>
    </div>
    @if ($board)
        <p role="status" data-board-status></p>
        <div class="task-board" data-kanban>
            @foreach (['not_started', 'in_process', 'on_hold', 'completed'] as $status)
                @php
                    $columnTasks = $tasks->where('status', $status);
                @endphp
                <section class="board-column" data-board-column="{{ $status }}" aria-label="{{ $captions[$status] }}">
                    <h2>{{ $captions[$status] }} <span class="task-state" data-state="{{ $status }}">{{ $columnTasks->count() }}</span></h2>
                    <div class="board-column-cards">
                        @forelse ($columnTasks as $task)
                            @php
                                $directRole = in_array($actor->id, [$task->assigned_user_id, $task->leader_user_id, $task->manager_user_id], true);
                                $canMove = $isAdmin || $directRole;
                                $canComplete = $isAdmin || ($task->firm->staff_can_complete && in_array($actor->id, [$task->assigned_user_id, $task->leader_user_id], true));
                                $canPickup = !$task->assigned_user_id && $task->firm->allow_pickup && in_array($task->status, ['not_started', 'in_process'], true);
                            @endphp
                            <article class="board-task" draggable="{{ $canMove ? 'true' : 'false' }}" data-board-task data-status="{{ $task->status }}" data-task-version="{{ $task->version }}" data-status-url="{{ route('api.tasks.change_status', $task->id) }}">
                                <div class="board-task-row">
                                    <code class="task-reference">{{ $task->task_number }}</code>
                                    <span class="task-priority" data-priority="{{ $task->priority }}">{{ $task->priority }}</span>
                                </div>
                                <div><a class="board-task-title" href="{{ route('tasks.show', $task->id) }}" data-task-open>{{ $task->title ?: $task->task_type_name_snapshot }}</a>
                                    <p class="muted">{{ $task->client->name }} · {{ $task->client->pan_masked ?: 'No PAN' }}</p>
                                    @if ($task->has_open_issue)<span class="task-priority" data-priority="high">Blocked</span>@endif
                                </div>
                                <div class="board-task-row board-task-metadata">
                                    <span>{{ $task->period?->label ?? $task->financialYear?->label ?? 'One-off' }}</span>
                                    @include('frontend.tasks.due-chip')
                                </div>
                                <div class="board-task-row board-task-metadata">
                                    @if ($canPickup)
                                        @include('frontend.tasks.pickup')
                                    @else
                                        <span>{{ $task->assignedUser?->full_name ?? 'Unassigned' }}</span>
                                    @endif
                                    @if ($canMove)
                                        <select aria-label="Change status for {{ $task->task_number }}" data-board-status-select>
                                            <option value="{{ $task->status }}">{{ $captions[$task->status] }}</option>
                                            @foreach (\App\Services\TaskWorkflow::TRANSITIONS[$task->status] as $next)
                                                @if ($next !== 'deleted' && ($next !== 'completed' || $canComplete))
                                                    <option value="{{ $next }}">{{ $captions[$next] }}</option>
                                                @endif
                                            @endforeach
                                        </select>
                                    @endif
                                </div>
                            </article>
                        @empty
                            <p class="board-empty">Drop tasks here</p>
                        @endforelse
                    </div>
                </section>
            @endforeach
        </div>
        <x-theme::pagination :pages="$tasks" label="Task pages" />
    @else
        @if (auth()->user()->isAdmin() && $tasks->isNotEmpty())
            <details class="workspace-panel selected-task-panel">
                <summary data-selection-summary>Selected task actions</summary>
                <form id="selected-task-actions" method="post" action="{{ route('api.tasks.bulk') }}" class="toolbar filters" data-api-form data-selected-tasks>
                    <x-forms.select label="Bulk action" name="action" required>
                        <option value="">Choose an action</option>
                        <option value="assign">Assign</option>
                        <option value="priority">Set priority</option>
                        <option value="due_date">Change due date</option>
                        <option value="delete">Delete tasks</option>
                    </x-forms.select>
                    <div data-bulk-field="assign" hidden><x-forms.select id="bulk-assignee" label="Assignee" name="value" data-nullable disabled>
                        <option value="">Unassigned pool</option>
                        @foreach ($staff as $person)<option value="{{ $person->id }}">{{ $person->full_name }}</option>@endforeach
                    </x-forms.select></div>
                    <div data-bulk-field="priority" hidden><x-forms.select id="bulk-priority" label="Priority" name="value" required disabled>
                        <option value="normal">Normal</option><option value="high">High</option>
                    </x-forms.select></div>
                    <div data-bulk-field="due_date" hidden><x-forms.input id="bulk-due-date" label="New due date" name="value" type="date" required disabled /></div>
                    <div data-bulk-field="assign,due_date,delete" hidden><x-forms.input label="Reason" name="reason" minlength="3" required disabled /></div>
                    <x-button>Apply to selected tasks</x-button>
                    <p role="status" data-form-status></p>
                </form>
            </details>
        @endif
        <x-theme::table class="directory-table task-list-table">
            <thead><tr>
                @if ($isAdmin)<th scope="col"><input type="checkbox" aria-label="Select all on this page" data-select-page></th>@endif
                <th scope="col">Task Number</th><th scope="col">Client Legal Name</th><th scope="col">Service / Task Type</th><th scope="col">Period</th><th scope="col">Due Date</th><th scope="col">Assignee</th><th scope="col">Status</th><th scope="col">Action</th>
            </tr></thead>
            <tbody>
                @forelse ($tasks as $task)
                    <tr>
                        @if ($isAdmin)<td><input type="checkbox" form="selected-task-actions" name="ids" value="{{ $task->id }}" data-array aria-label="Select {{ $task->task_number }}"></td>@endif
                        <td><a class="task-reference" href="{{ route('tasks.show', $task->id) }}" data-task-open title="{{ $task->title }}">@if ($task->priority === 'high')<span class="task-priority-dot" aria-label="High priority"></span>@endif{{ $task->task_number }}</a></td>
                        <td><strong>{{ $task->client->name }}</strong><br><small class="muted">{{ $task->client->pan_masked ?: 'No PAN' }}</small></td>
                        <td>{{ $task->task_type_name_snapshot }}@if($task->title && $task->title !== $task->task_type_name_snapshot)<br><small class="muted">{{ $task->title }}</small>@endif</td>
                        <td>{{ $task->period?->label ?? $task->financialYear?->label ?? '—' }}</td>
                        <td>@include('frontend.tasks.due-chip')</td>
                        <td>@if ($task->assignedUser){{ $task->assignedUser->full_name }}@else<span class="task-state task-unassigned">Unassigned</span>@endif</td>
                        <td><span class="task-state" data-state="{{ $task->status }}">{{ $captions[$task->status] }}</span></td>
                        <td>
                            @if (!$task->assigned_user_id && $task->firm->allow_pickup && in_array($task->status, ['not_started', 'in_process'], true))
                                @include('frontend.tasks.pickup')
                            @else
                                <a href="{{ route('tasks.show', $task->id) }}" data-task-open>View details →</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $isAdmin ? 9 : 8 }}"><div class="directory-empty"><x-theme::icon name="CheckCircle2" /><h2>No matching tasks found</h2><p class="muted">Try clearing your search query or switching tabs.</p></div></td></tr>
                @endforelse
            </tbody>
            <x-slot:footer>
                <div class="directory-footer">
                    @if ($tasks->total())<span>Showing {{ $tasks->firstItem() }}–{{ $tasks->lastItem() }} of {{ $tasks->total() }}</span>@endif
                    <x-theme::pagination :pages="$tasks" label="Task pages" />
                </div>
            </x-slot:footer>
        </x-theme::table>
    @endif
    @if (auth()->user()->isAdmin())
        <details class="workspace-panel">
            <summary>Shift statutory due dates</summary>
            <form method="post" action="{{ route('api.tasks.shift') }}" class="toolbar filters" data-api-form data-confirm="Shift due dates for matching pending tasks?">
                <x-forms.select id="shift-task-type" label="Task type" name="task_type_id" required>
                    <option value="">Choose a task type</option>
                    @foreach ($types as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach
                </x-forms.select>
                @if (request()->filled('period'))<input type="hidden" name="period_id" value="{{ request('period') }}">@endif
                <x-forms.input label="New due date" name="new_due_date" type="date" required />
                <x-forms.input id="shift-reason" label="Reason" name="reason" />
                <x-button>Shift due dates</x-button>
                <p role="status" data-form-status></p>
            </form>
        </details>
        <x-workbench-dialog id="task-import" heading="Import tasks">
            <form action="{{ route('api.tasks.import') }}" class="settings-form" method="post" enctype="multipart/form-data" data-api-form data-import-results data-reset-on-close>
                <a href="{{ route('api.tasks.template') }}">Download task template</a>
                <x-forms.input label="CSV or Excel file" name="file" type="file" accept=".csv,.xlsx,.xls" required />
                <x-button>Import tasks</x-button>
                <p role="status" data-form-status></p>
            </form>
        </x-workbench-dialog>
    @endif
    </section>
    @if (auth()->user()->mayCreateTasks())
        @include('frontend.tasks.create-dialog')
    @endif
    @include('frontend.tasks.detail-dialog')
@endsection
