<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Task extends BaseModel
{
    protected $table = 'tasks_task';

    protected $fillable = [
        'firm_id', 'branch_id', 'task_number', 'client_id', 'task_type_id', 'task_type_name_snapshot', 'fy_id',
        'period_id', 'title', 'description', 'status', 'priority', 'due_date', 'due_date_source',
        'start_date', 'completed_at', 'completed_by_id', 'assigned_user_id', 'leader_user_id', 'manager_user_id', 'billing_state',
        'on_hold_reason', 'created_by_id', 'deleted_at', 'deleted_by_id', 'delete_reason', 'source', 'bulk_batch_run_id',
        'custom_fields', 'version',
    ];

    protected $attributes = ['description' => '', 'on_hold_reason' => '', 'delete_reason' => '', 'custom_fields' => '{}'];

    protected function casts(): array
    {
        return [
            'due_date' => DateOnly::class,
            'start_date' => DateOnly::class,
            'completed_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
            'custom_fields' => 'array',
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

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function taskType(): BelongsTo
    {
        return $this->belongsTo(TaskType::class, 'task_type_id');
    }

    public function financialYear(): BelongsTo
    {
        return $this->belongsTo(FinancialYear::class, 'fy_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class, 'period_id');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_id');
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function leaderUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_user_id');
    }

    public function managerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(TaskMember::class);
    }

    public function milestoneProgress(): HasMany
    {
        return $this->hasMany(TaskMilestoneProgress::class);
    }

    public function todos(): HasMany
    {
        return $this->hasMany(TaskTodo::class)->orderBy('sort_order')->orderBy('id');
    }

    public function issues(): HasMany
    {
        return $this->hasMany(TaskIssue::class)->orderByDesc('raised_at');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->orderBy('created_at');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class)->orderByDesc('created_at');
    }

    public function timeLogs(): HasMany
    {
        return $this->hasMany(TaskTimeLog::class)->orderByDesc('work_date')->orderByDesc('created_at');
    }

    public function assignmentLogs(): HasMany
    {
        return $this->hasMany(TaskAssignmentLog::class)->orderByDesc('changed_at');
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(TaskStatusLog::class)->orderByDesc('changed_at');
    }
}
