<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

final class ServiceCategory extends BaseModel
{
    protected $table = 'services_servicecategory';

    protected $fillable = ['firm_id', 'name', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class, 'category_id')->chaperone('category')->orderBy('sort_order')->orderBy('name');
    }
}
