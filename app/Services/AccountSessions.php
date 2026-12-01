<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AccountSessions
{
    public function __construct(private readonly AccountPasswords $passwords) {}

    public function rememberPassword(Request $request, User $user): void
    {
        $request->session()->put('account_password', $this->passwords->sessionFingerprint($user));
    }

    public function revokeOthers(User $user, ?string $currentSession = null): int
    {
        $connection = DB::connection(config('session.connection'));

        return $connection->table(config('session.table'))->where('user_id', $user->id)
            ->where('last_activity', '>', now()->subMinutes(config('session.lifetime'))->timestamp)
            ->when($currentSession, fn ($sessions) => $sessions->where('id', '<>', $currentSession))
            ->delete();
    }
}
