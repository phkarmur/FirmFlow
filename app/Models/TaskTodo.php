<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TaskTodo extends BaseModel
{
    protected $table = 'tasks_tasktodo';

    protected $fillable = [
        'task_id', 'text', 'is_done', 'done_by_id', 'done_at', 'sort_order', 'is_mandatory',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'is_done' => 'boolean',
            'done_at' => 'immutable_datetime',
            'is_mandatory' => 'boolean',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by_id');
    }
}
