<?php

namespace App\Services;

use App\Helpers\FirmDate;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TaskQueries
{
    public const TILES = [
        'pending', 'not_started', 'in_process', 'on_hold', 'priority_high', 'due_today', 'due_in_7_days', 'overdue',
        'long_due', 'with_issues', 'waiting_on_client', 'completed', 'completed_fy', 'completed_this_month', 'unbilled', 'unassigned',
    ];

    public const BASE_RELATIONS = ['firm', 'client', 'taskType', 'financialYear', 'period', 'assignedUser', 'leaderUser', 'managerUser'];

    public const DETAIL_RELATIONS = [
        'milestoneProgress.milestone', 'milestoneProgress.doneBy', 'todos.doneBy', 'issues.label',
        'issues.raisedBy', 'issues.resolvedBy', 'comments.user', 'attachments.uploadedBy', 'members.user',
        'timeLogs.user', 'assignmentLogs.oldUser', 'assignmentLogs.newUser', 'assignmentLogs.changedBy', 'statusLogs.changedBy',
    ];

    public function __construct(
        private readonly TaskVisibility $visibility,
        private readonly FinancialCalendar $calendar,
        private readonly ClientIdentifiers $identifiers,
        private readonly PanEncryption $pan,
    ) {}

    public function visible(User $actor, bool $includeDeleted = false): Builder
    {
        return Task::query()->whereIn('id', $this->visibility->related($actor, true, $actor->isAdmin() && $includeDeleted)->select('id'));
    }

    public function detail(User $actor, string $id): ?Task
    {
        return $this->visible($actor, true)->with([...self::BASE_RELATIONS, ...self::DETAIL_RELATIONS])->find($id);
    }

    public function filtered(Request $request): Builder
    {
        $actor = $request->user();
        $q = $this->visible($actor, $request->boolean('show_deleted'))
            ->with(self::BASE_RELATIONS)
            ->withExists([
                'issues as has_open_issue' => fn ($issues) => $issues->where('status', 'open'),
                'issues as has_client_issue' => fn ($issues) => $issues->where('status', 'open')
                    ->whereHas('label', fn ($labels) => $labels->where('is_client_side', true)),
            ]);

        $role = $request->string('role')->toString();
        if ($role !== '' && ! in_array($role, ['assigned', 'leader', 'manager', 'member'], true)) {
            throw ValidationException::withMessages(['role' => 'Role must be one of assigned, leader, manager, member.']);
        }
        $target = $actor->isAdmin() ? $request->string('user_id')->toString() : '';
        if ($target !== '' && ! Str::isUuid($target)) {
            throw ValidationException::withMessages(['user_id' => 'A valid id is required.']);
        }
        if ($role !== '' || $target !== '') {
            $this->byRole($q, $target ?: $actor->id, $role ?: null);
        }

        $tile = $request->boolean('unassigned') ? 'unassigned' : $request->string('tile')->toString();
        if ($tile === '') {
            $legacy = $request->string('date_filter')->toString();
            $tile = in_array($legacy, ['overdue', 'due_today', 'due_in_7_days', 'with_issues'], true) ? $legacy : '';
        }
        if ($tile !== '') {
            if (! in_array($tile, self::TILES, true)) {
                throw ValidationException::withMessages(['tile' => "Unknown tile \"{$tile}\"."]);
            }
            $this->tile($q, $tile, $actor);
        }

        $statuses = array_values(array_filter(array_map('trim', explode(',', $request->string('status')->toString()))));
        if ($statuses !== []) {
            $invalid = array_diff($statuses, array_keys(TaskWorkflow::TRANSITIONS));
            if ($invalid !== [] || (! $actor->isAdmin() && in_array('deleted', $statuses, true))) {
                throw ValidationException::withMessages(['status' => 'The requested status is invalid or unavailable.']);
            }
            $q->whereIn('status', $statuses);
        }
        foreach (['priority', 'billing_state', 'client', 'task_type', 'fy', 'period'] as $field) {
            $value = $request->query($field);
            if (is_string($value) && $value !== '') {
                $q->where(in_array($field, ['priority', 'billing_state'], true) ? $field : $field.'_id', $value);
            }
        }
        $service = $request->string('service')->toString();
        if ($service !== '') {
            if (! Str::isUuid($service)) {
                throw ValidationException::withMessages(['service' => 'A valid id is required.']);
            }
            $q->whereHas('taskType', fn (Builder $type) => $type->where('service_id', $service));
        }
        foreach (['due_from' => '>=', 'due_to' => '<='] as $field => $operator) {
            $date = $request->query($field);
            if ($date === null || $date === '') {
                continue;
            }
            if (! is_string($date) || ! preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $date, $parts) || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                throw ValidationException::withMessages([$field => 'Date must be in YYYY-MM-DD format.']);
            }
            $q->where('due_date', $operator, $date);
        }

        $term = trim($request->string('search')->toString());
        if ($term !== '') {
            $like = '%'.str_replace(['!', '_', '%'], ['!!', '!_', '!%'], mb_strtolower($term)).'%';
            $q->where(function (Builder $matches) use ($like, $term): void {
                $matches->whereRaw("lower(task_number) like ? escape '!'", [$like])->orWhereRaw("lower(title) like ? escape '!'", [$like])
                    ->orWhereHas('client', function (Builder $client) use ($like, $term): void {
                        $client->whereRaw("lower(name) like ? escape '!'", [$like])->orWhereRaw("lower(gstin) like ? escape '!'", [$like]);
                        if ($this->identifiers->isPan($term)) {
                            $client->orWhere('pan_hash', $this->pan->blindIndex($term));
                        }
                    });
            });
        }

        $ordering = array_filter(explode(',', $request->string('ordering')->toString()), fn ($column) => in_array(ltrim($column, '-'), ['due_date', 'created_at', 'priority', 'status', 'task_number'], true));
        foreach ($ordering ?: ['due_date', '-created_at'] as $column) {
            $q->orderBy(ltrim($column, '-'), str_starts_with($column, '-') ? 'desc' : 'asc');
        }

        return $q->orderBy('id');
    }

    public function byRole(Builder $query, string $userId, ?string $role = null): Builder
    {
        if ($role === 'member') {
            return $query->whereHas('members', fn (Builder $member) => $member->where('user_id', $userId)->whereNull('removed_at'));
        }
        if ($role) {
            return $query->where($role.'_user_id', $userId);
        }

        return $query->where(fn (Builder $roles) => $roles->where('assigned_user_id', $userId)
            ->orWhere('leader_user_id', $userId)->orWhere('manager_user_id', $userId)
            ->orWhereHas('members', fn (Builder $member) => $member->where('user_id', $userId)->whereNull('removed_at')));
    }

    public function tile(Builder $query, string $tile, User $actor): Builder
    {
        $firm = $actor->firm;
        $today = FirmDate::today($firm?->timezone);
        $day = $today->toDateString();
        $pending = TaskVisibility::PENDING;
        $active = TaskVisibility::ACTIVE;

        return match ($tile) {
            'pending' => $query->whereIn('status', $pending),
            'not_started', 'in_process', 'on_hold', 'completed' => $query->where('status', $tile),
            'priority_high' => $query->whereIn('status', $pending)->where('priority', 'high'),
            'due_today' => $query->whereIn('status', $pending)->where('due_date', $day),
            'due_in_7_days' => $query->whereIn('status', $pending)->where('due_date', '>', $day)->where('due_date', '<=', $today->addDays(7)->toDateString()),
            'overdue' => $query->whereIn('status', $active)->where('due_date', '<', $day),
            'long_due' => $query->whereIn('status', $pending)->where('created_at', '<', $today->subDays($firm?->long_due_days ?: 30)->utc()),
            'with_issues', 'waiting_on_client' => $query->whereIn('status', $pending)->whereHas('issues', fn (Builder $issues) => $issues
                ->where('status', 'open')->when($tile === 'waiting_on_client', fn (Builder $client) => $client->whereHas('label', fn (Builder $labels) => $labels->where('is_client_side', true)))),
            'completed_fy' => $this->completedYear($query, $actor),
            'completed_this_month' => $query->where('status', 'completed')->where('completed_at', '>=', $today->startOfMonth()->utc()),
            'unbilled' => $query->where('status', 'completed')->where('billing_state', 'unbilled'),
            'unassigned' => $query->whereIn('status', $active)->whereNull('assigned_user_id'),
            default => $query,
        };
    }

    private function completedYear(Builder $query, User $actor): Builder
    {
        $fy = $actor->firm ? $this->calendar->currentYear($actor->firm) : null;
        if (! $fy) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('status', 'completed')->where('completed_at', '>=', $fy->start_date)
            ->where('completed_at', '<', $fy->end_date->addDay());
    }
}
