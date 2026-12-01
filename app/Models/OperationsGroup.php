<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class OperationsGroup extends BaseModel
{
    protected $fillable = ['name', 'permissions'];

    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'operations_group_members', 'group_id');
    }
}
