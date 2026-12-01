<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;

final class TaskPolicy
{
    public const DIRECT_ROLES = ['assigned', 'leader', 'manager'];

    public function roles(Task $task, ?User $actor): array
    {
        if (! $actor || $actor->firm_id !== $task->firm_id) {
            return [];
        }

        $roles = [];
        foreach (self::DIRECT_ROLES as $role) {
            if ($task->{$role.'_user_id'} === $actor->id) {
                $roles[] = $role;
            }
        }
        $member = $task->relationLoaded('members')
            ? $task->members->contains(fn ($row) => $row->user_id === $actor->id && $row->removed_at === null)
            : $task->members()->where('user_id', $actor->id)->whereNull('removed_at')->exists();
        if ($member) {
            $roles[] = 'member';
        }
        sort($roles);

        return $roles;
    }

    public function admin(Task $task, ?User $actor): bool
    {
        return $actor === null || ($actor->firm_id === $task->firm_id && $actor->isAdmin());
    }

    public function work(Task $task, ?User $actor): bool
    {
        return $this->admin($task, $actor) || $this->roles($task, $actor) !== [];
    }

    public function reassign(Task $task, ?User $actor): bool
    {
        return $this->admin($task, $actor) || array_intersect($this->roles($task, $actor), ['leader', 'manager']) !== [];
    }

    public function changeStatus(Task $task, ?User $actor, string $status): bool
    {
        if ($this->admin($task, $actor)) {
            return true;
        }

        $roles = $this->roles($task, $actor);

        return $status === 'completed'
            ? $task->firm->staff_can_complete && array_intersect($roles, ['assigned', 'leader']) !== []
            : array_intersect($roles, self::DIRECT_ROLES) !== [];
    }

    public function flags(Task $task, User $actor): array
    {
        $roles = $this->roles($task, $actor);
        $admin = $this->admin($task, $actor);
        $reassign = $admin || array_intersect($roles, ['leader', 'manager']) !== [];

        return [
            'roles' => $roles, 'is_admin' => $admin,
            'can_work' => $admin || $roles !== [],
            'can_reassign' => $reassign, 'can_edit' => $reassign,
            'can_change_status' => $admin || array_intersect($roles, self::DIRECT_ROLES) !== [],
            'can_complete' => $admin || ($task->firm->staff_can_complete && array_intersect($roles, ['assigned', 'leader']) !== []),
            'can_delete' => $admin, 'can_reopen' => $admin,
            'can_pickup' => $task->assigned_user_id === null && in_array($task->status, ['not_started', 'in_process'], true) && $task->firm->allow_pickup,
        ];
    }
}
