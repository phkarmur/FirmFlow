<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

abstract class BaseModel extends Model
{
    use HasUuids;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }
}
