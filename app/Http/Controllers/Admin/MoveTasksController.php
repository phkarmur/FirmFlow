<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Services\AuditTrail;
use App\Services\TaskCollaboration;
use App\Services\TaskQueries;
use App\Services\TaskVisibility;
use App\Services\TaskWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class MoveTasksController
{
    public function __invoke(Request $request, string $id, TaskQueries $queries, TaskWorkflow $workflow, TaskCollaboration $collaboration, AuditTrail $audit): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->isAdmin() && $actor->firm_id, 403);
        $source = User::where('firm_id', $actor->firm_id)->findOrFail($id);
        $availableRoles = ['assigned', 'leader', 'manager', 'member'];
        $roles = $request->input('roles') ?: $availableRoles;
        if (! is_array($roles) || ! array_is_list($roles) || array_filter($roles, fn ($role) => ! in_array($role, $availableRoles, true))) {
            return response()->json(['roles' => 'Roles must be a list of: assigned, leader, manager, member.'], 400);
        }
        $roles = array_values(array_unique($roles));
        $open = $queries->visible($actor)->whereIn('status', TaskVisibility::PENDING);
        $roleQueries = array_map(fn ($role) => $queries->byRole(clone $open, $source->id, $role), array_combine($roles, $roles));

        if ($request->boolean('preview')) {
            $taskIds = [];
            foreach ($roleQueries as $query) {
                $taskIds = [...$taskIds, ...(clone $query)->orderBy('due_date')->limit(50)->pluck('id')->all()];
            }
            $tasks = $open->whereKey(array_unique($taskIds))->orderBy('due_date')->limit(50)->get();

            return response()->json([
                'counts' => array_map(fn ($query) => $query->count(), $roleQueries),
                'tasks' => $tasks->map(fn ($row) => $row->only(['id', 'task_number', 'title', 'status']) + ['due_date' => $row->due_date->toDateString()]),
            ]);
        }

        $targetId = $request->input('to_user_id');
        $target = is_string($targetId) && Str::isUuid($targetId)
            ? User::where('firm_id', $actor->firm_id)->where('is_active', true)->find($targetId)
            : null;
        if (! $target || $target->id === $source->id) {
            return response()->json(['to_user_id' => 'Choose another active user to receive the tasks.'], 400);
        }
        $reason = $request->input('reason');
        $reason = is_string($reason) ? trim($reason) : '';
        if (mb_strlen($reason) < 3) {
            return response()->json(['reason' => 'A reason (minimum 3 characters) is required.'], 400);
        }

        $moved = array_fill_keys($roles, 0);
        $errors = [];
        foreach ($roleQueries as $role => $query) {
            foreach ($query->get() as $task) {
                try {
                    if ($role === 'member') {
                        DB::transaction(function () use ($actor, $collaboration, $request, $source, $target, $task): void {
                            $collaboration->member($task, $actor, $source->id, $request, false);
                            $task->refresh();
                            if (! in_array($target->id, [$task->assigned_user_id, $task->leader_user_id, $task->manager_user_id], true)
                                && ! $task->members()->where('user_id', $target->id)->whereNull('removed_at')->exists()) {
                                $collaboration->member($task, $actor, $target->id, $request, true);
                            }
                        });
                    } else {
                        $workflow->reassign($task, $role, $target->id, $actor, $reason, $request, trigger: 'bulk');
                    }
                    $moved[$role]++;
                } catch (ValidationException|HttpExceptionInterface $exception) {
                    $errors[] = ['task_number' => $task->task_number, 'role' => $role, 'error' => mb_substr($exception->getMessage(), 0, 300)];
                }
            }
        }
        $audit->record($actor->firm_id, 'user.move_tasks', 'User', $source->id, newValue: [
            'to' => $target->full_name, 'moved' => $moved, 'errors' => count($errors), 'reason' => $reason,
        ], request: $request);

        return response()->json(compact('moved', 'errors'));
    }
}
