<?php

namespace App\Services;

use App\Helpers\FirmDate;
use App\Models\Client;
use App\Models\Firm;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class ClientDirectory
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly ClientIdentifiers $identifiers,
        private readonly PanEncryption $pan,
        private readonly TaskVisibility $tasks,
    ) {}

    public function visible(User $actor, bool $picker = false): Builder
    {
        $query = Client::query()->where('firm_id', $actor->firm_id);
        if ($actor->isAdmin()) {
            return $query;
        }
        if ($picker && $actor->mayCreateTasks()) {
            return $query->where('is_active', true);
        }

        return $this->tasks->canReadClientTasks()
            ? $query->whereIn('id', $this->tasks->related($actor)->select('client_id'))
            : $query->whereRaw('1 = 0');
    }

    public function filter(Builder $query, Request $request): Builder
    {
        $params = $request->query();
        foreach (['client_type', 'client_group', 'is_active', 'is_blocked_for_new_tasks'] as $field) {
            $value = $params[$field] ?? null;
            if (! is_string($value) || $value === '') {
                continue;
            }
            if (in_array($field, ['is_active', 'is_blocked_for_new_tasks'], true)) {
                if (in_array(strtolower($value), ['true', 'false'], true)) {
                    $query->where($field, strtolower($value) === 'true');
                }
            } else {
                $query->where($field === 'client_group' ? 'client_group_id' : $field, $value);
            }
        }

        $term = trim($request->string('search')->toString());
        if ($term !== '') {
            $escaped = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
            $query->where(function (Builder $matches) use ($term, $escaped): void {
                foreach (['name', 'gstin', 'email', 'phone'] as $column) {
                    $matches->orWhereRaw("lower({$column}) like ? escape '!'", [$escaped]);
                }
                if ($this->identifiers->isPan($term)) {
                    $matches->orWhere('pan_hash', $this->pan->blindIndex($term));
                }
            });
        }

        $sorts = array_filter(explode(',', $request->string('ordering')->toString()), fn (string $item) => in_array(ltrim($item, '-'), ['name', 'created_at'], true));
        foreach ($sorts ?: ['name'] as $sort) {
            $query->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc');
        }

        return $query->orderBy('id')->with('group');
    }

    public function save(User $actor, array $attributes, Request $request, ?Client $client = null): Client
    {
        return DB::transaction(function () use ($actor, $attributes, $request, $client): Client {
            Firm::whereKey($actor->firm_id)->lockForUpdate()->firstOrFail();
            $target = $client ? Client::whereKey($client->id)->lockForUpdate()->firstOrFail() : new Client(['firm_id' => $actor->firm_id]);
            $before = $client ? $this->snapshot($target) : null;

            $rawPan = $this->identifiers->pan($attributes['pan'] ?? '');
            $remove = (bool) ($attributes['remove_pan'] ?? false);
            unset($attributes['pan'], $attributes['remove_pan']);

            if ($rawPan !== '') {
                $existing = Client::query()->where('firm_id', $actor->firm_id)
                    ->where('pan_hash', $this->pan->blindIndex($rawPan))
                    ->when($client, fn (Builder $query) => $query->whereKeyNot($client->id))
                    ->orderBy('name')->first();
                if ($existing) {
                    throw ValidationException::withMessages(['pan' => "A client with this PAN already exists: {$existing->name}."]);
                }
            }

            $previousGstin = $target->gstin ?? '';
            $nextGstin = $attributes['gstin'] ?? $previousGstin;
            if ($nextGstin !== $previousGstin || ($rawPan !== '' && $nextGstin !== '')) {
                $checkPan = $rawPan !== '' || $remove ? $rawPan : $this->pan->decrypt($target->pan_encrypted);
                $attributes['gstin'] = $this->identifiers->gstin($nextGstin, $checkPan);
                if ($attributes['gstin'] !== '' && empty($attributes['state_code'])) {
                    $attributes['state_code'] = substr($attributes['gstin'], 0, 2);
                }
            }

            if ($rawPan !== '' || $remove) {
                $target->setPan($rawPan, $this->pan);
            }
            foreach (['tan', 'cin'] as $field) {
                if (isset($attributes[$field])) {
                    $attributes[$field] = strtoupper($attributes[$field]);
                }
            }

            $target->fill($attributes)->save();
            $target->refresh();
            $action = $client ? 'client.update' : 'client.create';
            $this->audit->record($actor->firm_id, $action, 'Client', $target->id,
                oldValue: $before, newValue: $client ? $this->snapshot($target) : $target->only(['name']) + ['pan' => $target->pan_masked],
                request: $request);

            return $target->load(['group', 'contacts']);
        });
    }

    public function openTasks(Client $client): ?\Illuminate\Database\Query\Builder
    {
        return Schema::hasTable('tasks_task') ? DB::table('tasks_task')
            ->where('firm_id', $client->firm_id)->where('client_id', $client->id)->whereIn('status', TaskVisibility::PENDING) : null;
    }

    public function summary(Client $client, User $actor): array
    {
        if (! $this->tasks->canReadClientTasks() || ! Schema::hasTable('periods_financialyear')) {
            return ['by_fy' => [], 'open_tasks' => 0, 'overdue' => 0];
        }

        $visible = $this->tasks->related($actor, includePickupPool: true)->where('tasks_task.client_id', $client->id);
        $groups = (clone $visible)->join('periods_financialyear as fy', 'fy.id', '=', 'tasks_task.fy_id')
            ->selectRaw('fy.label as fy_label, count(*) as total')
            ->selectRaw('sum(case when tasks_task.status in (?, ?, ?) then 1 else 0 end) as pending', TaskVisibility::PENDING)
            ->selectRaw("sum(case when tasks_task.status = 'completed' then 1 else 0 end) as completed")
            ->selectRaw("sum(case when tasks_task.status = 'completed' and tasks_task.billing_state = 'unbilled' then 1 else 0 end) as unbilled")
            ->groupBy('fy.label')->orderByDesc('fy.label')->get();

        return [
            'by_fy' => $groups->map(fn ($row) => [
                'fy__label' => $row->fy_label, 'total' => (int) $row->total, 'pending' => (int) $row->pending,
                'completed' => (int) $row->completed, 'unbilled' => (int) $row->unbilled,
            ])->all(),
            'open_tasks' => (clone $visible)->whereIn('status', TaskVisibility::PENDING)->count(),
            'overdue' => $visible->whereIn('status', TaskVisibility::ACTIVE)
                ->where('due_date', '<', FirmDate::today($actor->firm?->timezone)->toDateString())->count(),
        ];
    }

    public function delete(Client $client, Request $request): int
    {
        return DB::transaction(function () use ($client, $request): int {
            $client = Client::whereKey($client->id)->lockForUpdate()->firstOrFail();
            $count = Schema::hasTable('tasks_task') ? DB::table('tasks_task')->where('client_id', $client->id)->count() : 0;
            if ($count !== 0) {
                return $count;
            }

            $client->delete();
            $this->audit->record($client->firm_id, 'client.delete', 'Client', $client->id, request: $request);

            return 0;
        });
    }

    private function snapshot(Client $client): array
    {
        return ['name' => $client->name, 'is_active' => $client->is_active, 'gstin_set' => $client->gstin !== '', 'pan' => $client->pan_masked];
    }
}
