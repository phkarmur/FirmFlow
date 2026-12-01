<?php

namespace App\Http\Resources;

use App\Helpers\FirmDate;
use App\Models\Task;
use App\Policies\TaskPolicy;
use App\Services\TaskVisibility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TaskResource extends JsonResource
{
    public function __construct(Task $resource, private readonly bool $detail = false)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $task = $this->resource;
        $base = $task->only(['id', 'task_number', 'title', 'status', 'priority', 'billing_state', 'version']) + [
            'client' => $task->client_id, 'client_name' => $task->client->name, 'client_pan' => $task->client->pan_masked,
            'task_type' => $task->task_type_id, 'task_type_name' => $task->task_type_name_snapshot,
            'fy' => $task->fy_id, 'fy_label' => $task->financialYear?->label ?? '',
            'period' => $task->period_id, 'period_label' => $task->period?->label ?? '',
            'assigned_user' => $task->assigned_user_id, 'assigned_user_name' => $task->assignedUser?->full_name ?? 'Unassigned',
            'leader_user' => $task->leader_user_id, 'leader_user_name' => $task->leaderUser?->full_name ?? '',
            'manager_user' => $task->manager_user_id, 'manager_user_name' => $task->managerUser?->full_name ?? '',
            'due_date' => $task->due_date->toDateString(), 'created_at' => $task->created_at->toISOString(),
        ];

        if (! $this->detail) {
            $today = FirmDate::today($task->firm->timezone)->toDateString();

            return $base + [
                'is_overdue' => in_array($task->status, TaskVisibility::ACTIVE, true) && $base['due_date'] < $today,
                'is_due_today' => in_array($task->status, TaskVisibility::PENDING, true) && $base['due_date'] === $today,
                'is_blocked' => (bool) $task->has_open_issue,
                'is_waiting_on_client' => (bool) $task->has_client_issue,
            ];
        }

        return $base + $task->only(['description', 'due_date_source', 'on_hold_reason']) + [
            'client_gstin' => $task->client->gstin,
            'start_date' => $task->start_date?->toDateString(), 'completed_at' => $task->completed_at?->toISOString(),
            'completed_by' => $task->completed_by_id, 'updated_at' => $task->updated_at->toISOString(),
            'milestones' => TaskItemResource::collection($task->milestoneProgress->sortBy('milestone.sort_order')->values()),
            'todos' => TaskItemResource::collection($task->todos), 'issues' => TaskItemResource::collection($task->issues),
            'comments' => TaskItemResource::collection($task->comments),
            'attachments' => TaskItemResource::collection($task->attachments->whereNull('deleted_at')->values()),
            'members' => $task->members->whereNull('removed_at')->map(fn ($member) => [
                'user' => $member->user_id, 'name' => $member->user->full_name, 'added_at' => $member->created_at->toISOString(),
            ])->values(),
            'time_logs' => TaskItemResource::collection($task->timeLogs),
            'assignment_logs' => TaskItemResource::collection($task->assignmentLogs), 'status_logs' => TaskItemResource::collection($task->statusLogs),
            'my_permissions' => app(TaskPolicy::class)->flags($task, $request->user()),
            'uses_assessment_year' => $task->taskType->uses_assessment_year,
            'ay_label' => $task->taskType->uses_assessment_year && $task->financialYear ? 'AY '.$task->financialYear->assessmentYearLabel() : '',
        ];
    }
}
