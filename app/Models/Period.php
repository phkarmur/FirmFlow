<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Period extends BaseModel
{
    public const KINDS = ['month', 'quarter', 'half', 'year'];

    protected $table = 'periods_period';

    protected $fillable = ['fy_id', 'kind', 'label', 'start_date', 'end_date', 'sequence'];

    protected function casts(): array
    {
        return ['start_date' => DateOnly::class, 'end_date' => DateOnly::class];
    }

    public function financialYear(): BelongsTo
    {
        return $this->belongsTo(FinancialYear::class, 'fy_id');
    }
}
