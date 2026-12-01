<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\Pivot;

final class UserBranch extends Pivot
{
    use HasUuids;

    protected $table = 'accounts_userbranch';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }
}
