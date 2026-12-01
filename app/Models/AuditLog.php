<?php

namespace App\Models;

use LogicException;

final class AuditLog extends BaseModel
{
    public const UPDATED_AT = null;

    protected $table = 'common_auditlog';

    protected $fillable = [
        'firm_id', 'actor_user_id', 'actor_type', 'action', 'entity_type', 'entity_id',
        'old_value', 'new_value', 'ip', 'user_agent', 'created_at',
    ];

    protected $attributes = ['actor_type' => 'user', 'user_agent' => ''];

    protected function casts(): array
    {
        return [
            'old_value' => 'array',
            'new_value' => 'array',
        ];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('An audit entry cannot be modified.'));
        self::deleting(fn () => throw new LogicException('An audit entry cannot be deleted.'));
    }
}
