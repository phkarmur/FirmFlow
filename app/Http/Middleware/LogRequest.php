<?php

namespace App\Http\Middleware;

use App\Services\StructuredLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class LogRequest
{
    public function __construct(private readonly StructuredLog $log) {}

    public function handle(Request $request, Closure $next): Response
    {
        $id = substr((string) $request->header('X-Request-ID'), 0, 64);
        if ($id === '' || ! preg_match('/\A[a-zA-Z0-9_.:-]+\z/', $id)) {
            $id = (string) Str::uuid();
        }

        $request->attributes->set('request_id', $id);
        $started = hrtime(true);
        $response = $next($request);
        $response->headers->set('X-Request-ID', $id);
        $status = $response->getStatusCode();

        if (! $request->is('static/*', 'media/*', 'storage/*', 'favicon.ico')) {
            $this->log->event(
                'http.request',
                result: $status < 400 ? 'ok' : 'error',
                level: match (true) {
                    $status >= 500 => 'error',
                    $status >= 400 => 'warning',
                    default => 'info',
                },
                durationMs: round((hrtime(true) - $started) / 1e6, 2),
                detail: ['method' => $request->getMethod(), 'path' => $request->getPathInfo(), 'status_code' => $status],
                request: $request,
            );
        }

        return $response;
    }
}
