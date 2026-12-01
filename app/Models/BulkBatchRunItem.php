<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class BulkBatchRunItem extends BaseModel
{
    protected $table = 'bulk_bulkbatchrunitem';

    protected $fillable = [
        'run_id', 'client_id', 'task_id', 'outcome', 'message',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(BulkBatchRun::class, 'run_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }
}
