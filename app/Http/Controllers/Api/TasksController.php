<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\ApiPagination;
use App\Http\Resources\TaskItemResource;
use App\Http\Resources\TaskResource;
use App\Models\Task;
use App\Services\TaskCollaboration;
use App\Services\TaskFiles;
use App\Services\TaskQueries;
use App\Services\TaskWorkflow;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class TasksController
{
    public function __construct(
        private readonly TaskQueries $queries,
        private readonly TaskWorkflow $workflow,
        private readonly TaskCollaboration $collaboration,
    ) {}

    public function index(Request $request, ApiPagination $pages): JsonResponse
    {
        $this->authorize($request);

        return response()->json($pages->paginate($request, $this->queries->filtered($request), fn ($task) => new TaskResource($task)));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(new TaskResource($this->find($request, $id, true), true));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize($request);
        $actor = $request->user();
        if (! $actor->mayCreateTasks() || ! $actor->firm) {
            return response()->json(['error' => 'You are not allowed to create tasks. Ask an admin to allow it for you (Team page) or for all staff (Settings).'], 403);
        }
        $data = $request->validate([
            'client' => ['required', 'uuid'], 'task_type' => ['required', 'uuid'],
            'fy' => ['nullable', 'uuid'], 'period' => ['nullable', 'uuid'], 'branch' => ['nullable', 'uuid'],
            'title' => ['nullable', 'string', 'max:255'], 'description' => ['nullable', 'string'],
            'priority' => [Rule::in(['normal', 'high'])], 'due_date' => ['nullable', 'date_format:Y-m-d'],
            'assigned_user' => ['nullable', 'uuid'], 'leader_user' => ['nullable', 'uuid'], 'manager_user' => ['nullable', 'uuid'],
        ]);

        try {
            $task = $this->workflow->create($actor->firm, $data, $actor, $request);
        } catch (ValidationException $exception) {
            if ($duplicate = $exception->errors()['duplicate'][0] ?? null) {
                return response()->json(['duplicate' => $duplicate], 400);
            }
            throw $exception;
        }

        return $this->detail($request, $task, 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $task = $this->find($request, $id);
        $rules = [
            'version' => ['required', 'integer', 'min:1'],
            'title' => ['sometimes', 'required', 'string', 'max:255'], 'description' => ['nullable', 'string'],
            'priority' => [Rule::in(['normal', 'high'])], 'due_date' => ['date_format:Y-m-d'], 'start_date' => ['nullable', 'date_format:Y-m-d'],
        ];
        $unknown = array_diff(array_keys($request->all()), array_keys($rules));
        if ($unknown !== []) {
            throw ValidationException::withMessages(['unknown_fields' => 'These fields cannot be changed here: '.implode(', ', $unknown).'. Use the status, re-assign or billing actions.']);
        }
        $data = $request->validate($rules);
        $version = (int) $data['version'];
        unset($data['version']);
        if (array_key_exists('description', $data)) {
            $data['description'] ??= '';
        }

        try {
            $updated = $this->workflow->edit($task, $request->user(), $data, $version, $request);
        } catch (HttpResponseException $exception) {
            if ($exception->getResponse()->getStatusCode() !== 409) {
                throw $exception;
            }

            return response()->json(['error' => 'Conflict: Someone else has updated this task. Please refresh before saving changes.'], 409);
        }

        return $this->detail($request, $updated);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $task = $this->find($request, $id);
        $actor = $request->user();
        if (! $actor->isAdmin()) {
            return response()->json(['error' => 'Only Admin or Superadmin can delete tasks.'], 403);
        }
        $reason = trim($request->string('reason')->toString());
        if ($reason === '') {
            return response()->json(['error' => 'A delete reason is required.'], 400);
        }
        $this->workflow->transition($task, 'deleted', $actor, $reason, version: $this->version($request), request: $request);

        return response()->json(['message' => 'Task deleted successfully.']);
    }

    public function pickup(Request $request, string $id): JsonResponse
    {
        return $this->detail($request, $this->workflow->pickup($this->find($request, $id), $request->user(), $request));
    }

    public function reassign(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'field' => [Rule::in(['assigned', 'leader', 'manager'])], 'new_user_id' => ['nullable', 'uuid'],
            'reason' => ['required', 'string', 'min:3'],
        ]);
        $task = $this->workflow->reassign($this->find($request, $id), $data['field'] ?? 'assigned',
            $data['new_user_id'] ?? null, $request->user(), $data['reason'], $request, $this->version($request));

        return $this->detail($request, $task);
    }

    public function status(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(TaskWorkflow::TRANSITIONS))], 'reason' => ['nullable', 'string'],
            'on_hold_reason' => ['nullable', 'string'],
        ]);
        $task = $this->workflow->transition($this->find($request, $id), $data['status'], $request->user(),
            $data['reason'] ?? '', $data['on_hold_reason'] ?? '', $this->version($request), $request);

        return $this->detail($request, $task);
    }

    public function todo(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['todo_id' => ['required', 'uuid']]);

        return $this->detail($request, $this->collaboration->toggleTodo($this->find($request, $id), $request->user(), $data['todo_id']));
    }

    public function milestone(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['milestone_id' => ['required', 'uuid'], 'note' => ['nullable', 'string']]);

        return $this->detail($request, $this->collaboration->finishMilestone($this->find($request, $id),
            $request->user(), $data['milestone_id'], $data['note'] ?? '', $this->version($request), $request));
    }

    public function comment(Request $request, string $id): JsonResponse
    {
        $body = $request->input('body');
        if ($body === null || (is_string($body) && trim($body) === '')) {
            return response()->json(['body' => 'Comment body cannot be empty.'], 400);
        }
        $data = $request->validate(['body' => ['required', 'string', 'max:10000'], 'mentions' => ['array', 'list']]);
        $comment = $this->collaboration->comment($this->find($request, $id), $request->user(), trim($data['body']),
            $data['mentions'] ?? [], $request->boolean('is_internal', true), $request);

        return response()->json(new TaskItemResource($comment), 201);
    }

    public function raiseIssue(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['label_id' => ['required', 'uuid'], 'detail' => ['nullable', 'string'], 'due_date' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(new TaskItemResource($this->collaboration->raiseIssue($this->find($request, $id), $request->user(), $data, $request)), 201);
    }

    public function resolveIssue(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['issue_id' => ['required', 'uuid'], 'note' => ['nullable', 'string']]);

        return response()->json(new TaskItemResource($this->collaboration->resolveIssue($this->find($request, $id),
            $request->user(), $data['issue_id'], $data['note'] ?? '', $request)));
    }

    public function logTime(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'work_date' => ['required', 'date_format:Y-m-d'], 'minutes' => ['required', 'integer', 'between:1,1440'],
            'is_billable' => ['boolean'], 'note' => ['nullable', 'string'],
        ]);

        return response()->json(new TaskItemResource($this->collaboration->logTime($this->find($request, $id), $request->user(), $data)), 201);
    }

    public function member(Request $request, string $id, string $operation): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'uuid']]);

        return $this->detail($request, $this->collaboration->member($this->find($request, $id), $request->user(),
            $data['user_id'], $request, $operation === 'add'));
    }

    public function upload(Request $request, string $id, TaskFiles $files): JsonResponse
    {
        return response()->json(new TaskItemResource($files->upload($this->find($request, $id), $request->user(),
            $request->file('file'), $request->boolean('confirm_duplicate'), $request)), 201);
    }

    public function deleteAttachment(Request $request, string $id, TaskFiles $files): JsonResponse
    {
        $data = $request->validate(['attachment_id' => ['required', 'uuid']]);

        return $this->detail($request, $files->delete($this->find($request, $id), $request->user(), $data['attachment_id'], $request));
    }

    public function download(Request $request, string $id, string $attachment, TaskFiles $files): Response
    {
        return $files->download($this->find($request, $id), $request->user(), $attachment);
    }

    private function authorize(Request $request): void
    {
        abort_unless($request->user()->firm_id || $request->user()->is_superuser, 403);
    }

    private function find(Request $request, string $id, bool $detail = false): Task
    {
        $this->authorize($request);
        $task = $detail ? $this->queries->detail($request->user(), $id) : $this->queries->visible($request->user(), true)->find($id);
        abort_if($task === null, 404, 'Task not found.');

        return $task;
    }

    private function detail(Request $request, Task $task, int $status = 200): JsonResponse
    {
        $fresh = $this->queries->detail($request->user(), $task->id);

        return response()->json($fresh ? new TaskResource($fresh, true) : [
            'message' => 'Saved. You no longer have access to this task.', 'id' => $task->id,
        ], $status);
    }

    private function version(Request $request): ?int
    {
        $value = Validator::make($request->all(), ['version' => ['nullable', 'integer', 'min:1']])->validate()['version'] ?? null;

        return $value !== null ? (int) $value : null;
    }
}
