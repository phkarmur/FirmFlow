<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class BulkBatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $row = $this->resource;

        return $row->only(['id', 'name', 'client_selection', 'is_active']) + [
            'task_type' => $row->task_type_id, 'task_type_name' => $row->taskType->name, 'period_kind' => $row->taskType->period_kind,
            'default_assigned_user' => $row->default_assigned_user_id, 'default_leader_user' => $row->default_leader_user_id,
            'default_manager_user' => $row->default_manager_user_id, 'schedule' => (object) $row->schedule,
            'last_runs' => $row->recentRuns()->with(['period', 'runBy'])->get()->map(fn ($run) => new BulkRunResource($run, false)),
            'next_run_date' => $row->nextRunDate(), 'created_at' => $row->created_at->toISOString(),
        ];
    }
}
