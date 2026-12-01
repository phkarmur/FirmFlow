<?php

namespace App\Http\Controllers\Auth;

use App\Http\Resources\FirmResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AccountPasswords;
use App\Services\AccountSessions;
use App\Services\AuditTrail;
use App\Services\AuthThrottle;
use App\Services\StructuredLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

final class SessionController
{
    public function __construct(
        private readonly AccountPasswords $passwords,
        private readonly AccountSessions $sessions,
        private readonly AuthThrottle $throttle,
        private readonly AuditTrail $audit,
        private readonly StructuredLog $log,
    ) {}

    public function login(Request $request): Response
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:4096'],
        ]);
        if ($validator->fails()) {
            return $this->failure($request, $validator->errors()->toArray());
        }

        $email = mb_strtolower(trim($validator->validated()['email']));
        $password = $validator->validated()['password'];
        $ip = $request->ip() ?? '';

        if ($why = $this->throttle->lockReason($email, $ip)) {
            $minutes = config('firmflow.auth.lockout_minutes');
            $this->log->event('auth.login', 'User', result: 'locked', level: 'warning', detail: ['locked_by' => $why, 'ip' => $ip]);

            return $this->failure($request, [
                'error' => "Too many failed sign-in attempts. Wait {$minutes} minutes and try again, or use \"Forgot password\".",
                'code' => 'locked',
            ], 429);
        }

        $user = User::withEmail($email)->first();
        if (! $this->passwords->matches($password, $user?->password)) {
            $this->throttle->recordFailure($email, $ip);
            $this->log->event('auth.login', 'User', result: 'error', level: 'warning', detail: ['ip' => $ip]);

            return $this->failure($request, ['error' => 'Invalid email or password.']);
        }

        if (! $user->is_active) {
            return $this->failure($request, ['error' => 'This account has been deactivated. Please contact your firm admin.'], 403);
        }

        $matchedHash = $user->password;
        $user->last_login = now();
        if ($this->passwords->needsRehash($matchedHash)) {
            $user->password = $this->passwords->make($password);
        }

        // A concurrent password reset or deactivation invalidates this sign-in attempt.
        $updated = User::whereKey($user->id)->where('password', $matchedHash)->where('is_active', true)
            ->update(['last_login' => $user->last_login, 'password' => $user->password]);
        if (! $updated && ! User::whereKey($user->id)->where('password', $matchedHash)->where('is_active', true)->exists()) {
            return $this->failure($request, ['error' => 'Invalid email or password.']);
        }

        Auth::login($user);
        $request->session()->regenerateToken();
        $request->session()->put('signed_in_at', now()->timestamp);
        $this->sessions->rememberPassword($request, $user);
        $this->throttle->clearFailures($email);
        $this->log->event('auth.login', 'User', $user->id, detail: ['ip' => $ip, 'must_change_password' => $user->must_change_password]);

        if (! $request->is('api/*')) {
            return redirect()->intended(route($user->must_change_password ? 'auth.change.form' : 'dashboard.index'));
        }

        return $this->withCsrfCookie([
            'message' => 'Login successful',
            'user' => new UserResource($user),
        ], $request);
    }

    public function current(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->withCsrfCookie([
            'user' => new UserResource($user),
            'firm' => $user->firm ? new FirmResource($user->firm) : null,
        ], $request);
    }

    public function logout(Request $request): Response
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $request->is('api/*')
            ? response()->json(['message' => 'Logged out successfully.'])
            : redirect()->route('login');
    }

    public function logoutOthers(Request $request): JsonResponse
    {
        $user = $request->user();
        $ended = DB::transaction(function () use ($request, $user): int {
            $ended = $this->sessions->revokeOthers($user, $request->session()->getId());
            if ($user->firm_id) {
                $this->audit->record($user->firm_id, 'auth.logout_others', 'User', $user->id, newValue: ['sessions' => $ended], request: $request);
            }

            return $ended;
        });

        return response()->json(['message' => "Signed out on {$ended} other device(s).", 'sessions_ended' => $ended]);
    }

    private function withCsrfCookie(array $data, Request $request): JsonResponse
    {
        $token = $request->session()->token();

        return response()->json([...$data, 'csrf_token' => $token])
            ->cookie('csrftoken', $token, config('session.lifetime'), '/', null, config('session.secure'), false, false, 'lax');
    }

    private function failure(Request $request, array $errors, int $status = 400): JsonResponse|RedirectResponse
    {
        return $request->is('api/*')
            ? response()->json($errors, $status)
            : back()->withErrors($errors)->withInput($request->only('email'));
    }
}
