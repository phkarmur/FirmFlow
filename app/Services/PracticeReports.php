<?php

namespace App\Services;

use App\Enums\CatalogSection;
use App\Helpers\FirmDate;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Task;
use App\Models\TaskAssignmentLog;
use App\Models\TaskComment;
use App\Models\TaskIssue;
use App\Models\TaskMember;
use App\Models\TaskTimeLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PracticeReports
{
    public const LABELS = [
        'employees' => 'Staff workload', 'service-staff' => 'Service × staff', 'clients' => 'Clients',
        'task-types' => 'Task types', 'issues' => 'Pending issues', 'performers' => 'Staff activity',
        'activity' => 'Created / completed / deleted', 'timelogs' => 'Time logs',
        'assignment-changes' => 'Assignment changes', 'deleted' => 'Deleted tasks',
        'inactive-staff-tasks' => 'Tasks of inactive staff', 'audit-log' => 'Audit log',
    ];

    public const EXPORTS = [
        'employees' => 'employee_report.csv', 'timelogs' => 'time_logs.csv', 'clients' => 'client_task_report.csv',
        'service-staff' => 'service_staff_grid.csv', 'issues' => 'issues.csv', 'performers' => 'staff_activity.csv', 'audit-log' => 'audit_log.csv',
    ];

    public function __construct(private readonly TaskQueries $queries, private readonly ServiceCatalog $catalog) {}

    public function office(User $actor, ?string $fy = null): array
    {
        abort_unless($actor->isAdmin(), 403);
        $tasks = $this->tasks($actor)->when($fy, fn (Builder $q) => $q->where('fy_id', $fy));
        $counts = [];
        foreach (TaskQueries::TILES as $tile) {
            $counts[$tile] = $this->queries->tile(clone $tasks, $tile, $actor)->count();
        }

        return $counts + ['with_pending_issues' => $counts['with_issues'], 'unassigned_pool' => $counts['unassigned']];
    }

    public function mine(User $actor): array
    {
        $base = $this->tasks($actor);
        $mine = $this->queries->byRole(clone $base, $actor->id, 'assigned');
        $stats = [];
        foreach ([
            'my_pending' => 'pending', 'my_priority' => 'priority_high', 'my_due_today' => 'due_today',
            'my_due_7_days' => 'due_in_7_days', 'my_overdue' => 'overdue', 'my_with_issues' => 'with_issues',
            'my_completed_this_month' => 'completed_this_month',
        ] as $alias => $tile) {
            $stats[$alias] = $this->queries->tile(clone $mine, $tile, $actor)->count();
        }
        $roles = [];
        foreach (['assigned', 'leader', 'manager', 'member'] as $role) {
            $roles[$role] = $this->queries->tile($this->queries->byRole(clone $base, $actor->id, $role), 'pending', $actor)->count();
        }

        return $stats + [
            'by_role' => $roles,
            'unassigned_available_to_pickup' => $actor->firm?->allow_pickup ? $this->queries->tile(clone $base, 'unassigned', $actor)->count() : 0,
        ];
    }

    public function run(string $name, Request $request, bool $export = false): array
    {
        $actor = $request->user();
        abort_unless($actor->firm_id || $actor->is_superuser, 403);
        abort_unless($actor->isAdmin() || in_array($name, ['employees', 'timelogs'], true), 403);

        return match ($name) {
            'employees' => $this->employees($actor, $request),
            'timelogs' => $this->timeLogs($actor, $request, $export),
            'clients' => $this->clients($actor, $request, $export),
            'task-types' => $this->taskTypes($actor),
            'activity' => $this->activity($actor, $request),
            'deleted', 'inactive-staff-tasks' => $this->taskRows($actor, $request, $name),
            'assignment-changes' => $this->assignments($actor, $request),
            'service-staff' => $this->serviceStaff($actor, $request),
            'issues' => $this->issues($actor, $request, $export),
            'performers' => $this->performers($actor, $request),
            'audit-log' => $this->audit($actor, $request, $export),
        };
    }

    private function tasks(User $actor, bool $includeDeleted = false): Builder
    {
        return Task::where('firm_id', $actor->firm_id)->when(! $includeDeleted, fn (Builder $tasks) => $tasks->where('status', '<>', 'deleted'));
    }

    private function employees(User $actor, Request $request): array
    {
        $role = $this->choice($request, 'role', ['assigned', 'leader', 'manager', 'member'], 'assigned');
        $users = User::where('firm_id', $actor->firm_id)->where('is_active', true)
            ->when(! $actor->isAdmin(), fn (Builder $query) => $query->whereKey($actor->id))->orderBy('full_name')->get();
        $counts = [];
        foreach (['pending', 'due_today', 'due_in_7_days', 'overdue', 'long_due', 'with_issues', 'completed'] as $tile) {
            $tasks = $this->queries->tile($this->tasks($actor), $tile, $actor);
            $counts[$tile] = $role === 'member'
                ? $this->groupCount(TaskMember::whereIn('task_id', $tasks->select('id'))->whereNull('removed_at'), 'user_id')
                : $this->groupCount($tasks, $role.'_user_id');
        }

        return $users->map(fn ($person) => [
            'user_id' => $person->id, 'name' => $person->full_name, 'email' => $person->email,
            'designation' => $person->designation, 'role' => $person->system_role->value, 'task_role' => $role,
            ...array_map(fn ($values) => (int) ($values[$person->id] ?? 0), $counts),
        ])->all();
    }

    private function timeLogs(User $actor, Request $request, bool $export): array
    {
        $user = $request->query('user_id');
        if (! $actor->isAdmin() && $user && $user !== $actor->id) {
            throw new HttpResponseException(response()->json(['error' => 'You can only see your own time logs.'], 403));
        }
        $query = TaskTimeLog::whereIn('task_id', $this->tasks($actor, true)->select('id'))->with(['task.client', 'user'])
            ->when($user || ! $actor->isAdmin(), fn (Builder $q) => $q->where('user_id', $user ?: $actor->id));
        $this->dates($query, 'work_date', $request);
        $query->orderByDesc('work_date')->orderByDesc('created_at');
        $meta = $export ? [] : ['total_hours' => round((clone $query)->sum('minutes') / 60, 1)];

        return $this->page($query, $request, fn ($item) => [
            'id' => $item->id, 'user_name' => $item->user->full_name, 'task_id' => $item->task_id,
            'task_number' => $item->task->task_number, 'task_title' => $item->task->title, 'client_name' => $item->task->client->name,
            'work_date' => $item->work_date->toDateString(), 'minutes' => $item->minutes, 'hours' => round($item->minutes / 60, 2),
            'is_billable' => $item->is_billable, 'note' => $item->note, 'task_status' => $item->task->status,
        ], $export) + $meta;
    }

    private function clients(User $actor, Request $request, bool $export): array
    {
        $query = Client::where('firm_id', $actor->firm_id)->where('is_active', true)
            ->when($request->query('client_group'), fn (Builder $q, $group) => $q->where('client_group_id', $group))
            ->when($request->filled('search'), fn (Builder $q) => $q->whereLike('name', '%'.$request->string('search')->trim().'%'))
            ->orderBy('name');
        foreach (['total_tasks' => null, 'pending' => 'pending', 'completed' => 'completed', 'unbilled' => 'unbilled'] as $as => $key) {
            $tasks = $this->tasks($actor)->whereColumn('client_id', 'clients_client.id');
            if ($key) {
                $this->queries->tile($tasks, $key, $actor);
            }
            $query->addSelect([$as => $tasks->selectRaw('count(*)')]);
        }

        return $this->page($query, $request, fn ($client) => [
            'client_id' => $client->id, 'client_name' => $client->name, 'pan_masked' => $client->pan_masked, 'gstin' => $client->gstin,
            ...$client->only(['total_tasks', 'pending', 'completed', 'unbilled']),
        ], $export);
    }

    private function taskTypes(User $actor): array
    {
        $counts = [];
        foreach (['total', 'not_started', 'in_process', 'on_hold', 'completed'] as $status) {
            $counts[$status] = $this->groupCount($this->tasks($actor)->when($status !== 'total', fn ($q) => $q->where('status', $status)), 'task_type_id');
        }

        return $this->catalog->query(CatalogSection::TaskTypes, $actor)->where('is_active', true)->with('service')->orderBy('name')->get()
            ->map(fn ($type) => ['task_type_id' => $type->id, 'name' => $type->name, 'service' => $type->service->name, 'code' => $type->code,
                ...array_map(fn ($values) => (int) ($values[$type->id] ?? 0), $counts),
            ])->all();
    }

    private function activity(User $actor, Request $request): array
    {
        $result = [];
        foreach (['created', 'completed', 'deleted'] as $action) {
            $column = $action.'_at';
            $query = $this->tasks($actor, true)->whereNotNull($column);
            if ($action === 'deleted') {
                $query->where('status', 'deleted');
            }
            $this->dates($query, $column, $request, true);
            $result[$action.'_count'] = (clone $query)->count();
            $result['recent_'.$action] = $query->orderByDesc($column)->limit(20)->get()->map(fn ($task) => [
                'number' => $task->task_number, 'title' => $task->title, 'date' => $task->{$column}?->toISOString(),
            ] + ($action === 'deleted' ? ['reason' => $task->delete_reason] : []))->all();
        }

        return $result;
    }

    private function taskRows(User $actor, Request $request, string $name): array
    {
        $query = $this->tasks($actor, true)->with('client');
        $deleted = $name === 'deleted';
        if ($deleted) {
            $query->where('status', 'deleted')->with('deletedBy')->orderByDesc('deleted_at');
        } else {
            $query->whereIn('status', TaskVisibility::PENDING)->whereHas('assignedUser', fn ($q) => $q->where('is_active', false))
                ->with('assignedUser')->orderBy('due_date');
        }

        return $this->page($query, $request, fn ($task) => [
            'task_id' => $task->id, 'task_number' => $task->task_number, 'title' => $task->title, 'client_name' => $task->client->name,
        ] + ($deleted ? [
            'deleted_by' => $task->deletedBy?->full_name ?? 'Unknown', 'delete_reason' => $task->delete_reason, 'deleted_at' => $task->deleted_at?->toISOString(),
        ] : [
            'inactive_staff_name' => $task->assignedUser->full_name, 'inactive_staff_email' => $task->assignedUser->email,
            'due_date' => $task->due_date->toDateString(), 'status' => $task->status,
        ]));
    }

    private function assignments(User $actor, Request $request): array
    {
        $query = TaskAssignmentLog::whereIn('task_id', $this->tasks($actor, true)->select('id'))->with(['task', 'oldUser', 'newUser', 'changedBy']);
        $this->dates($query, 'changed_at', $request, true);

        return $this->page($query->orderByDesc('changed_at'), $request, fn ($entry) => [
            'task_id' => $entry->task_id, 'task_number' => $entry->task->task_number, 'field' => $entry->field,
            'old_user' => $entry->oldUser?->full_name ?? 'Unassigned', 'new_user' => $entry->newUser?->full_name ?? 'Unassigned',
            'changed_by' => $entry->changedBy?->full_name ?? 'System', 'reason' => $entry->reason,
            'trigger' => $entry->trigger, 'changed_at' => $entry->changed_at->toISOString(),
        ]);
    }

    private function serviceStaff(User $actor, Request $request): array
    {
        $role = $this->choice($request, 'role', ['assigned', 'leader', 'manager'], 'assigned');
        $tile = $this->choice($request, 'tile', TaskQueries::TILES, 'pending');
        $field = $role.'_user_id';
        $records = $this->queries->tile($this->tasks($actor), $tile, $actor)
            ->whereNotNull('tasks_task.'.$field)->select('task_type_id', $field)->selectRaw('count(*) as amount')
            ->groupBy('task_type_id', $field)->with('taskType.service.category')->get();
        $services = [];
        $grid = [];
        foreach ($records as $record) {
            $service = $record->taskType->service;
            $services[$service->id] = ['id' => $service->id, 'name' => "{$service->category->name} → {$service->name}"];
            $user = $record->{$field};
            $grid[$service->id][$user] = ($grid[$service->id][$user] ?? 0) + (int) $record->amount;
        }
        usort($services, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return [
            'role' => $role, 'tile' => $tile, 'grid' => (object) $grid, 'services' => $services,
            'users' => $actor->firm?->users()->where('is_active', true)->orderBy('full_name')->get()->map(fn ($user) => ['id' => $user->id, 'name' => $user->full_name])->all() ?? [],
        ];
    }

    private function issues(User $actor, Request $request, bool $export): array
    {
        $base = TaskIssue::whereIn('task_id', $this->tasks($actor)->select('id'));
        $today = FirmDate::today($actor->firm?->timezone)->toDateString();
        $status = $request->query('status') ?: 'open';
        $query = (clone $base)->when(in_array($status, ['open', 'resolved'], true), fn (Builder $q) => $q->where('status', $status))
            ->when($request->query('label'), fn ($q, $value) => $q->whereHas('label', fn ($label) => $label->where('name', $value)))
            ->with(['task.client', 'label', 'raisedBy', 'resolvedBy'])->orderByDesc('raised_at');
        $this->dates($query, 'raised_at', $request, true);
        $page = $this->page($query, $request, fn ($item) => [
            'id' => $item->id, 'task_id' => $item->task_id, 'task_number' => $item->task->task_number,
            'client_name' => $item->task->client->name, 'label' => $item->label->name, 'detail' => $item->detail, 'status' => $item->status,
            'raised_by' => $item->raisedBy?->full_name ?? '', 'raised_at' => $item->raised_at->toISOString(),
            'due_date' => $item->due_date?->toDateString(), 'is_overdue' => $item->status === 'open' && $item->due_date && $item->due_date->toDateString() < $today,
            'resolved_by' => $item->resolvedBy?->full_name ?? '', 'resolved_at' => $item->resolved_at?->toISOString(),
        ], $export);
        if ($export) {
            return $page;
        }
        $byLabel = (clone $base)->where('status', 'open')->select('label_id')->selectRaw('count(*) as open')->groupBy('label_id')
            ->orderByDesc('open')->with('label')->get()->map(fn ($item) => [
                'label__name' => $item->label->name, 'label__is_client_side' => $item->label->is_client_side, 'open' => (int) $item->open,
            ])->all();

        return $page + [
            'by_label' => $byLabel, 'raised_count' => $this->dates(clone $base, 'raised_at', $request, true)->count(),
            'resolved_count' => $this->dates((clone $base)->where('status', 'resolved'), 'resolved_at', $request, true)->count(),
            'overdue_followups' => (clone $base)->where('status', 'open')->where('due_date', '<', $today)->count(),
        ];
    }

    private function performers(User $actor, Request $request): array
    {
        $metric = $this->choice($request, 'metric', ['completed', 'hours', 'issues_resolved', 'comments'], 'completed');
        $ids = $this->tasks($actor, true)->select('id');
        $completed = $this->groupCount($this->dates($this->tasks($actor)->where('status', 'completed'), 'completed_at', $request, true), 'completed_by_id');
        $minutes = $this->dates(TaskTimeLog::whereIn('task_id', $ids), 'work_date', $request)->select('user_id')->selectRaw('sum(minutes) as amount')->groupBy('user_id')->pluck('amount', 'user_id');
        $resolved = $this->groupCount($this->dates(TaskIssue::whereIn('task_id', $ids)->where('status', 'resolved'), 'resolved_at', $request, true), 'resolved_by_id');
        $comments = $this->groupCount($this->dates(TaskComment::whereIn('task_id', $ids), 'created_at', $request, true), 'user_id');
        $rows = User::where('firm_id', $actor->firm_id)->where('is_active', true)->orderBy('full_name')->get()->map(fn ($user) => [
            'user_id' => $user->id, 'name' => $user->full_name, 'role' => $user->system_role->value,
            'completed' => (int) ($completed[$user->id] ?? 0), 'hours' => round(($minutes[$user->id] ?? 0) / 60, 1),
            'issues_resolved' => (int) ($resolved[$user->id] ?? 0), 'comments' => (int) ($comments[$user->id] ?? 0),
        ]);
        $ranked = $rows->sortByDesc($metric)->values();

        return ['metric' => $metric, 'rows' => $rows->all(), 'top' => $ranked->take(3)->all(), 'bottom' => $ranked->count() > 3 ? $ranked->take(-3)->reverse()->values()->all() : []];
    }

    private function audit(User $actor, Request $request, bool $export): array
    {
        $base = AuditLog::where('firm_id', $actor->firm_id);
        $query = clone $base;
        foreach (['entity_type', 'entity_id'] as $field) {
            $query->when($request->query($field), fn ($q, $value) => $q->where($field, $value));
        }
        $query->when($request->query('action'), fn ($q, $value) => $q->whereLike('action', '%'.$value.'%'));
        if ($user = $request->query('actor')) {
            if ($user === 'system') {
                $query->whereNull('actor_user_id');
            } elseif (is_string($user) && Str::isUuid($user)) {
                $query->where('actor_user_id', $user);
            } else {
                throw ValidationException::withMessages(['actor' => 'Not a valid user id.']);
            }
        }
        $this->dates($query, 'created_at', $request, true);
        $names = User::where('firm_id', $actor->firm_id)->pluck('full_name', 'id');
        $page = $this->page($query->orderByDesc('created_at'), $request, fn ($entry) => [
            ...$entry->only(['id', 'action', 'entity_type', 'entity_id', 'old_value', 'new_value', 'ip']),
            'actor' => $names[$entry->actor_user_id] ?? ($entry->actor_type === 'system' ? 'System' : '?'),
            'created_at' => $entry->created_at->toISOString(),
        ], $export);
        if ($export) {
            return $page;
        }
        $actors = (clone $base)->whereNotNull('actor_user_id')->distinct()->pluck('actor_user_id')
            ->map(fn ($id) => ['id' => $id, 'name' => $names[$id] ?? '?'])->sortBy(fn ($row) => mb_strtolower($row['name']))->values()->all();
        if ((clone $base)->whereNull('actor_user_id')->exists()) {
            $actors[] = ['id' => 'system', 'name' => 'System'];
        }

        return $page + ['actors' => $actors, 'actions' => $base->distinct()->orderBy('action')->limit(200)->pluck('action')->all()];
    }

    private function groupCount(Builder $query, string $field): array
    {
        return $query->whereNotNull($field)->select($field)->selectRaw('count(*) as amount')->groupBy($field)->pluck('amount', $field)->all();
    }

    private function page(Builder $query, Request $request, callable $serialize, bool $export = false): array
    {
        if ($export) {
            return ['results' => $query->limit(10000)->get()->map($serialize)->all()];
        }
        $page = filter_var($request->query('page', 1), FILTER_VALIDATE_INT);
        $size = filter_var($request->query('page_size', 50), FILTER_VALIDATE_INT);
        if ($page === false || $size === false) {
            throw ValidationException::withMessages(['page' => 'page and page_size must be numbers.']);
        }
        $page = max(1, $page);
        $size = min(500, max(1, $size));
        $count = (clone $query)->getQuery()->getCountForPagination();

        return ['count' => $count, 'page' => $page, 'total_pages' => max(1, (int) ceil($count / $size)),
            'results' => $query->forPage($page, $size)->get()->map($serialize)->all()];
    }

    private function dates(Builder $query, string $field, Request $request, bool $timestamp = false): Builder
    {
        $values = validator($request->query(), ['start_date' => 'nullable|date_format:Y-m-d', 'end_date' => 'nullable|date_format:Y-m-d'])->validate();
        foreach (['start_date' => '>=', 'end_date' => $timestamp ? '<' : '<='] as $key => $operator) {
            if ($date = $values[$key] ?? null) {
                if ($timestamp) {
                    $local = CarbonImmutable::parse($date, $request->user()->firm?->timezone ?? 'Asia/Kolkata');
                    $date = ($key === 'end_date' ? $local->addDay() : $local)->utc();
                }
                $query->where($field, $operator, $date);
            }
        }

        return $query;
    }

    private function choice(Request $request, string $field, array $options, string $default): string
    {
        $choice = $request->query($field) ?: $default;
        if (! in_array($choice, $options, true)) {
            throw ValidationException::withMessages([$field => 'Choose one of: '.implode(', ', $options).'.']);
        }

        return $choice;
    }
}
