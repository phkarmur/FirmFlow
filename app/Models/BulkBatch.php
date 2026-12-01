<?php

namespace App\Models;

use App\Helpers\FirmDate;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class BulkBatch extends BaseModel
{
    protected $table = 'bulk_bulkbatch';

    protected $fillable = [
        'firm_id', 'branch_id', 'name', 'task_type_id', 'client_selection', 'default_assigned_user_id', 'default_leader_user_id',
        'default_manager_user_id', 'schedule', 'is_active', 'created_by_id',
    ];

    protected $attributes = ['schedule' => '{}'];

    protected function casts(): array
    {
        return [
            'schedule' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function firm(): BelongsTo
    {
        return $this->belongsTo(Firm::class, 'firm_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function taskType(): BelongsTo
    {
        return $this->belongsTo(TaskType::class, 'task_type_id');
    }

    public function defaultAssignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'default_assigned_user_id');
    }

    public function defaultLeaderUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'default_leader_user_id');
    }

    public function defaultManagerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'default_manager_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(BulkBatchRun::class, 'batch_id')->orderByDesc('run_at');
    }

    public function recentRuns(): HasMany
    {
        return $this->runs()->where('status', '<>', 'preview')->limit(5);
    }

    public function nextRunDate(): ?string
    {
        $day = (int) ($this->schedule['day_of_month'] ?? 0);
        if (! $this->is_active || $day < 1) {
            return null;
        }
        $months = $this->schedule['months'] ?? [];
        $today = FirmDate::today($this->firm->timezone);
        for ($i = 0; $i <= 12; $i++) {
            $month = $today->startOfMonth()->addMonths($i);
            $candidate = $month->setDay(min($day, $month->daysInMonth));
            if ($candidate >= $today && (! $months || in_array($month->month, $months))) {
                return $candidate->toDateString();
            }
        }

        return null;
    }
}
