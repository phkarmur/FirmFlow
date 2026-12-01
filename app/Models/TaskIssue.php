<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TaskIssue extends BaseModel
{
    protected $table = 'tasks_taskissue';

    protected $fillable = [
        'task_id', 'label_id', 'detail', 'raised_by_id', 'raised_at', 'due_date', 'status',
        'resolved_by_id', 'resolved_at', 'resolution_note',
    ];

    protected $attributes = ['detail' => '', 'resolution_note' => ''];

    protected function casts(): array
    {
        return [
            'raised_at' => 'immutable_datetime',
            'due_date' => DateOnly::class,
            'resolved_at' => 'immutable_datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function label(): BelongsTo
    {
        return $this->belongsTo(PendingIssueLabel::class, 'label_id');
    }

    public function raisedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_by_id');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_id');
    }
}
