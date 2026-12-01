<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class OperationsJobSchedule extends Model
{
    protected $primaryKey = 'job';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['job', 'is_enabled', 'type', 'timezone', 'settings', 'last_dispatched_at'];

    protected function casts(): array
    {
        return ['is_enabled' => 'bool', 'settings' => 'array', 'last_dispatched_at' => 'immutable_datetime'];
    }
}
