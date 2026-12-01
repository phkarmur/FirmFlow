<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TaskAttachment extends BaseModel
{
    protected $table = 'tasks_taskattachment';

    protected $fillable = [
        'task_id', 'uploaded_by_id', 'file_name', 'file', 'mime', 'size_bytes', 'storage_key',
        'sha256', 'is_client_visible', 'deleted_at',
    ];

    protected function casts(): array
    {
        return [
            'is_client_visible' => 'boolean',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_id');
    }
}
