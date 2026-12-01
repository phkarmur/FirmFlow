<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ComplianceEvent extends BaseModel
{
    protected $table = 'services_complianceevent';

    protected $fillable = ['firm_id', 'code', 'title', 'scope', 'description', 'due_day', 'due_months', 'warn_days', 'is_active', 'sort_order'];

    protected $attributes = ['due_months' => '[]'];

    protected function casts(): array
    {
        return ['due_months' => 'array', 'is_active' => 'boolean'];
    }

    public function firm(): BelongsTo
    {
        return $this->belongsTo(Firm::class);
    }
}
