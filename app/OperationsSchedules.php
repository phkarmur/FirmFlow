<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class OperationsSchedules
{
    public const JOBS = [
        'financial-years' => ['Financial year extension', '30 0 * * *'],
        'recurring-batches' => ['Recurring batch runs', '0 1 * * *'],
        'daily-backup' => ['Daily backup', '30 1 * * *'],
        'daily-digest' => ['Daily email digest', '0 7 * * *'],
        'due-reminders' => ['Due date reminders', '0 8 * * *'],
        'notification-cleanup' => ['Expired notification cleanup', '0 3 * * 0'],
    ];
    public const SOLAR_EVENTS = [
        'sunrise' => 'Sunrise', 'sunset' => 'Sunset', 'transit' => 'Solar noon',
        'civil_twilight_begin' => 'Civil dawn', 'civil_twilight_end' => 'Civil dusk',
        'nautical_twilight_begin' => 'Nautical dawn', 'nautical_twilight_end' => 'Nautical dusk',
        'astronomical_twilight_begin' => 'Astronomical dawn', 'astronomical_twilight_end' => 'Astronomical dusk',
    ];

    public function __construct(private readonly PDO $db, private readonly bool $dailyBackup) {}

    public function policies(): array
    {
        $overrides = Database::query($this->db, 'SELECT * FROM operations_job_schedules')->fetchAll(PDO::FETCH_UNIQUE);
        $policies = [];
        foreach (self::JOBS as $job => [, $expression]) {
            $stored = $overrides[$job] ?? null;
            $rule = [
                'type' => 'cron', 'timezone' => 'Asia/Kolkata',
                'is_enabled' => $job !== 'daily-backup' || $this->dailyBackup,
                'last_dispatched_at' => $stored['last_dispatched_at'] ?? null,
                'settings' => ['expression' => $expression],
            ];
            if (isset($stored['created_at'])) {
                $rule = $stored;
                $rule['settings'] = json_decode($rule['settings'], true, flags: JSON_THROW_ON_ERROR);
                $rule['is_enabled'] = (bool) $rule['is_enabled'];
            }
            $policies[$job] = ['job' => $job] + $rule;
        }

        return $policies;
    }

    public function input(array $input): array
    {
        $enabled = TaskInput::boolean($input, 'is_enabled', false);
        $type = $input['type'] ?? null;
        if (!in_array($type, ['cron', 'interval', 'clocked', 'solar'], true)) {
            throw new InvalidFields(['type' => 'Choose a valid schedule type.']);
        }
        $timezone = TaskInput::text($input, 'timezone', 64, 1);
        if (!in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            throw new InvalidFields(['timezone' => 'Choose a valid timezone.']);
        }
        $settings = match ($type) {
            'cron' => $this->cron($input),
            'interval' => ['minutes' => TaskInput::integer($input, 'minutes', 1, 525600)],
            'clocked' => $this->clock($input, $timezone),
            'solar' => $this->solar($input),
        };

        return ['type' => $type, 'timezone' => $timezone, 'is_enabled' => $enabled, 'settings' => $settings];
    }

    public function due(array $rule, DateTimeImmutable $now): bool
    {
        $local = $now->setTimezone(new DateTimeZone($rule['timezone']));
        $last = $rule['last_dispatched_at'] ? new DateTimeImmutable($rule['last_dispatched_at'], new DateTimeZone('UTC')) : null;
        $settings = $rule['settings'];
        if (!$rule['is_enabled']) {
            return false;
        }

        return match ($rule['type']) {
            'cron' => ($last === null || intdiv($last->getTimestamp(), 60) !== intdiv($now->getTimestamp(), 60))
                && (new CronSchedule($settings['expression']))->matches($local),
            'interval' => $last === null || $last->modify('+'.$settings['minutes'].' minutes') <= $now,
            'clocked' => $last === null && new DateTimeImmutable($settings['at']) <= $now,
            'solar' => ($last === null || $last->setTimezone($local->getTimezone())->format('Y-m-d') !== $local->format('Y-m-d'))
                && $this->solarMinute($settings, $local),
        };
    }

    private function cron(array $input): array
    {
        $expression = TaskInput::text($input, 'expression', 120, 1);
        new CronSchedule($expression);
        return ['expression' => $expression];
    }

    private function clock(array $input, string $timezone): array
    {
        $at = TaskInput::text($input, 'at', 16, 16);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $at, new DateTimeZone($timezone));
        if (!$date || $date->format('Y-m-d\TH:i') !== $at) {
            throw new InvalidFields(['at' => 'Enter a valid local date and time.']);
        }
        return ['at' => $date->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM)];
    }

    private function solar(array $input): array
    {
        $event = TaskInput::text($input, 'event', 40, 1);
        if (!isset(self::SOLAR_EVENTS[$event])) {
            throw new InvalidFields(['event' => 'Choose a solar event.']);
        }
        $position = ['event' => $event];
        foreach (['latitude' => 90, 'longitude' => 180] as $field => $max) {
            $value = $input[$field] ?? null;
            if (!is_numeric($value) || !is_finite((float) $value) || abs((float) $value) > $max) {
                throw new InvalidFields([$field => "Enter a {$field} between -{$max} and {$max}."]);
            }
            $position[$field] = (float) $value;
        }
        return $position;
    }

    private function solarMinute(array $settings, DateTimeImmutable $local): bool
    {
        $events = date_sun_info($local->setTime(12, 0)->getTimestamp(), $settings['latitude'], $settings['longitude']);
        $time = $events[$settings['event']];

        return is_int($time) && intdiv($time, 60) === intdiv($local->getTimestamp(), 60);
    }
}
