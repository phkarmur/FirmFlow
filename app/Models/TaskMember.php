<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TaskMember extends BaseModel
{
    protected $table = 'tasks_taskmember';

    protected $fillable = [
        'task_id', 'user_id', 'added_by_id', 'removed_at',
    ];

    protected function casts(): array
    {
        return [
            'removed_at' => 'immutable_datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by_id');
    }
}
