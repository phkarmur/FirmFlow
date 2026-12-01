<?php

namespace App\Http\Resources;

use App\Policies\TaskPolicy;
use App\Services\TaskVisibility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $item = $this->resource;
        $actor = $request->user();
        $task = $item->task;
        $policy = app(TaskPolicy::class);
        $viewable = $task
            ? ($policy->admin($task, $actor) || ($task->status !== 'deleted' &&
                ($policy->roles($task, $actor) !== [] || ($task->firm->allow_pickup && $task->assigned_user_id === null && in_array($task->status, TaskVisibility::ACTIVE, true)))))
            : (bool) $item->link;

        return $item->only(['id', 'kind', 'title', 'body', 'link', 'is_read']) + [
            'task' => $item->task_id, 'task_number' => $task?->task_number ?? '',
            'can_open' => $viewable, 'read_at' => $item->read_at?->toISOString(), 'created_at' => $item->created_at->toISOString(),
        ];
    }
}
