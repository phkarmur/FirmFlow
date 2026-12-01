<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PeriodResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(['id', 'kind', 'label', 'sequence']) + [
            'fy' => $this->fy_id,
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date->toDateString(),
        ];
    }
}
