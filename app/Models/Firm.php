<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class Firm extends BaseModel
{
    protected $table = 'accounts_firm';

    protected $fillable = [
        'name', 'legal_name', 'logo', 'fy_start_month', 'timezone', 'date_format',
        'long_due_days', 'staff_can_create_task', 'staff_can_complete', 'allow_pickup', 'max_upload_mb',
    ];

    protected function casts(): array
    {
        return [
            'staff_can_create_task' => 'boolean',
            'staff_can_complete' => 'boolean',
            'allow_pickup' => 'boolean',
        ];
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function hasTasks(): bool
    {
        return Schema::hasTable('tasks_task') && DB::table('tasks_task')->where('firm_id', $this->id)->exists();
    }
}
