<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Milestone extends BaseModel
{
    public const ROLES = ['assigned', 'leader', 'manager', 'member'];

    protected $table = 'services_milestone';

    protected $fillable = [
        'task_type_id', 'name', 'sort_order', 'is_terminal', 'can_be_completed_by', 'auto_resolve_issue_labels',
    ];

    protected $attributes = ['can_be_completed_by' => '[]', 'auto_resolve_issue_labels' => '[]'];

    protected function casts(): array
    {
        return ['is_terminal' => 'boolean', 'can_be_completed_by' => 'array', 'auto_resolve_issue_labels' => 'array'];
    }

    public function taskType(): BelongsTo
    {
        return $this->belongsTo(TaskType::class);
    }
}
