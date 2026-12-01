<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class BulkBatchRun extends BaseModel
{
    protected $table = 'bulk_bulkbatchrun';

    protected $fillable = [
        'batch_id', 'fy_id', 'period_id', 'run_at', 'run_by_id', 'status', 'created_count',
        'skipped_count', 'error_count',
    ];

    protected function casts(): array
    {
        return [
            'run_at' => 'immutable_datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(BulkBatch::class, 'batch_id');
    }

    public function financialYear(): BelongsTo
    {
        return $this->belongsTo(FinancialYear::class, 'fy_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class, 'period_id');
    }

    public function runBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'run_by_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(BulkBatchRunItem::class, 'run_id');
    }
}
