<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TaskTimeLog extends BaseModel
{
    protected $table = 'tasks_tasktimelog';

    protected $fillable = [
        'task_id', 'user_id', 'work_date', 'minutes', 'is_billable', 'note',
    ];

    protected $attributes = ['note' => ''];

    protected function casts(): array
    {
        return [
            'work_date' => DateOnly::class,
            'is_billable' => 'boolean',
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
