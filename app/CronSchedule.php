<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;

final class CronSchedule
{
    private array $fields = [];

    public function __construct(string $expression)
    {
        $aliases = [
            '@yearly' => '0 0 1 1 *', '@annually' => '0 0 1 1 *', '@monthly' => '0 0 1 * *',
            '@weekly' => '0 0 * * 0', '@daily' => '0 0 * * *', '@midnight' => '0 0 * * *', '@hourly' => '0 * * * *',
        ];
        $expression = strtoupper($aliases[strtolower($expression)] ?? $expression);
        $fields = preg_split('/\s+/', $expression);
        if (count($fields) !== 5) {
            $this->invalid();
        }
        $names = [
            3 => array_combine(explode(' ', 'JAN FEB MAR APR MAY JUN JUL AUG SEP OCT NOV DEC'), range(1, 12)),
            4 => array_combine(explode(' ', 'SUN MON TUE WED THU FRI SAT'), range(0, 6)),
        ];
        foreach ([[0,59],[0,23],[1,31],[1,12],[0,7]] as $i => [$min, $max]) {
            $field = strtr($fields[$i], $names[$i] ?? []);
            if ($field === '?' && in_array($i, [2, 4], true)) {
                $field = '*';
            }
            $values = [];
            $specials = [];
            foreach (explode(',', $field) as $item) {
                if ($i === 2 && preg_match('/\A(?:L|[1-9]W|[12][0-9]W|3[01]W)\z/', $item)
                    || $i === 4 && preg_match('/\A(?:[0-7]L|[0-7]#[1-5])\z/', $item)) {
                    $specials[] = $item;
                    continue;
                }
                if (!preg_match('~\A(\*|[0-9]{1,2})(?:-([0-9]{1,2}))?(?:/([1-9][0-9]?))?\z~', $item, $parts)
                    || $parts[1] === '*' && ($parts[2] ?? '') !== '') {
                    $this->invalid();
                }
                $begin = $parts[1] === '*' ? $min : (int) $parts[1];
                $end = ($parts[2] ?? '') !== '' ? (int) $parts[2] : ($parts[1] === '*' || isset($parts[3]) ? $max : $begin);
                $step = (int) ($parts[3] ?? 1);
                if ($begin < $min || $end > $max || $begin > $end || $step > $max) {
                    $this->invalid();
                }
                foreach (range($begin, $end, $step) as $value) {
                    $values[$i === 4 ? $value % 7 : $value] = true;
                }
            }
            $this->fields[] = ['wild' => $field === '*', 'values' => $values, 'special' => $specials];
        }
    }

    public function matches(DateTimeImmutable $local): bool
    {
        [$minute, $hour, $day, $month, $weekday, $end] = array_map('intval', explode(' ', $local->format('i G j n w t')));
        $f = $this->fields;
        if (!isset($f[0]['values'][$minute], $f[1]['values'][$hour], $f[3]['values'][$month])) {
            return false;
        }
        $monthDay = isset($f[2]['values'][$day]);
        foreach ($f[2]['special'] as $special) {
            if ($special === 'L') {
                $monthDay = $monthDay || $day === $end;
                continue;
            }
            $target = (int) $special;
            if ($target > $end) {
                continue;
            }
            $targetWeekday = (int) $local->setDate((int) $local->format('Y'), $month, $target)->format('w');
            $target += match ($targetWeekday) {
                6 => $target === 1 ? 2 : -1,
                0 => $target === $end ? -2 : 1,
                default => 0,
            };
            $monthDay = $monthDay || $day === $target;
        }
        $weekDay = isset($f[4]['values'][$weekday]);
        foreach ($f[4]['special'] as $special) {
            if ((int) $special[0] % 7 !== $weekday) {
                continue;
            }
            $weekDay = $weekDay || ($special[1] === 'L' ? $day + 7 > $end : intdiv($day - 1, 7) + 1 === (int) $special[2]);
        }

        return !$f[2]['wild'] && !$f[4]['wild'] ? $monthDay || $weekDay : $monthDay && $weekDay;
    }

    private function invalid(): never
    {
        throw new InvalidFields(['expression' => 'Enter a valid five-field cron schedule.']);
    }
}
