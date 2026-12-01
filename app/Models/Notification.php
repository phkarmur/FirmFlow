<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Notification extends BaseModel
{
    protected $table = 'notifications_notification';

    protected $fillable = [
        'firm_id', 'user_id', 'kind', 'task_id', 'title', 'body', 'is_read',
        'read_at', 'channels_sent', 'link',
    ];

    protected $attributes = ['body' => '', 'channels_sent' => '{}'];

    protected function casts(): array
    {
        return [
            'is_read' => 'boolean',
            'read_at' => 'immutable_datetime',
            'channels_sent' => 'array',
        ];
    }

    public function firm(): BelongsTo
    {
        return $this->belongsTo(Firm::class, 'firm_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }
}
