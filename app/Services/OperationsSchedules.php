<?php

namespace App\Services;

use App\Models\OperationsJobSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class OperationsSchedules
{
    public const JOBS = [
        'financial-years' => ['Financial year extension', 'firmflow:ensure-financial-years', '30 0 * * *'],
        'recurring-batches' => ['Recurring batch runs', 'firmflow:run-scheduled-batches', '0 1 * * *'],
        'daily-backup' => ['Daily backup', 'firmflow:backup', '30 1 * * *'],
        'daily-digest' => ['Daily email digest', 'firmflow:send-daily-digest', '0 7 * * *'],
        'due-reminders' => ['Due date reminders', 'firmflow:send-due-reminders', '0 8 * * *'],
        'notification-cleanup' => ['Expired notification cleanup', 'firmflow:purge-notifications', '0 3 * * 0'],
    ];

    public const SOLAR_EVENTS = [
        'sunrise' => 'Sunrise', 'sunset' => 'Sunset', 'transit' => 'Solar noon',
        'civil_twilight_begin' => 'Civil dawn', 'civil_twilight_end' => 'Civil dusk',
        'nautical_twilight_begin' => 'Nautical dawn', 'nautical_twilight_end' => 'Nautical dusk',
        'astronomical_twilight_begin' => 'Astronomical dawn', 'astronomical_twilight_end' => 'Astronomical dusk',
    ];

    public function policies(): Collection
    {
        $overrides = Schema::hasTable('operations_job_schedules')
            ? OperationsJobSchedule::all()->keyBy('job')
            : collect();

        return collect(self::JOBS)->map(fn ($definition, $key) => $overrides->get($key) ?? new OperationsJobSchedule([
            'job' => $key, 'type' => 'cron', 'timezone' => 'Asia/Kolkata',
            'is_enabled' => $key !== 'daily-backup' || config('firmflow.backup.daily'),
            'settings' => ['expression' => $definition[2]],
        ]));
    }

    public function register(Schedule $schedule): void
    {
        foreach ($this->policies() as $key => $rule) {
            if (! $rule->is_enabled) {
                continue;
            }
            [, $command] = self::JOBS[$key];
            $event = $schedule->command($command)->timezone($rule->timezone)->withoutOverlapping();
            if ($rule->type === 'cron') {
                $event->cron($rule->settings['expression']);

                continue;
            }
            $event->everyMinute()->when(fn () => $this->claim($rule, CarbonImmutable::now('UTC')));
        }
    }

    public function claim(OperationsJobSchedule $rule, CarbonImmutable $now): bool
    {
        return DB::transaction(function () use ($rule, $now): bool {
            $latest = OperationsJobSchedule::whereKey($rule->job)->lockForUpdate()->first();
            if (! $latest?->is_enabled || $latest->type !== $rule->type || $latest->settings !== $rule->settings
                || $latest->timezone !== $rule->timezone) {
                return false;
            }
            $last = $latest->last_dispatched_at;
            $settings = $latest->settings;
            $local = $now->setTimezone($latest->timezone);
            $due = match ($latest->type) {
                'interval' => $last === null || $last->addMinutes($settings['minutes']) <= $now,
                'clocked' => $last === null && CarbonImmutable::parse($settings['at'], 'UTC') <= $now,
                'solar' => $this->solarDue($settings, $local) && ($last === null || ! $local->isSameDay($last->setTimezone($latest->timezone))),
                default => false,
            };
            if ($due) {
                $latest->update(['last_dispatched_at' => $now]);
            }

            return $due;
        });
    }

    private function solarDue(array $settings, CarbonImmutable $local): bool
    {
        $events = date_sun_info($local->setTime(12, 0)->timestamp, $settings['latitude'], $settings['longitude']);
        $time = $events[$settings['event']];

        return is_int($time) && intdiv($time, 60) === intdiv($local->timestamp, 60);
    }
}
