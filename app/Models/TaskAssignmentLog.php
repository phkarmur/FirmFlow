<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TaskAssignmentLog extends BaseModel
{
    protected $table = 'tasks_taskassignmentlog';

    protected $fillable = [
        'task_id', 'field', 'old_user_id', 'new_user_id', 'changed_by_id', 'changed_at', 'reason',
        'trigger',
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

    public function oldUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'old_user_id');
    }

    public function newUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'new_user_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_id');
    }
}
