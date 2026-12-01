<?php

namespace App\Services;

use App\Events\TaskActivity;
use App\Helpers\FirmDate;
use App\Models\Branch;
use App\Models\Client;
use App\Models\FinancialYear;
use App\Models\Firm;
use App\Models\Task;
use App\Models\TaskType;
use App\Models\User;
use App\Policies\TaskPolicy;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TaskWorkflow
{
    public const TRANSITIONS = [
        'not_started' => ['in_process', 'on_hold', 'completed', 'deleted'],
        'in_process' => ['on_hold', 'completed', 'deleted'],
        'on_hold' => ['in_process', 'deleted'],
        'completed' => ['in_process', 'deleted'],
        'deleted' => [],
    ];

    public function __construct(
        private readonly TaskPolicy $policy,
        private readonly FinancialCalendar $calendar,
        private readonly DueDateRules $dueDates,
        private readonly AuditTrail $audit,
        private readonly StructuredLog $log,
    ) {}

    public function create(Firm $firm, array $data, ?User $actor, ?Request $request = null): Task
    {
        $duplicateDetails = null;
        try {
            return DB::transaction(function () use ($firm, $data, $actor, $request, &$duplicateDetails): Task {
                $firm = Firm::whereKey($firm->id)->lockForUpdate()->firstOrFail();
                abort_unless($actor === null || ($actor->firm_id === $firm->id && $actor->mayCreateTasks()), 403);
                $client = Client::where('firm_id', $firm->id)->lockForUpdate()->find($data['client']);
                $type = TaskType::with(['service.category', 'milestones', 'todoTemplates'])->find($data['task_type']);

                if (! $client || ! $client->is_active || $client->is_blocked_for_new_tasks) {
                    throw ValidationException::withMessages(['client' => match (true) {
                        ! $client => 'Client does not belong to this firm.',
                        ! $client->is_active => 'Cannot create task for an inactive client.',
                        default => 'Client is blocked for new tasks (e.g. pending fees).',
                    }]);
                }
                if (! $type || ! $type->is_active || $type->service->category->firm_id !== $firm->id) {
                    throw ValidationException::withMessages(['task_type' => 'Task type is inactive or does not belong to this firm.']);
                }

                [$fy, $period] = $this->resolvePeriod($firm, $type, $data);
                $duplicateDetails = [$client->name, $type->name, $period?->label ?? 'this period'];
                $branch = isset($data['branch'])
                    ? Branch::where('firm_id', $firm->id)->find($data['branch'])
                    : ($actor?->branches()->where('accounts_branch.firm_id', $firm->id)->first()
                        ?? $firm->branches()->orderByDesc('is_default')->orderBy('id')->first());
                if (! $branch) {
                    throw ValidationException::withMessages(['branch' => 'A branch belonging to this firm is required.']);
                }

                $today = FirmDate::today($firm->timezone);
                $manual = ! empty($data['due_date']);
                [$computed, $explanation] = $this->dueDates->calculate($type->default_due_rule, $today, $period?->start_date, $period?->end_date, $period?->sequence, $fy?->end_date);
                $due = $manual ? $data['due_date'] : $computed->toDateString();
                $roleUids = [];
                foreach (TaskPolicy::DIRECT_ROLES as $role) {
                    $key = $role.'_user';
                    $roleUids[$key.'_id'] = $this->activeUser($data[$key] ?? null, $firm->id, $key)?->id;
                }
                $source = $data['source'] ?? 'manual';
                $label = $period?->label ?? ($fy ? 'FY '.$fy->label : null);
                $title = $data['title'] ?? '';
                if ($title === '') {
                    $title = mb_substr(implode(' · ', array_filter([$type->name, $label, $client->name])), 0, 255);
                }
                $task = Task::create([
                    'firm_id' => $firm->id, 'branch_id' => $branch->id, 'task_number' => $this->nextNumber($firm, $today->year),
                    'client_id' => $client->id, 'task_type_id' => $type->id, 'task_type_name_snapshot' => $type->name,
                    'fy_id' => $fy?->id, 'period_id' => $period?->id, 'title' => $title, 'description' => $data['description'] ?? '',
                    'status' => 'not_started', 'priority' => $data['priority'] ?? 'normal', 'due_date' => $due,
                    'due_date_source' => $manual ? 'manual' : 'rule', 'created_by_id' => $actor?->id, 'source' => $source,
                    'bulk_batch_run_id' => $data['bulk_batch_run_id'] ?? null, 'version' => 1, ...$roleUids,
                ])->refresh();
                $task->todos()->createMany($type->todoTemplates->map(fn ($todo) => $todo->only(['text', 'sort_order', 'is_mandatory']) + ['source' => 'template'])->all());
                $task->milestoneProgress()->createMany($type->milestones->map(fn ($milestone) => ['milestone_id' => $milestone->id, 'status' => 'pending'])->all());
                foreach (TaskPolicy::DIRECT_ROLES as $role) {
                    if ($id = $roleUids[$role.'_user_id']) {
                        $this->assignment($task, $role, null, $id, $actor, '', $source === 'manual' ? 'manual' : 'bulk');
                        $assigned = $role === 'assigned';
                        $by = $actor?->full_name ?? 'System';
                        $this->notify($task, $assigned ? 'task_assigned' : 'role_granted', [$id], $assigned
                            ? "{$by} assigned you {$task->task_number}" : "You are the {$role} on {$task->task_number}", $actor);
                    }
                }
                $this->auditTask($task, 'task.create', $actor, $request, new: [
                    'task_number' => $task->task_number, 'title' => $title, 'client' => $client->name,
                ]);
                $this->log->event('task.create', 'Task', $task->id, detail: ['due_date' => $due, 'explanation' => $explanation, 'source' => $source]);

                return $task;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (! str_contains($exception->getMessage(), 'unique_client_task_period') && ! str_contains($exception->getMessage(), 'tasks_task.client_id')) {
                throw $exception;
            }
            $name = $duplicateDetails ? implode(' / ', $duplicateDetails) : 'this client, task type and period';
            throw ValidationException::withMessages(['duplicate' => "A task for {$name} already exists."]);
        }
    }

    public function edit(Task $task, User $actor, array $changes, ?int $version, Request $request): Task
    {
        return DB::transaction(function () use ($task, $actor, $changes, $version, $request): Task {
            $task = $this->lock($task, $version);
            abort_unless($this->policy->reassign($task, $actor), 403, 'Only an Admin, or the leader or manager of this task, can edit it.');
            $this->requireLive($task, 'edit');
            $task->fill($changes);
            $updated = $task->getDirty();
            if ($updated === []) {
                return $task;
            }
            $before = array_intersect_key($task->getRawOriginal(), $updated);
            if (array_key_exists('due_date', $updated)) {
                $task->due_date_source = 'manual';
            }
            $task->version++;
            $task->save();
            $this->auditTask($task, 'task.edit', $actor, $request, $before, $updated);

            return $task;
        });
    }

    public function transition(
        Task $task,
        string $status,
        ?User $actor,
        string $reason = '',
        string $hold = '',
        ?int $version = null,
        ?Request $request = null,
        bool $automatic = false,
    ): Task {
        return DB::transaction(function () use ($task, $status, $actor, $reason, $hold, $version, $request, $automatic): Task {
            $task = $this->lock($task, $version);
            $from = $task->status;
            if ($from === $status) {
                return $task;
            }
            if (! in_array($status, self::TRANSITIONS[$from] ?? [], true)) {
                throw ValidationException::withMessages(['status' => "Cannot move a task from \"{$from}\" to \"{$status}\"."]);
            }
            if (! $automatic) {
                if ($status === 'deleted' || $from === 'completed') {
                    $action = $status === 'deleted' ? 'delete' : 'reopen';
                    abort_unless($this->policy->admin($task, $actor), 403, "Only an Admin or Superadmin can {$action} a task.");
                } else {
                    abort_unless($this->policy->changeStatus($task, $actor, $status), 403, 'You do not have permission to change the task status.');
                }
            }
            if ($status === 'on_hold' && trim($hold) === '') {
                throw ValidationException::withMessages(['on_hold_reason' => 'Reason is required when placing a task on hold.']);
            }

            if ($status === 'on_hold' || $from === 'on_hold') {
                $task->on_hold_reason = $status === 'on_hold' ? trim($hold) : '';
            }
            if ($status === 'completed') {
                $this->canComplete($task);
                $task->completed_at = now();
                $task->completed_by_id = $actor?->id;
            } elseif ($from === 'completed' && $status === 'in_process') {
                $task->completed_at = null;
                $task->completed_by_id = null;
            }
            if ($status === 'deleted') {
                if (trim($reason) === '') {
                    throw ValidationException::withMessages(['reason' => 'A reason is required to delete a task.']);
                }
                $task->deleted_at = now();
                $task->deleted_by_id = $actor?->id;
                $task->delete_reason = trim($reason);
            }

            $task->status = $status;
            $task->version++;
            $task->save();
            $cause = $reason ?: $hold;
            $task->statusLogs()->create([
                'old_status' => $from, 'new_status' => $status, 'changed_by_id' => $actor?->id,
                'changed_at' => now(), 'reason' => $cause,
            ]);
            $this->auditTask($task, 'task.status_change', $actor, $request, ['status' => $from], ['status' => $status, 'reason' => $cause]);
            if ($status === 'completed') {
                $by = $actor?->full_name ?? 'System';
                $this->notify($task, 'task_completed', [$task->leader_user_id, $task->manager_user_id, $task->created_by_id], "{$by} completed {$task->task_number}", $actor);
            } elseif ($status === 'deleted') {
                $this->notify($task, 'task_deleted', $this->recipientIds($task), "{$task->task_number} was deleted", $actor, "{$task->title}\nReason: {$cause}");
            }

            return $task;
        });
    }

    public function pickup(Task $task, User $actor, Request $request): Task
    {
        return DB::transaction(function () use ($task, $actor, $request): Task {
            $task = $this->lock($task);
            abort_unless($actor->is_active && $actor->firm_id === $task->firm_id, 403);
            if (! $task->firm->allow_pickup || ! in_array($task->status, TaskVisibility::ACTIVE, true)
                || ($task->assigned_user_id && $task->assigned_user_id !== $actor->id)) {
                throw ValidationException::withMessages(['error' => match (true) {
                    ! $task->firm->allow_pickup => 'Task pickup is not enabled for this firm.',
                    (bool) $task->assigned_user_id => 'Task is already assigned.',
                    default => 'Only open tasks can be picked up.',
                }]);
            }
            $old = $task->assigned_user_id;
            $task->assigned_user_id = $actor->id;
            $task->version++;
            $task->save();
            $this->assignment($task, 'assigned', $old, $actor->id, $actor, 'Picked up from unassigned pool', 'pickup');
            $this->auditTask($task, 'task.pickup', $actor, $request, new: ['assigned_user' => $actor->full_name]);
            $this->notify($task, 'task_reassigned', [$task->leader_user_id, $task->manager_user_id],
                "{$actor->full_name} picked up {$task->task_number}", $actor);

            return $task;
        });
    }

    public function reassign(Task $task, string $role, ?string $newId, ?User $actor, string $reason, ?Request $request = null, ?int $version = null, string $trigger = 'manual'): Task
    {
        return DB::transaction(function () use ($task, $role, $newId, $actor, $reason, $request, $version, $trigger): Task {
            $task = $this->lock($task, $version);
            abort_unless($this->policy->reassign($task, $actor), 403, 'Only an Admin, or the leader or manager of this task, can re-assign it.');
            $this->requireLive($task, 'reassign');
            if (! in_array($role, TaskPolicy::DIRECT_ROLES, true) || mb_strlen(trim($reason)) < 3) {
                throw ValidationException::withMessages(['reason' => 'A valid role and reason (minimum 3 characters) are required for re-assignment.']);
            }
            $next = $this->activeUser($newId, $task->firm_id, 'new_user_id');
            $key = $role.'_user_id';
            $previous = $task->{$key};
            if ($previous === $next?->id) {
                throw ValidationException::withMessages(['new_user_id' => 'This user already holds this role on the task.']);
            }
            $task->{$key} = $next?->id;
            $task->version++;
            $task->save();
            $this->assignment($task, $role, $previous, $next?->id, $actor, $reason, $trigger);
            $this->auditTask($task, 'task.reassign_'.$role, $actor, $request,
                ['user' => $previous ? User::find($previous)?->full_name : null], ['user' => $next?->full_name, 'reason' => $reason]);
            $this->notify($task, $role === 'assigned' ? 'task_reassigned' : 'role_granted',
                [$previous, $next?->id, $task->leader_user_id], "Assignment changed for {$task->task_number}", $actor, "{$task->title}\nReason: {$reason}");

            return $task;
        });
    }

    public function lock(Task $task, ?int $version = null): Task
    {
        $loaded = Task::with('firm')->whereKey($task->id)->lockForUpdate()->firstOrFail();
        if ($version !== null && $loaded->version !== $version) {
            throw new HttpResponseException(response()->json(['detail' => 'Conflict: someone else changed this task. Please refresh and try again.'], 409));
        }

        return $loaded;
    }

    public function requireLive(Task $task, string $activity): void
    {
        if ($task->status === 'deleted') {
            throw ValidationException::withMessages(['error' => "Cannot {$activity} on a deleted task."]);
        }
    }

    public function autoStart(Task $task, ?User $actor, string $reason): void
    {
        if ($task->status === 'not_started') {
            $this->transition($task, 'in_process', $actor, reason: $reason, automatic: true);
        }
    }

    public function activeUser(?string $id, string $firmId, string $field): ?User
    {
        if (! $id) {
            return null;
        }
        $user = User::where('firm_id', $firmId)->find($id);
        if (! $user || ! $user->is_active) {
            throw ValidationException::withMessages([$field => $user ? 'User is inactive and cannot be given a task role.' : 'User not found in this firm.']);
        }

        return $user;
    }

    public function assignment(Task $task, string $field, ?string $from, ?string $to, ?User $actor, string $reason, string $trigger): void
    {
        $task->assignmentLogs()->create([
            'field' => $field, 'old_user_id' => $from, 'new_user_id' => $to, 'changed_by_id' => $actor?->id,
            'changed_at' => now(), 'reason' => $reason, 'trigger' => $trigger,
        ]);
    }

    public function auditTask(Task $task, string $action, ?User $actor, ?Request $request, ?array $old = null, ?array $new = null): void
    {
        $this->audit->record($task->firm_id, $action, 'Task', $task->id, $actor?->id, $actor ? 'user' : 'system', $old, $new, $request);
    }

    public function notify(Task $task, string $kind, array $ids, string $title, ?User $actor, ?string $body = null): void
    {
        $recipients = array_values(array_unique(array_filter($ids, fn ($id) => $id && $id !== $actor?->id)));
        if ($recipients !== []) {
            event(new TaskActivity($kind, $task, $recipients, $title, $body ?? $task->title, $actor?->id));
        }
    }

    public function recipientIds(Task $task): array
    {
        return [$task->assigned_user_id, $task->leader_user_id, $task->manager_user_id,
            ...$task->members()->whereNull('removed_at')->pluck('user_id')->all()];
    }

    private function nextNumber(Firm $firm, int $year): string
    {
        $sequence = DB::table('tasks_tasksequence')->where('firm_id', $firm->id)->where('year', $year);
        if ($sequence->exists()) {
            $sequence->increment('last_number');
        } else {
            DB::table('tasks_tasksequence')->insert(['firm_id' => $firm->id, 'year' => $year, 'last_number' => 1]);
        }

        return sprintf('FF-%d-%06d', $year, $sequence->value('last_number'));
    }

    private function resolvePeriod(Firm $firm, TaskType $type, array $data): array
    {
        $period = isset($data['period']) ? $this->calendar->periods($firm->id)->with('financialYear')->find($data['period']) : null;
        if (isset($data['period']) && ! $period) {
            throw ValidationException::withMessages(['period' => 'Period does not belong to this firm.']);
        }
        $fy = isset($data['fy']) ? FinancialYear::where('firm_id', $firm->id)->find($data['fy']) : $period?->financialYear;
        if (isset($data['fy']) && ! $fy) {
            throw ValidationException::withMessages(['fy' => 'Financial year does not belong to this firm.']);
        }
        if ($period && $period->fy_id !== $fy?->id) {
            throw ValidationException::withMessages(['period' => 'Period does not belong to the selected financial year.']);
        }
        if (! $fy && $type->requires_fy) {
            $fy = $this->calendar->currentYear($firm);
            if (! $fy) {
                throw ValidationException::withMessages(['fy' => 'No financial year exists for today. Ask an admin to run FY generation.']);
            }
        }

        return [$fy, $period];
    }

    private function canComplete(Task $task): void
    {
        $blockingTodos = $task->todos()->where('is_mandatory', true)->where('is_done', false)->pluck('text')
            ->map(fn ($text) => "Mandatory to-do open: '{$text}'");
        $blockingIssues = $task->issues()->where('status', 'open')->whereHas('label', fn ($label) => $label->where('blocks_completion', true))
            ->with('label')->get()->map(fn ($issue) => "Open blocking issue: '{$issue->label->name}'");
        $pendingMilestones = $task->milestoneProgress()->where('status', 'pending')->with('milestone')->get()
            ->map(fn ($progress) => "Milestone not done: '{$progress->milestone->name}'");
        $blockers = $blockingTodos->concat($blockingIssues)->concat($pendingMilestones)->all();
        if ($blockers !== []) {
            throw ValidationException::withMessages(['completion_blocked' => $blockers]);
        }
    }
}
