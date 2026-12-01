<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TaskMilestoneProgress extends BaseModel
{
    protected $table = 'tasks_taskmilestoneprogress';

    protected $fillable = [
        'task_id', 'milestone_id', 'status', 'done_by_id', 'done_at', 'note',
    ];

    protected $attributes = ['note' => ''];

    protected function casts(): array
    {
        return [
            'done_at' => 'immutable_datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class, 'milestone_id');
    }

    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by_id');
    }
}
