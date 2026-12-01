<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class StickyNote extends BaseModel
{
    protected $table = 'tasks_stickynote';

    protected $fillable = [
        'user_id', 'title', 'content', 'color',
    ];

    protected $attributes = ['content' => ''];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
