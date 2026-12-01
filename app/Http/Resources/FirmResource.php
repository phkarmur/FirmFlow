<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class FirmResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $logo = $this->logo ? '/media/'.$this->logo : null;

        return [
            ...$this->resource->only([
                'id', 'name', 'legal_name', 'fy_start_month', 'timezone', 'date_format',
                'long_due_days', 'staff_can_create_task', 'staff_can_complete', 'allow_pickup', 'max_upload_mb',
            ]),
            'logo' => $logo,
            'logo_url' => $logo,
            'has_tasks' => $this->resource->hasTasks(),
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
