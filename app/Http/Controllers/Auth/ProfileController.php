<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class ProfileController
{
    public function show(Request $request): Response
    {
        $profile = $this->profile($request->user());

        return $request->is('api/*')
            ? response()->json($profile)
            : response()->view('auth.profile', ['profile' => $profile]);
    }

    public function update(Request $request): Response
    {
        $user = $request->user();
        $name = $request->input('full_name');

        if ($name !== null && (! is_scalar($name) || trim((string) $name) === '')) {
            return $request->is('api/*')
                ? response()->json(['full_name' => 'Name is required.'], 400)
                : back()->withErrors(['full_name' => 'Name is required.']);
        }

        DB::transaction(function () use ($request, $user, $name): void {
            if ($name !== null) {
                $user->full_name = mb_substr(trim((string) $name), 0, 150);
            }
            if ($request->exists('phone')) {
                $phone = $request->input('phone');
                $user->phone = is_scalar($phone) ? mb_substr(trim((string) $phone), 0, 20) : '';
            }
            $user->save();

            $preferences = $request->input('notifications');
            if (is_array($preferences)) {
                $preferences = array_intersect_key($preferences, array_flip(['email_enabled', 'digest_enabled']));
                $user->notificationPreference()->firstOrCreate()->fill($preferences)->save();
            }
        });

        return $request->is('api/*')
            ? response()->json($this->profile($user))
            : back()->with('status', 'Profile updated.');
    }

    private function profile(User $user): array
    {
        $preference = $user->notificationPreference()->firstOrCreate();

        return [
            ...$user->only(['id', 'email', 'full_name', 'phone', 'designation']),
            'system_role' => $user->system_role->value,
            'notifications' => $preference->only(['email_enabled', 'digest_enabled']),
        ];
    }
}
