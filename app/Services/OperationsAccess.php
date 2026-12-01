<?php

namespace App\Services;

use App\Models\OperationsGroup;
use App\Models\User;

final class OperationsAccess
{
    public const PERMISSIONS = ['view-schedules' => 'View schedules', 'edit-schedules' => 'Change schedules'];

    public function isAdministrator(User $user): bool
    {
        return $user->is_active && $user->is_superuser && $user->is_staff
            && in_array($user->id, config('firmflow.operations.administrators'), true);
    }

    public function allows(User $user, string $permission): bool
    {
        if ($this->isAdministrator($user)) {
            return true;
        }
        if (! $user->is_active || ! in_array($user->id, config('firmflow.operations.delegates'), true)) {
            return false;
        }
        $permissions = $permission === 'view-schedules' ? ['view-schedules', 'edit-schedules'] : [$permission];

        return OperationsGroup::whereHas('members', fn ($members) => $members->whereKey($user->id))
            ->where(fn ($groups) => $groups->whereJsonContains('permissions', $permissions[0])
                ->when(count($permissions) > 1, fn ($query) => $query->orWhereJsonContains('permissions', $permissions[1])))
            ->exists();
    }
}
