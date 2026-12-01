<?php

namespace App\Http\Middleware;

use App\Services\AccountPasswords;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class EnforceAccountSession
{
    public function __construct(private readonly AccountPasswords $passwords) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if (! $user->is_active
            || ! $this->passwords->verifySession($user, $request->session()->get('account_password'))
            || (int) $request->session()->get('signed_in_at') + config('firmflow.auth.session_hours') * 3600 <= now()->timestamp) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $next($request);
        }

        if (! $user->must_change_password || $request->routeIs(
            'api.auth.me', 'api.auth.login', 'api.auth.logout', 'api.auth.change',
            'auth.change.form', 'auth.change', 'auth.logout',
        )) {
            return $next($request);
        }

        return $request->is('api/*')
            ? response()->json(['error' => 'You must set a new password first.', 'code' => 'password_change_required'], 403)
            : redirect()->route('auth.change.form');
    }
}
