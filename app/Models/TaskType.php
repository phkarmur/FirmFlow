<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class TaskType extends BaseModel
{
    public const RECURRENCES = ['none', 'monthly', 'quarterly', 'half_yearly', 'yearly', 'custom'];

    public const PERIOD_KINDS = ['none', 'month', 'quarter', 'half', 'year'];

    protected $table = 'services_tasktype';

    protected $fillable = [
        'service_id', 'name', 'code', 'default_due_rule', 'recurrence', 'default_priority', 'requires_fy',
        'requires_period', 'period_kind', 'is_billable_default', 'uses_assessment_year',
        'allow_out_of_order_milestones', 'is_active',
    ];

    protected $attributes = ['default_due_rule' => '{}'];

    protected function casts(): array
    {
        return [
            'default_due_rule' => 'array',
            'requires_fy' => 'boolean',
            'requires_period' => 'boolean',
            'is_billable_default' => 'boolean',
            'uses_assessment_year' => 'boolean',
            'allow_out_of_order_milestones' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class)->orderBy('sort_order')->orderBy('id');
    }

    public function todoTemplates(): HasMany
    {
        return $this->hasMany(TaskTypeTodoTemplate::class)->orderBy('sort_order')->orderBy('id');
    }
}
