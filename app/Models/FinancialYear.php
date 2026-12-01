<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class FinancialYear extends BaseModel
{
    protected $table = 'periods_financialyear';

    protected $fillable = ['firm_id', 'label', 'start_date', 'end_date'];

    protected function casts(): array
    {
        return ['start_date' => DateOnly::class, 'end_date' => DateOnly::class];
    }

    public function periods(): HasMany
    {
        return $this->hasMany(Period::class, 'fy_id')->orderBy('start_date')->orderBy('sequence')->orderBy('id');
    }

    public function firm(): BelongsTo
    {
        return $this->belongsTo(Firm::class);
    }

    public function assessmentYearLabel(): string
    {
        return sprintf('%d-%02d', $this->start_date->year + 1, ($this->end_date->year + 1) % 100);
    }
}
