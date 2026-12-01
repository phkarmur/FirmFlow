<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PersonalTodo extends BaseModel
{
    protected $table = 'tasks_personaltodo';

    protected $fillable = [
        'user_id', 'text', 'is_done', 'due_date',
    ];

    protected function casts(): array
    {
        return [
            'is_done' => 'boolean',
            'due_date' => DateOnly::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
