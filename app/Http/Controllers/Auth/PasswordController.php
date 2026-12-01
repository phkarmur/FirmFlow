<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use App\Services\AccountPasswords;
use App\Services\AccountSessions;
use App\Services\AuditTrail;
use App\Services\AuthThrottle;
use App\Services\StructuredLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class PasswordController
{
    private const RESET_NOTICE = 'If this e-mail has an active account, a reset link has been sent. Check your inbox (and spam folder).';

    private const INVALID_LINK = 'This reset link is not valid or has expired. Ask for a new link.';

    public function __construct(
        private readonly AccountPasswords $passwords,
        private readonly AccountSessions $sessions,
        private readonly AuthThrottle $throttle,
        private readonly AuditTrail $audit,
        private readonly StructuredLog $log,
    ) {}

    public function change(Request $request): Response
    {
        $sessionUser = $request->user();
        $current = $this->value($request, 'current_password');
        $new = $this->value($request, 'new_password');
        if ($request->routeIs('profile.password') && $new !== $this->value($request, 'password_confirmation')) {
            return redirect()->route('profile')->withErrors(['new_password' => 'The new passwords do not match.']);
        }

        $errors = DB::transaction(function () use ($sessionUser, $current, $new, $request): array {
            $user = User::whereKey($sessionUser->id)->lockForUpdate()->firstOrFail();
            if (! $this->passwords->matches($current, $user->password)) {
                return ['current_password' => 'The current password is not correct.'];
            }
            if ($errors = $this->passwords->errors($new, $user->email)) {
                return ['new_password' => $errors];
            }
            if ($this->passwords->matches($new, $user->password)) {
                return ['new_password' => ['The new password must be different from the current password.']];
            }

            $this->savePassword($user, $new, 'auth.password_change', $request);
            $sessionUser->setAttribute('password', $user->password)->setAttribute('must_change_password', false);

            return [];
        });

        if ($errors !== []) {
            return $this->respond($request, $errors, 400);
        }

        $request->session()->migrate(true);
        $this->sessions->rememberPassword($request, $sessionUser);

        return $this->respond($request, ['message' => 'Password changed.']);
    }

    public function requestReset(Request $request): Response
    {
        $email = mb_strtolower(trim($this->value($request, 'email')));
        if (strlen($email) > 254 || ! str_contains($email, '@')) {
            return $this->respond($request, ['email' => 'Enter a valid e-mail address.'], 400);
        }

        if (! $this->throttle->allowReset($email, $request->ip() ?? '')) {
            return $this->respond($request, ['message' => self::RESET_NOTICE]);
        }

        $issued = DB::transaction(function () use ($email, $request): ?array {
            $user = User::withEmail($email)->where('is_active', true)->lockForUpdate()->first();
            if (! $user) {
                return null;
            }

            $this->record($user, 'auth.password_reset_request', $request);

            return [$user, Password::createToken($user)];
        });

        if ($issued) {
            [$user, $token] = $issued;
            $link = rtrim(config('app.url'), '/').route('auth.reset.form', ['uid' => rtrim(base64_encode($user->id), '='), 'token' => $token], absolute: false);
            $minutes = config('auth.passwords.users.expire');
            try {
                Mail::raw("Hello {$user->full_name},\n\nUse this link to set a new password. It works one time and expires in {$minutes} minutes:\n\n{$link}\n\nIf you did not ask for this, ignore this e-mail. Your password does not change.\n",
                    fn ($mail) => $mail->to($user->email)->subject('FirmFlow: reset your password'));
            } catch (Throwable $error) {
                $this->log->event('auth.password_reset.request', 'User', $user->id, result: 'error', level: 'error', detail: ['exception' => $error::class]);
            }
        }

        return $this->respond($request, ['message' => self::RESET_NOTICE]);
    }

    public function confirmReset(Request $request): Response
    {
        $uid = base64_decode(strtr($this->value($request, 'uid'), '-_', '+/'), true);
        $token = $this->value($request, 'token');
        $new = $this->value($request, 'new_password');
        $errors = DB::transaction(function () use ($request, $uid, $token, $new): array {
            $user = $uid && Str::isUuid($uid) ? User::whereKey($uid)->where('is_active', true)->lockForUpdate()->first() : null;
            if (! $user || ! Password::tokenExists($user, $token)) {
                return ['error' => self::INVALID_LINK];
            }

            if ($errors = $this->passwords->errors($new, $user->email)) {
                return ['new_password' => $errors];
            }

            $this->savePassword($user, $new, 'auth.password_reset', $request);
            $this->throttle->clearFailures($user->email);

            return [];
        });

        return $errors === []
            ? $this->respond($request, ['message' => 'Password changed. Sign in with the new password.'])
            : $this->respond($request, $errors, 400);
    }

    private function savePassword(User $user, #[\SensitiveParameter] string $new, string $action, Request $request): void
    {
        $user->forceFill(['password' => $this->passwords->make($new), 'must_change_password' => false])->save();
        Password::deleteToken($user);
        $this->sessions->revokeOthers($user, $request->session()->getId());
        $this->record($user, $action, $request);
    }

    private function record(User $user, string $action, Request $request): void
    {
        if ($user->firm_id) {
            $this->audit->record($user->firm_id, $action, 'User', $user->id, actorId: $user->id, request: $request);
        }
    }

    private function value(Request $request, string $field): string
    {
        $value = $request->input($field);

        return is_string($value) ? $value : '';
    }

    private function respond(Request $request, array $data, int $status = 200): Response
    {
        if ($request->is('api/*')) {
            return response()->json($data, $status);
        }
        if ($status === 400) {
            return ($request->routeIs('profile.password') ? redirect()->route('profile') : back())->withErrors($data);
        }

        return match (true) {
            $request->routeIs('profile.password') => redirect()->route('profile')->with('status', 'Password changed. You are signed out on your other devices.'),
            $request->routeIs('auth.change') => redirect()->route('dashboard.index')->with('status', $data['message']),
            $request->routeIs('auth.reset.confirm') => redirect()->route('login')->with('status', $data['message']),
            default => back()->with('status', $data['message']),
        };
    }
}
