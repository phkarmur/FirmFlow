<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Service extends BaseModel
{
    protected $table = 'services_service';

    protected $fillable = ['category_id', 'name', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class);
    }

    public function taskTypes(): HasMany
    {
        return $this->hasMany(TaskType::class)->chaperone('service')->orderBy('name');
    }
}
