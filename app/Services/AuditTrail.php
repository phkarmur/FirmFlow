<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Http\Request;

final class AuditTrail
{
    public function record(
        string $firmId,
        string $action,
        string $entityType,
        string|int $entityId,
        ?string $actorId = null,
        string $actorType = 'user',
        ?array $oldValue = null,
        ?array $newValue = null,
        ?Request $request = null,
    ): AuditLog {
        $ip = $request?->ip();

        return AuditLog::create([
            'firm_id' => $firmId,
            'actor_user_id' => $actorId ?? $request?->user()?->getAuthIdentifier(),
            'actor_type' => $actorType,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => (string) $entityId,
            'old_value' => $oldValue,
            'new_value' => $newValue,
            'ip' => filter_var($ip, FILTER_VALIDATE_IP) ? inet_ntop(inet_pton($ip)) : null,
            'user_agent' => mb_substr($request?->userAgent() ?? '', 0, 500),
        ]);
    }
}
