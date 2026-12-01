<?php

namespace App\Http\Controllers\Admin;

use App\Models\OperationsGroup;
use App\Models\OperationsJobSchedule;
use App\Models\User;
use App\Services\AuditTrail;
use App\Services\OperationsAccess;
use App\Services\OperationsSchedules;
use Carbon\CarbonImmutable;
use Cron\CronExpression;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class OperationsController
{
    public function __construct(private OperationsAccess $access, private OperationsSchedules $schedules, private AuditTrail $audit) {}

    public function index(Request $request): View
    {
        $actor = $request->user();
        abort_unless($this->access->allows($actor, 'view-schedules'), 403);
        $manageGroups = $this->access->isAdministrator($actor);

        return view('admin.operations.index', [
            'jobs' => OperationsSchedules::JOBS,
            'schedules' => $this->schedules->policies(),
            'canEdit' => $this->access->allows($actor, 'edit-schedules'),
            'groups' => $manageGroups ? OperationsGroup::withCount('members')->orderBy('name')->get() : null,
        ]);
    }

    public function editSchedule(Request $request, string $job): View
    {
        abort_unless($this->access->allows($request->user(), 'edit-schedules'), 403);
        $rule = $this->schedules->policies()->get($job);
        abort_unless($rule, 404);

        return view('admin.operations.schedule', [
            'rule' => $rule, 'jobName' => OperationsSchedules::JOBS[$job][0],
            'solarEvents' => OperationsSchedules::SOLAR_EVENTS,
        ]);
    }

    public function saveSchedule(Request $request, string $job): RedirectResponse
    {
        abort_unless($this->access->allows($request->user(), 'edit-schedules'), 403);
        abort_unless(isset(OperationsSchedules::JOBS[$job]), 404);
        $base = $request->validate([
            'is_enabled' => ['required', 'boolean'],
            'type' => ['required', Rule::in(['cron', 'interval', 'clocked', 'solar'])],
            'timezone' => ['required', 'timezone'],
        ]);
        $settings = $this->scheduleSettings($request, $base['type'], $base['timezone']);

        DB::transaction(function () use ($request, $job, $base, $settings): void {
            $schedule = OperationsJobSchedule::whereKey($job)->lockForUpdate()->first() ?? new OperationsJobSchedule(['job' => $job]);
            $old = $schedule->only(['is_enabled', 'type', 'timezone', 'settings']);
            $schedule->fill([...$base, 'settings' => $settings]);
            if ($schedule->isDirty(['type', 'timezone', 'settings'])) {
                $schedule->last_dispatched_at = null;
            }
            $schedule->save();
            $this->record($request, 'operations.schedule.update', 'OperationsSchedule', $job, $old, $schedule->only(['is_enabled', 'type', 'timezone', 'settings']));
        });

        return redirect()->route('admin.index')->with('status', 'Schedule saved.');
    }

    public function editGroup(Request $request, ?OperationsGroup $group = null): View
    {
        abort_unless($this->access->isAdministrator($request->user()), 403);

        return view('admin.operations.group', [
            'group' => $group,
            'permissions' => OperationsAccess::PERMISSIONS,
            'operators' => User::whereKey(config('firmflow.operations.delegates'))->where('is_active', true)->orderBy('full_name')->get(),
            'selected' => $group?->members()->pluck('accounts_user.id')->all() ?? [],
        ]);
    }

    public function saveGroup(Request $request, ?OperationsGroup $group = null): RedirectResponse
    {
        abort_unless($this->access->isAdministrator($request->user()), 403);
        $name = Rule::unique('operations_groups', 'name');
        if ($group) {
            $name->ignore($group->id);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', $name],
            'permissions' => ['array', 'list'],
            'permissions.*' => [Rule::in(array_keys(OperationsAccess::PERMISSIONS))],
            'members' => ['array', 'list'],
            'members.*' => [Rule::in(config('firmflow.operations.delegates'))],
        ]);

        DB::transaction(function () use ($request, $group, $data): void {
            $target = $group ?? new OperationsGroup;
            $before = $group ? $group->only(['name', 'permissions']) + ['members' => $group->members()->pluck('accounts_user.id')->all()] : null;
            $target->fill(['name' => $data['name'], 'permissions' => array_values(array_unique($data['permissions'] ?? []))])->save();
            $members = User::whereKey($data['members'] ?? [])->where('is_active', true)->pluck('id')->all();
            $target->members()->sync($members);
            $this->record($request, 'operations.group.save', 'OperationsGroup', $target->id, $before, $target->only(['name', 'permissions']) + ['members' => $members]);
        });

        return redirect()->route('admin.index')->with('status', 'Group saved.');
    }

    public function deleteGroup(Request $request, OperationsGroup $group): RedirectResponse
    {
        abort_unless($this->access->isAdministrator($request->user()), 403);
        abort_unless($request->boolean('confirm_delete'), 400);
        DB::transaction(function () use ($request, $group): void {
            $old = $group->only(['name', 'permissions']);
            $group->delete();
            $this->record($request, 'operations.group.delete', 'OperationsGroup', $group->id, $old);
        });

        return redirect()->route('admin.index')->with('status', 'Group deleted.');
    }

    private function scheduleSettings(Request $request, string $type, string $timezone): array
    {
        if ($type === 'cron') {
            $data = $request->validate(['expression' => ['required', 'string', 'max:120']]);
            if (! CronExpression::isValidExpression($data['expression'])) {
                throw ValidationException::withMessages(['expression' => 'Enter a valid five-field cron schedule.']);
            }

            return $data;
        }
        if ($type === 'interval') {
            $data = $request->validate(['minutes' => ['required', 'integer', 'between:1,525600']]);

            return ['minutes' => (int) $data['minutes']];
        }
        if ($type === 'clocked') {
            $data = $request->validate(['at' => ['required', 'date_format:Y-m-d\TH:i']]);

            return ['at' => CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['at'], $timezone)->utc()->toIso8601String()];
        }
        $data = $request->validate([
            'event' => ['required', Rule::in(array_keys(OperationsSchedules::SOLAR_EVENTS))],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        return ['event' => $data['event'], 'latitude' => (float) $data['latitude'], 'longitude' => (float) $data['longitude']];
    }

    private function record(Request $request, string $action, string $type, string $id, ?array $old = null, ?array $new = null): void
    {
        if ($firm = $request->user()->firm_id) {
            $this->audit->record($firm, $action, $type, $id, oldValue: $old, newValue: $new, request: $request);
        }
    }
}
