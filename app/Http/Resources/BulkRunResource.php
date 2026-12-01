<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class BulkRunResource extends JsonResource
{
    public function __construct(mixed $resource, private readonly bool $detail = true)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $row = $this->resource;
        $base = $row->only(['id', 'status', 'created_count', 'skipped_count', 'error_count']) + [
            'period' => $row->period_id, 'period_label' => $row->period->label, 'run_at' => $row->run_at->toISOString(),
        ];
        if (! $this->detail) {
            return $base + ['run_by_name' => $row->runBy?->full_name ?? 'System'];
        }

        return $base + [
            'batch' => $row->batch_id, 'batch_name' => $row->batch->name, 'fy' => $row->fy_id,
            'items' => $row->items()->with(['client', 'task'])->get()->sortBy('client.name')->values()->map(fn ($item) => [
                ...$item->only(['id', 'outcome', 'message']), 'client' => $item->client_id, 'client_name' => $item->client->name,
                'task' => $item->task_id, 'task_number' => $item->task?->task_number ?? '',
            ]),
        ];
    }
}
