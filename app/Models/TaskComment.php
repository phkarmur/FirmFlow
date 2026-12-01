<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TaskComment extends BaseModel
{
    protected $table = 'tasks_taskcomment';

    protected $fillable = [
        'task_id', 'user_id', 'body', 'mentions', 'edited_at', 'is_internal',
    ];

    protected $attributes = ['mentions' => '[]'];

    protected function casts(): array
    {
        return [
            'mentions' => 'array',
            'edited_at' => 'immutable_datetime',
            'is_internal' => 'boolean',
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
}
