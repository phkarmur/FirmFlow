<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;

final class ComplianceDates
{
    public static function describe(array $event, DateTimeImmutable $today): array
    {
        $months = array_unique(array_map('intval', (is_array($event['due_months']) ? $event['due_months'] : json_decode($event['due_months'], true, flags: JSON_THROW_ON_ERROR))));
        sort($months);
        $day = $event['due_day'];
        $ordinal = $day.(in_array($day % 100, [11, 12, 13], true) ? 'th' : match ($day % 10) {
            1 => 'st', 2 => 'nd', 3 => 'rd', default => 'th',
        });
        $event['due_text'] = $months === [] || count($months) === 12
            ? $ordinal.' of every month'
            : $ordinal.' '.implode(' / ', array_map(fn ($month) => $today->setDate(2000, $month, 1)->format('M'), $months));
        $event['next_due_date'] = null;
        $event['days_left'] = null;
        $event['state'] = 'normal';
        $month = $today->modify('first day of this month');
        for ($index = 0; $index <= 12; $index++, $month = $month->modify('+1 month')) {
            if ($months !== [] && !in_array((int) $month->format('n'), $months, true)) {
                continue;
            }
            $candidate = $month->modify('+'.(min($day, (int) $month->format('t')) - 1).' days');
            if ($candidate < $today) {
                continue;
            }
            $event['next_due_date'] = $candidate->format('Y-m-d');
            $event['days_left'] = (int) $today->diff($candidate)->days;
            $event['state'] = match (true) {
                $event['days_left'] === 0 => 'due_today',
                $event['days_left'] <= $event['warn_days'] => 'due_soon',
                default => 'normal',
            };
            break;
        }

        return $event;
    }
}
