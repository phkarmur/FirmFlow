<?php

namespace App\Http\Resources;

use App\Models\TaskAssignmentLog;
use App\Models\TaskAttachment;
use App\Models\TaskComment;
use App\Models\TaskIssue;
use App\Models\TaskMilestoneProgress;
use App\Models\TaskStatusLog;
use App\Models\TaskTimeLog;
use App\Models\TaskTodo;
use App\Services\TaskCollaboration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TaskItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $row = $this->resource;

        return ['id' => $row->id] + match ($row::class) {
            TaskMilestoneProgress::class => $row->only(['status', 'note']) + [
                'milestone' => $row->milestone_id, 'milestone_name' => $row->milestone->name,
                'milestone_sort_order' => $row->milestone->sort_order, 'is_terminal' => $row->milestone->is_terminal,
                'done_by' => $row->done_by_id, 'done_by_name' => $row->doneBy?->full_name ?? '', 'done_at' => $row->done_at?->toISOString(),
            ],
            TaskTodo::class => $row->only(['text', 'is_done', 'sort_order', 'is_mandatory', 'source']) + [
                'task' => $row->task_id, 'done_by' => $row->done_by_id,
                'done_by_name' => $row->doneBy?->full_name ?? '', 'done_at' => $row->done_at?->toISOString(),
            ],
            TaskIssue::class => $row->only(['detail', 'status', 'resolution_note']) + [
                'task' => $row->task_id, 'label' => $row->label_id, 'label_name' => $row->label->name,
                'is_client_side' => $row->label->is_client_side, 'blocks_completion' => $row->label->blocks_completion,
                'raised_by' => $row->raised_by_id, 'raised_by_name' => $row->raisedBy?->full_name ?? '', 'raised_at' => $row->raised_at->toISOString(),
                'due_date' => $row->due_date?->toDateString(), 'resolved_by' => $row->resolved_by_id,
                'resolved_by_name' => $row->resolvedBy?->full_name ?? '', 'resolved_at' => $row->resolved_at?->toISOString(),
            ],
            TaskComment::class => $row->only(['body', 'mentions', 'is_internal']) + [
                'task' => $row->task_id, 'user' => $row->user_id, 'user_name' => $row->user?->full_name ?? '',
                'created_at' => $row->created_at->toISOString(), 'edited_at' => $row->edited_at?->toISOString(),
            ],
            TaskAttachment::class => $row->only(['file_name', 'mime', 'size_bytes', 'sha256', 'is_client_visible']) + [
                'task' => $row->task_id, 'uploaded_by' => $row->uploaded_by_id, 'uploaded_by_name' => $row->uploadedBy?->full_name ?? '',
                'created_at' => $row->created_at->toISOString(), 'download_url' => "/api/v1/tasks/{$row->task_id}/attachments/{$row->id}/download/",
            ],
            TaskTimeLog::class => $row->only(['minutes', 'is_billable', 'note']) + [
                'task' => $row->task_id, 'user' => $row->user_id, 'user_name' => $row->user?->full_name ?? '',
                'work_date' => $row->work_date->toDateString(), 'created_at' => $row->created_at->toISOString(),
                'can_edit' => $request->user() && app(TaskCollaboration::class)->canEditTime($row, $request->user()),
            ],
            TaskAssignmentLog::class => $row->only(['field', 'reason', 'trigger']) + [
                'old_user_name' => $row->oldUser?->full_name ?? 'Unassigned', 'new_user_name' => $row->newUser?->full_name ?? 'Unassigned',
                'changed_by_name' => $row->changedBy?->full_name ?? 'System', 'changed_at' => $row->changed_at->toISOString(),
            ],
            TaskStatusLog::class => $row->only(['old_status', 'new_status', 'reason']) + [
                'changed_by_name' => $row->changedBy?->full_name ?? 'System', 'changed_at' => $row->changed_at->toISOString(),
            ],
        };
    }
}
