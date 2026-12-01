<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Helpers\FirmDate;
use App\Models\Firm;
use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TeamManagement
{
    public function __construct(
        private readonly AccountPasswords $passwords,
        private readonly AccountSessions $sessions,
        private readonly AuthThrottle $throttle,
        private readonly AuditTrail $audit,
    ) {}

    public function create(Firm $firm, array $attributes, Request $request): User
    {
        return DB::transaction(function () use ($firm, $attributes, $request): User {
            $ids = array_unique($attributes['branch_ids'] ?? []);
            $password = $attributes['password'] ?? null;
            unset($attributes['branch_ids'], $attributes['password']);
            $branches = $firm->branches();
            if ($ids !== [] && (clone $branches)->whereIn('id', $ids)->count() !== count($ids)) {
                throw ValidationException::withMessages(['branch_ids' => 'One or more branches do not belong to this firm.']);
            }

            $user = $firm->users()->make($attributes);
            $user->forceFill(['password' => $password ? $this->passwords->make($password) : '!'.Str::random(40)])->save();
            if ($ids !== []) {
                $user->branches()->attach($ids);
            } elseif ($branch = $branches->orderByDesc('is_default')->orderBy('id')->first()) {
                $user->branches()->attach($branch, ['is_default' => true]);
            }

            $user->refresh();
            $this->audit->record($firm->id, 'user.create', 'User', $user->id, newValue: [
                'email' => $user->email, 'full_name' => $user->full_name, 'role' => $user->system_role->value,
            ], request: $request);

            return $user;
        });
    }

    public function update(User $target, array $attributes, Request $request): User
    {
        return DB::transaction(function () use ($attributes, $target, $request): User {
            $firm = Firm::whereKey($target->firm_id)->lockForUpdate()->firstOrFail();
            $target = $firm->users()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $requestedRole = isset($attributes['system_role']) ? UserRole::from($attributes['system_role']) : null;
            abort_unless(app(UserPolicy::class)->manage($request->user(), $target, $requestedRole), 403);
            $old = $this->snapshot($target);
            $active = isset($attributes['is_active']) ? (bool) $attributes['is_active'] : $target->is_active;
            $role = $requestedRole ?? $target->system_role;

            if ($target->system_role === UserRole::Superadmin && (! $active || $role !== UserRole::Superadmin)
                && ! $firm->users()->whereKeyNot($target->id)->where('system_role', UserRole::Superadmin->value)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['error' => 'Cannot deactivate or demote the last active Superadmin.']);
            }
            if (! $active && $request->user()->id === $target->id) {
                throw ValidationException::withMessages(['error' => 'You cannot deactivate your own account.']);
            }
            if ($target->is_active && ! $active) {
                $count = Schema::hasTable('tasks_task') ? DB::table('tasks_task')->where('firm_id', $firm->id)
                    ->where('assigned_user_id', $target->id)->whereIn('status', ['not_started', 'in_process', 'on_hold'])->count() : 0;

                if ($count > 0) {
                    throw ValidationException::withMessages([
                        'error' => "User has {$count} open assigned tasks. Please re-assign them before deactivating.",
                        'open_assigned_tasks' => (string) $count,
                    ]);
                }
                $attributes['left_on'] = FirmDate::today($firm->timezone)->toDateString();
                $this->sessions->revokeOthers($target);
                Password::deleteToken($target);
            }

            $target->update($attributes);
            $this->audit->record($firm->id, 'user.update', 'User', $target->id, oldValue: $old,
                newValue: ['email' => $target->email, ...$this->snapshot($target)], request: $request);

            return $target;
        });
    }

    public function setTemporaryPassword(User $target, Request $request): string
    {
        return DB::transaction(function () use ($target, $request): string {
            $target = User::whereKey($target->id)->lockForUpdate()->firstOrFail();
            abort_unless(app(UserPolicy::class)->manage($request->user(), $target), 403);
            if ($request->user()->id === $target->id || ! $target->is_active) {
                throw new HttpResponseException(response()->json(['error' => $request->user()->id === $target->id
                    ? 'Use Profile > Change password for your own account.' : 'This user is deactivated.'], 400));
            }

            $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
            $temporary = implode('-', array_map(fn () => implode('', array_map(
                fn () => $alphabet[random_int(0, strlen($alphabet) - 1)], range(1, 4),
            )), range(1, 3)));

            $target->forceFill(['password' => $this->passwords->make($temporary), 'must_change_password' => true])->save();
            Password::deleteToken($target);
            $this->sessions->revokeOthers($target);
            $this->throttle->clearFailures($target->email);
            $this->audit->record($target->firm_id, 'user.temporary_password', 'User', $target->id, request: $request);

            return $temporary;
        });
    }

    private function snapshot(User $user): array
    {
        return [
            'role' => $user->system_role->value,
            'is_active' => $user->is_active,
            'can_create_tasks' => $user->can_create_tasks,
        ];
    }
}
