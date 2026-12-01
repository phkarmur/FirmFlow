<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ClientContactResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(['id', 'name', 'role', 'email', 'phone', 'is_primary', 'receives_task_emails']) + [
            'client' => $this->client_id,
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
