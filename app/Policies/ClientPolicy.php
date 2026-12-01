<?php

namespace App\Policies;

use App\Models\User;

final class ClientPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->firm_id !== null || $actor->is_superuser;
    }

    public function manage(User $actor): bool
    {
        return $actor->firm_id !== null && $actor->isAdmin();
    }
}
