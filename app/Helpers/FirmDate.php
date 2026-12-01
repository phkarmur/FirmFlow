<?php

namespace App\Helpers;

use App\Models\Firm;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use DateTimeZone;

final class FirmDate
{
    public static function today(?string $timezone = null): CarbonImmutable
    {
        $zone = $timezone && in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
            ? $timezone
            : config('firmflow.default_firm_timezone');

        return CarbonImmutable::now($zone)->startOfDay();
    }

    public static function display(DateTimeInterface|string|null $value, ?Firm $firm, bool $withTime = false): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $format = match ($firm?->date_format) {
            'DD/MM/YYYY' => 'd/m/Y',
            'YYYY-MM-DD' => 'Y-m-d',
            default => 'd-m-Y',
        };
        $date = is_string($value) ? CarbonImmutable::parse($value, 'UTC') : CarbonImmutable::instance($value);
        if ($withTime) {
            $date = $date->setTimezone($firm?->timezone ?: config('firmflow.default_firm_timezone'));
            $format .= ' h:i A';
        }

        return $date->format($format);
    }
}
