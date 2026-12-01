<?php

namespace App\Services;

use App\Helpers\FirmDate;
use App\Models\PendingIssueLabel;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\TaskIssue;
use App\Models\TaskTimeLog;
use App\Models\User;
use App\Policies\TaskPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class TaskCollaboration
{
    public function __construct(private readonly TaskWorkflow $workflow, private readonly TaskPolicy $policy) {}

    public function toggleTodo(Task $task, User $actor, string $id): Task
    {
        return DB::transaction(function () use ($task, $actor, $id): Task {
            $task = $this->workflow->lock($task);
            $this->requireWork($task, $actor);
            if (in_array($task->status, ['completed', 'deleted'], true)) {
                throw ValidationException::withMessages(['todo' => "Cannot change to-dos on a {$task->status} task. Reopen it first."]);
            }
            $todo = $task->todos()->find($id);
            abort_unless($todo, 404, 'To-do not found on this task.');
            $done = ! $todo->is_done;
            $todo->update(['is_done' => $done, 'done_at' => $done ? now() : null, 'done_by_id' => $done ? $actor->id : null]);
            $task->increment('version');
            if ($done) {
                $this->workflow->autoStart($task, $actor, 'First to-do completed');
            }

            return $task->refresh();
        });
    }

    public function finishMilestone(Task $task, User $actor, string $id, string $note, ?int $version, Request $request): Task
    {
        return DB::transaction(function () use ($task, $actor, $id, $note, $version, $request): Task {
            $task = $this->workflow->lock($task, $version);
            $progress = $task->milestoneProgress()->where('milestone_id', $id)->with('milestone')->first();
            abort_unless($progress, 404, 'Milestone not found on this task.');
            $milestone = $progress->milestone;
            $roles = $milestone->can_be_completed_by ?: TaskPolicy::DIRECT_ROLES;
            abort_unless($this->policy->admin($task, $actor) || array_intersect($roles, $this->policy->roles($task, $actor)) !== [], 403,
                "Your role on this task cannot complete the milestone '{$milestone->name}'.");
            if (in_array($task->status, ['completed', 'deleted'], true) || $progress->status === 'done') {
                throw ValidationException::withMessages(['milestone' => $progress->status === 'done'
                    ? "Milestone '{$milestone->name}' is already done."
                    : "Cannot change milestones on a {$task->status} task."]);
            }
            if (! $task->taskType->allow_out_of_order_milestones) {
                $earlier = $task->milestoneProgress()->where('status', 'pending')
                    ->whereHas('milestone', fn ($query) => $query->where('sort_order', '<', $milestone->sort_order))->with('milestone')->first();
                if ($earlier) {
                    throw ValidationException::withMessages(['milestone' => "Cannot complete '{$milestone->name}' while earlier milestone '{$earlier->milestone->name}' is still pending."]);
                }
            }

            $progress->update(['status' => 'done', 'done_by_id' => $actor->id, 'done_at' => now(), 'note' => $note]);
            $task->increment('version');
            $this->workflow->notify($task, 'milestone_done', [$task->assigned_user_id, $task->leader_user_id],
                "{$actor->full_name} completed \"{$milestone->name}\" on {$task->task_number}", $actor);
            $this->workflow->autoStart($task, $actor, 'First milestone completed');
            $task->issues()->where('status', 'open')->whereHas('label', fn ($query) => $query->whereIn('name', $milestone->auto_resolve_issue_labels ?? []))
                ->update(['status' => 'resolved', 'resolved_by_id' => $actor->id, 'resolved_at' => now(), 'resolution_note' => "Auto-resolved at milestone {$milestone->name}"]);

            if ($milestone->is_terminal) {
                try {
                    return $this->workflow->transition($task, 'completed', $actor, reason: "Terminal milestone {$milestone->name} reached", request: $request);
                } catch (ValidationException $exception) {
                    if (! isset($exception->errors()['completion_blocked']) && ! isset($exception->errors()['status'])) {
                        throw $exception;
                    }
                } catch (HttpException $exception) {
                    if ($exception->getStatusCode() !== 403) {
                        throw $exception;
                    }
                }
            }

            return $task->refresh();
        });
    }

    public function raiseIssue(Task $task, User $actor, array $data, Request $request): TaskIssue
    {
        return DB::transaction(function () use ($task, $actor, $data, $request): TaskIssue {
            $task = $this->workflow->lock($task);
            $this->requireWork($task, $actor);
            $this->workflow->requireLive($task, 'raise an issue');
            $label = PendingIssueLabel::where('firm_id', $task->firm_id)->where('is_active', true)->find($data['label_id']);
            if (! $label) {
                throw ValidationException::withMessages(['label_id' => 'Unknown or inactive issue label.']);
            }
            $issue = $task->issues()->create([
                'label_id' => $label->id, 'raised_by_id' => $actor->id, 'raised_at' => now(),
                'detail' => $data['detail'] ?? '', 'due_date' => $data['due_date'] ?? null,
            ])->refresh();
            $this->workflow->auditTask($task, 'issue.raise', $actor, $request, new: ['label' => $label->name]);
            $this->workflow->notify($task, 'issue_raised', [$task->assigned_user_id, $task->leader_user_id, $task->manager_user_id],
                "Issue on {$task->task_number}: {$label->name}", $actor, $issue->detail ?: $task->title);

            return $issue;
        });
    }

    public function resolveIssue(Task $task, User $actor, string $id, string $note, Request $request): TaskIssue
    {
        return DB::transaction(function () use ($task, $actor, $id, $note, $request): TaskIssue {
            $task = $this->workflow->lock($task);
            $this->requireWork($task, $actor);
            $issue = $task->issues()->with('label')->find($id);
            abort_unless($issue, 404, 'Issue not found on this task.');
            if ($issue->status !== 'open') {
                throw ValidationException::withMessages(['issue_id' => "Issue is already {$issue->status}."]);
            }
            $issue->update(['status' => 'resolved', 'resolved_by_id' => $actor->id, 'resolved_at' => now(), 'resolution_note' => $note]);
            $this->workflow->auditTask($task, 'issue.resolve', $actor, $request, new: ['label' => $issue->label->name]);
            $this->workflow->notify($task, 'issue_resolved', [$issue->raised_by_id, $task->assigned_user_id],
                "Issue resolved on {$task->task_number}: {$issue->label->name}", $actor, $note ?: $task->title);

            return $issue;
        });
    }

    public function comment(Task $task, User $actor, string $body, array $mentions, bool $internal, Request $request): TaskComment
    {
        return DB::transaction(function () use ($task, $actor, $body, $mentions, $internal, $request): TaskComment {
            $task = $this->workflow->lock($task);
            $this->requireWork($task, $actor);
            $this->workflow->requireLive($task, 'comment');
            $valid = User::where('firm_id', $task->firm_id)->where('is_active', true);
            $ids = array_filter($mentions, fn ($id) => is_string($id) && Str::isUuid($id));
            preg_match_all('/@([a-zA-Z0-9_.+-]+@[a-zA-Z0-9-]+\.[a-zA-Z0-9-.]+|[a-zA-Z0-9_]+(?:\s+[a-zA-Z0-9_]+)?)/', $body, $matches);
            foreach ($matches[1] as $token) {
                $name = mb_strtolower(trim($token));
                $person = (clone $valid)->whereRaw('lower(email) = ?', [$name])->first()
                    ?? (clone $valid)->whereRaw('lower(full_name) = ?', [$name])->first();
                if ($person) {
                    $ids[] = $person->id;
                }
            }
            $people = $valid->whereIn('id', array_unique($ids))->get();
            $ids = $people->pluck('id')->all();
            $comment = $task->comments()->create(['user_id' => $actor->id, 'body' => $body, 'mentions' => $ids, 'is_internal' => $internal]);
            if ($task->assigned_user_id === $actor->id) {
                $this->workflow->autoStart($task, $actor, 'Comment posted by assigned user');
            }
            foreach ($people as $person) {
                if (array_intersect(TaskPolicy::DIRECT_ROLES, $this->policy->roles($task, $person)) === []) {
                    $this->addMember($task, $person, $actor, $request, true);
                }
                $this->workflow->notify($task, 'mentioned', [$person->id], "{$actor->full_name} mentioned you on {$task->task_number}", $actor, mb_substr($body, 0, 500));
            }
            $this->workflow->notify($task, 'comment_posted', array_diff($this->workflow->recipientIds($task), $ids),
                "{$actor->full_name} commented on {$task->task_number}", $actor, mb_substr($body, 0, 500));

            return $comment;
        });
    }

    public function member(Task $task, User $actor, string $id, Request $request, bool $add): Task
    {
        return DB::transaction(function () use ($task, $actor, $id, $request, $add): Task {
            $task = $this->workflow->lock($task);
            abort_unless($this->policy->reassign($task, $actor), 403);
            $person = User::where('firm_id', $task->firm_id)->findOrFail($id);
            if ($add) {
                $this->workflow->requireLive($task, 'add a member');
                $this->workflow->activeUser($id, $task->firm_id, 'user_id');
                if (array_intersect(TaskPolicy::DIRECT_ROLES, $this->policy->roles($task, $person)) !== []) {
                    throw ValidationException::withMessages(['user_id' => 'This person already has a role on the task.']);
                }
                $this->addMember($task, $person, $actor, $request);
            } else {
                $member = $task->members()->where('user_id', $id)->whereNull('removed_at')->first();
                if (! $member) {
                    throw ValidationException::withMessages(['user_id' => 'This person is not a member of the task.']);
                }
                $member->update(['removed_at' => now()]);
                $this->workflow->assignment($task, 'member_removed', $id, null, $actor, '', 'manual');
                $this->workflow->auditTask($task, 'task.member_remove', $actor, $request, old: ['user' => $person->full_name]);
            }

            return $task;
        });
    }

    public function logTime(Task $task, User $actor, array $data): TaskTimeLog
    {
        return DB::transaction(function () use ($task, $actor, $data): TaskTimeLog {
            $task = $this->workflow->lock($task);
            $this->requireWork($task, $actor);
            $this->workflow->requireLive($task, 'log time');
            User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $this->validateWorkDate($task, $actor->id, $data['work_date'], (int) $data['minutes']);

            $log = $task->timeLogs()->create([
                'user_id' => $actor->id, 'work_date' => $data['work_date'], 'minutes' => $data['minutes'],
                'is_billable' => $data['is_billable'] ?? true, 'note' => $data['note'] ?? '',
            ])->refresh();
            $this->workflow->autoStart($task, $actor, 'Time log added');

            return $log;
        });
    }

    public function canEditTime(TaskTimeLog $log, User $actor): bool
    {
        return $this->policy->admin($log->task, $actor)
            || ($log->user_id === $actor->id && $log->created_at->gt(now()->subDay()));
    }

    public function validateWorkDate(Task $task, string $userId, string $date, int $minutes, ?TaskTimeLog $exclude = null): void
    {
        if ($date > FirmDate::today($task->firm->timezone)->toDateString()) {
            throw ValidationException::withMessages(['work_date' => 'Cannot log time for a future date.']);
        }
        $total = TaskTimeLog::where('user_id', $userId)->where('work_date', $date)
            ->when($exclude, fn ($query) => $query->whereKeyNot($exclude->id))->sum('minutes');
        if ($total + $minutes > 1440) {
            throw ValidationException::withMessages(['minutes' => 'You already logged '.intdiv($total, 60).'h '.($total % 60)."m on {$date}. A day cannot exceed 24 hours."]);
        }
    }

    private function requireWork(Task $task, User $actor): void
    {
        abort_unless($this->policy->work($task, $actor), 403, 'Only people with a role on this task can perform this action.');
    }

    private function addMember(Task $task, User $person, User $actor, Request $request, bool $viaMention = false): void
    {
        $member = $task->members()->where('user_id', $person->id)->first();
        if ($member && $member->removed_at === null) {
            if (! $viaMention) {
                throw ValidationException::withMessages(['user_id' => 'This person is already a member.']);
            }

            return;
        }
        $task->members()->updateOrCreate(['user_id' => $person->id], ['added_by_id' => $actor->id, 'removed_at' => null]);
        $this->workflow->assignment($task, 'member_added', null, $person->id, $actor,
            $viaMention ? 'Auto-added via @mention in comment' : '', $viaMention ? 'mention' : 'manual');
        $this->workflow->auditTask($task, 'task.member_add', $actor, $request, new: ['user' => $person->full_name]);
        if (! $viaMention) {
            $this->workflow->notify($task, 'role_granted', [$person->id], "You were added as a member on {$task->task_number}", $actor);
        }
    }
}
