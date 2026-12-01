<?php

namespace App\Models;

final class PendingIssueLabel extends BaseModel
{
    protected $table = 'services_pendingissuelabel';

    protected $fillable = ['firm_id', 'name', 'is_client_side', 'blocks_completion', 'is_active'];

    protected function casts(): array
    {
        return ['is_client_side' => 'boolean', 'blocks_completion' => 'boolean', 'is_active' => 'boolean'];
    }
}
