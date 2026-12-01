<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class TaskVisibility
{
    public const ACTIVE = ['not_started', 'in_process'];

    public const PENDING = ['not_started', 'in_process', 'on_hold'];

    public function related(User $actor, bool $includePickupPool = false, bool $includeDeleted = false): Builder
    {
        return DB::table('tasks_task')->where('tasks_task.firm_id', $actor->firm_id)
            ->when(! $includeDeleted, fn (Builder $tasks) => $tasks->where('tasks_task.status', '<>', 'deleted'))
            ->when(! $actor->isAdmin(), function (Builder $tasks) use ($actor, $includePickupPool): void {
                $tasks->where(function (Builder $visible) use ($actor, $includePickupPool): void {
                    $visible->where('tasks_task.assigned_user_id', $actor->id)
                        ->orWhere('tasks_task.leader_user_id', $actor->id)
                        ->orWhere('tasks_task.manager_user_id', $actor->id)
                        ->orWhereExists(fn (Builder $members) => $members->selectRaw('1')->from('tasks_taskmember')
                            ->whereColumn('tasks_taskmember.task_id', 'tasks_task.id')
                            ->where('tasks_taskmember.user_id', $actor->id)->whereNull('tasks_taskmember.removed_at'));

                    if ($includePickupPool && $actor->firm?->allow_pickup) {
                        $visible->orWhere(fn (Builder $pool) => $pool->whereNull('tasks_task.assigned_user_id')
                            ->whereIn('tasks_task.status', self::ACTIVE));
                    }
                });
            });
    }

    public function canReadClientTasks(): bool
    {
        return Schema::hasTable('tasks_task') && Schema::hasTable('tasks_taskmember');
    }
}
