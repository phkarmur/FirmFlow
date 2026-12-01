<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AuthThrottle
{
    public function lockReason(string $email, string $ip): ?string
    {
        $failures = DB::table('accounts_auththrottle')->where('kind', 'login_fail')
            ->where('created_at', '>=', now()->subMinutes(config('firmflow.auth.lockout_minutes')));

        if ((clone $failures)->where('key', $email)->count() >= config('firmflow.auth.max_failures')) {
            return 'email';
        }

        return $ip !== '' && $failures->where('ip', $ip)->count() >= config('firmflow.auth.max_failures_per_ip')
            ? 'ip'
            : null;
    }

    public function recordFailure(string $email, string $ip): void
    {
        $this->record('login_fail', $email, $ip);
    }

    public function allowReset(string $email, string $ip): bool
    {
        $count = $this->query('reset_request', $email)->where('created_at', '>=', now()->subHour())->count();
        if ($count >= config('firmflow.auth.reset_requests_per_hour')) {
            return false;
        }

        $this->record('reset_request', $email, $ip);

        return true;
    }

    public function clearFailures(string $email): int
    {
        return $this->query('login_fail', mb_strtolower($email))->delete();
    }

    private function query(string $kind, string $email): Builder
    {
        return DB::table('accounts_auththrottle')->where('kind', $kind)->where('key', $email);
    }

    private function record(string $kind, string $email, string $ip): void
    {
        DB::table('accounts_auththrottle')->where('created_at', '<', now()->subDay())->delete();
        DB::table('accounts_auththrottle')->insert([
            'kind' => $kind,
            'key' => $email,
            'ip' => $ip,
            'created_at' => now(),
        ]);
    }
}
