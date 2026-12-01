<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TaskStatusLog extends BaseModel
{
    protected $table = 'tasks_taskstatuslog';

    protected $fillable = [
        'task_id', 'old_status', 'new_status', 'changed_by_id', 'changed_at', 'reason',
    ];

    protected $attributes = ['reason' => ''];

    protected function casts(): array
    {
        return [
            'changed_at' => 'immutable_datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_id');
    }
}
