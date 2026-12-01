<?php

namespace App\Services;

use App\Helpers\FirmDate;
use App\Models\ComplianceEvent;
use Carbon\CarbonImmutable;

final class ComplianceCalendar
{
    public function details(ComplianceEvent $event, ?CarbonImmutable $today = null): array
    {
        $today ??= FirmDate::today($event->firm?->timezone);
        $months = array_unique(array_map('intval', $event->due_months ?? []));
        sort($months);

        $next = $this->nextDate($today, (int) $event->due_day, $months);
        $daysLeft = $next ? (int) $today->diffInDays($next) : null;
        $state = match (true) {
            $daysLeft === 0 => 'due_today',
            $daysLeft !== null && $daysLeft <= $event->warn_days => 'due_soon',
            default => 'normal',
        };

        $ordinal = $this->ordinal((int) $event->due_day);
        $dueText = $months === [] || count($months) === 12
            ? $ordinal.' of every month'
            : $ordinal.' '.implode(' / ', array_map(fn (int $month) => $today->setDate(2000, $month, 1)->format('M'), $months));

        return ['due_text' => $dueText, 'next_due_date' => $next?->toDateString(), 'days_left' => $daysLeft, 'state' => $state];
    }

    private function nextDate(CarbonImmutable $today, int $day, array $months): ?CarbonImmutable
    {
        $month = $today->startOfMonth();
        for ($i = 0; $i <= 12; $i++, $month = $month->addMonth()) {
            if ($months === [] || in_array($month->month, $months, true)) {
                $candidate = $month->setDay(min($day, $month->daysInMonth));
                if ($candidate >= $today) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    private function ordinal(int $day): string
    {
        return $day.(in_array($day % 100, [11, 12, 13], true) ? 'th' : match ($day % 10) {
            1 => 'st', 2 => 'nd', 3 => 'rd', default => 'th',
        });
    }
}
