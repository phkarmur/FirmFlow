<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TaskTypeTodoTemplate extends BaseModel
{
    protected $table = 'services_tasktypetodotemplate';

    protected $fillable = ['task_type_id', 'text', 'sort_order', 'is_mandatory'];

    protected function casts(): array
    {
        return ['is_mandatory' => 'boolean'];
    }

    public function taskType(): BelongsTo
    {
        return $this->belongsTo(TaskType::class);
    }
}
