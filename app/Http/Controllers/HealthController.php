<?php

namespace App\Http\Controllers;

use App\Services\StructuredLog;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Throwable;

final class HealthController
{
    public function __invoke(StructuredLog $log): JsonResponse
    {
        // Keep the health probe independent of the database-backed application cache.
        $payload = Cache::store('array')->remember('firmflow.health', 60, function () use ($log): array {
            $checks = [
                'database' => $this->check('database', fn () => DB::selectOne('select 1 as probe')),
                'storage' => $this->check('storage', fn () => $this->verifyDisk('public')),
                'private_storage' => $this->check('private_storage', fn () => $this->verifyDisk('local')),
            ];
            $healthy = ! array_any($checks, fn (string $check) => $check !== 'ok');
            $requireRedis = config('firmflow.health.require_redis');

            $checks['redis'] = $requireRedis || config('firmflow.health.check_redis')
                ? $this->check('redis', fn () => Redis::connection()->ping())
                : 'not used';

            if ($checks['redis'] !== 'ok' && $checks['redis'] !== 'not used') {
                if ($requireRedis) {
                    $healthy = false;
                } else {
                    $checks['redis_warning'] = true;
                }
            }

            $checks['smtp'] = $this->check('smtp', function (): string {
                if (config('mail.default') !== 'smtp') {
                    return 'ok (dev backend)';
                }

                $transport = Mail::mailer()->getSymfonyTransport();
                if (! $transport instanceof SmtpTransport) {
                    throw new RuntimeException('SMTP transport is unavailable.');
                }

                $transport->start();
                $transport->stop();

                return 'ok';
            });

            if (! str_starts_with($checks['smtp'], 'ok')) {
                $checks['smtp_warning'] = true;
            }

            $log->event('healthz', 'System', result: $healthy ? 'ok' : 'error', level: $healthy ? 'info' : 'error', detail: $checks);

            return ['status' => $healthy ? 'healthy' : 'unhealthy', 'checks' => $checks, 'timestamp' => microtime(true)];
        });

        return response()->json($payload, $payload['status'] === 'healthy' ? 200 : 503);
    }

    private function check(string $component, Closure $probe): string
    {
        try {
            $result = $probe();
            if ($result === false) {
                return 'fail';
            }

            return is_string($result) && $component === 'smtp' ? $result : 'ok';
        } catch (Throwable $error) {
            report($error);

            return config('app.debug') ? 'error: '.$error->getMessage() : 'error (see server log)';
        }
    }

    private function verifyDisk(string $name): bool
    {
        $disk = Storage::disk($name);
        $path = 'healthz-'.Str::uuid().'.txt';

        return $disk->put($path, 'ok') && $disk->delete($path);
    }
}
