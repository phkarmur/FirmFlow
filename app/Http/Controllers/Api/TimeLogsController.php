<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\ApiPagination;
use App\Http\Resources\TaskItemResource;
use App\Models\TaskTimeLog;
use App\Models\User;
use App\Services\TaskCollaboration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class TimeLogsController
{
    public function __construct(private readonly TaskCollaboration $collaboration) {}

    public function index(Request $request, ApiPagination $pages): JsonResponse
    {
        return response()->json($pages->paginate($request, $this->query($request), fn ($time) => new TaskItemResource($time)));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(new TaskItemResource($this->query($request)->findOrFail($id)));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id): JsonResponse {
            $time = $this->query($request)->lockForUpdate()->findOrFail($id);
            if (! $this->collaboration->canEditTime($time, $request->user())) {
                return response()->json(['error' => 'Time log edit window has expired (1 day). Only an admin can edit past entries.'], 403);
            }
            User::whereKey($time->user_id)->lockForUpdate()->firstOrFail();
            $attributes = $request->validate([
                'work_date' => ['date_format:Y-m-d'], 'minutes' => ['integer', 'between:1,1440'],
                'is_billable' => ['boolean'], 'note' => ['nullable', 'string'],
            ]);
            if (array_key_exists('note', $attributes)) {
                $attributes['note'] ??= '';
            }
            $this->collaboration->validateWorkDate($time->task, $time->user_id, $attributes['work_date'] ?? $time->work_date->toDateString(),
                (int) ($attributes['minutes'] ?? $time->minutes), $time);
            $time->update($attributes);

            return response()->json(new TaskItemResource($time));
        });
    }

    public function destroy(Request $request, string $id): Response
    {
        return DB::transaction(function () use ($request, $id): Response {
            $time = $this->query($request)->lockForUpdate()->findOrFail($id);
            if (! $this->collaboration->canEditTime($time, $request->user())) {
                return response()->json(['error' => 'Time log delete window has expired (1 day). Only an admin can delete past entries.'], 403);
            }
            $time->delete();

            return response()->noContent();
        });
    }

    private function query(Request $request): Builder
    {
        $user = $request->user();
        abort_unless($user->firm_id || $user->is_superuser, 403);

        return TaskTimeLog::whereHas('task', fn (Builder $task) => $task->where('firm_id', $user->firm_id))
            ->when(! $user->isAdmin(), fn (Builder $query) => $query->where('user_id', $user->id))
            ->with(['user', 'task'])->orderByDesc('work_date')->orderByDesc('created_at');
    }
}
