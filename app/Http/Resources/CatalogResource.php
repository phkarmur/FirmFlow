<?php

namespace App\Http\Resources;

use App\Models\ComplianceEvent;
use App\Models\Milestone;
use App\Models\PendingIssueLabel;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\TaskType;
use App\Models\TaskTypeTodoTemplate;
use App\Services\ComplianceCalendar;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CatalogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $item = $this->resource;
        if ($item instanceof ComplianceEvent) {
            return $item->only(['id', 'code', 'title', 'scope', 'description', 'due_day', 'due_months', 'warn_days', 'is_active', 'sort_order'])
                + app(ComplianceCalendar::class)->details($item);
        }

        $data = match ($item::class) {
            ServiceCategory::class => $item->only(['name', 'sort_order', 'is_active']) + [
                'services' => self::collection($item->services),
            ],
            Service::class => $item->only(['name', 'sort_order', 'is_active']) + [
                'category' => $item->category_id,
                'category_name' => $item->category->name,
                'task_types' => self::collection($item->taskTypes),
            ],
            TaskType::class => $item->only([
                'name', 'code', 'recurrence', 'default_priority', 'requires_fy', 'requires_period',
                'period_kind', 'is_billable_default', 'uses_assessment_year', 'allow_out_of_order_milestones', 'is_active',
            ]) + [
                'service' => $item->service_id,
                'service_name' => $item->service->name,
                'category_name' => $item->service->category->name,
                'default_due_rule' => (object) $item->default_due_rule,
                'milestones' => self::collection($item->milestones),
                'todo_templates' => self::collection($item->todoTemplates),
            ],
            TaskTypeTodoTemplate::class => $item->only(['text', 'sort_order', 'is_mandatory']) + ['task_type' => $item->task_type_id],
            Milestone::class => $item->only(['name', 'sort_order', 'is_terminal', 'can_be_completed_by', 'auto_resolve_issue_labels']) + ['task_type' => $item->task_type_id],
            PendingIssueLabel::class => $item->only(['name', 'is_client_side', 'blocks_completion', 'is_active']),
        };

        return ['id' => $item->id, ...$data, 'created_at' => $item->created_at->toISOString()];
    }
}
