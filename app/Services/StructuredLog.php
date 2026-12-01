<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class StructuredLog
{
    public function event(
        string $action,
        string $entityType = '',
        string|int $entityId = '',
        string $result = 'ok',
        string $level = 'info',
        ?float $durationMs = null,
        array $detail = [],
        ?Request $request = null,
    ): void {
        $request ??= request();

        Log::channel('firmflow')->log($level, json_encode([
            'ts' => now()->toISOString(),
            'level' => strtoupper($level),
            'request_id' => $request->attributes->get('request_id'),
            'actor_user_id' => $request->user()?->getAuthIdentifier(),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => (string) $entityId,
            'result' => $result,
            'duration_ms' => $durationMs,
            'detail' => (object) $detail,
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
