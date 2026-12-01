<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'full_name' => $this->full_name,
            'phone' => $this->phone,
            'designation' => $this->designation,
            'system_role' => $this->system_role->value,
            'is_active' => $this->is_active,
            'hourly_cost' => $this->hourly_cost,
            'joined_on' => $this->joined_on?->toDateString(),
            'left_on' => $this->left_on?->toDateString(),
            'created_at' => $this->created_at->toISOString(),
            'branches' => $this->branches->map(fn ($branch) => [
                'id' => $branch->id,
                'name' => $branch->name,
                'code' => $branch->code,
                'is_default' => $branch->pivot->is_default,
            ])->all(),
            'can_create_tasks' => $this->can_create_tasks,
            'effective_can_create_tasks' => $this->resource->mayCreateTasks(),
            'must_change_password' => $this->must_change_password,
        ];
    }
}
