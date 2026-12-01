<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

final class UserPolicy
{
    public function manage(User $actor, ?User $target = null, ?UserRole $role = null): bool
    {
        return $actor->isAdmin()
            && $actor->firm_id !== null
            && (! $target || $target->firm_id === $actor->firm_id)
            && ($actor->isSuperadmin() || (! $target?->isSuperadmin() && $role !== UserRole::Superadmin))
            && ($actor->isSuperadmin() || $actor->id !== $target?->id || $role === null || $role === $actor->system_role);
    }
}
