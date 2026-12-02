<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;

final class TaskDueDate
{
    public static function normalize(mixed $rule): object
    {
        if ($rule === null || $rule === []) {
            return new \stdClass();
        }
        $kind = is_array($rule) ? ($rule['kind'] ?? null) : null;
        $kinds = ['fixed_day_after_period_end', 'fixed_date', 'per_period_sequence', 'days_after_creation', 'none'];
        if (!in_array($kind, $kinds, true)) {
            throw new InvalidFields(['default_due_rule' => 'kind must be one of: '.implode(', ', $kinds).'.']);
        }
        try {
            $values = match ($kind) {
                'fixed_day_after_period_end' => [
                    'day' => TaskInput::integer($rule + ['day' => 20], 'day', 1, 31),
                    'months_after' => TaskInput::integer($rule + ['months_after' => 1], 'months_after', 0, 12),
                ],
                'fixed_date' => ['month' => TaskInput::integer($rule, 'month', 1, 12), 'day' => TaskInput::integer($rule, 'day', 1, 31)],
                'days_after_creation' => ['days' => TaskInput::integer($rule + ['days' => 15], 'days', 0, 3650)],
                'per_period_sequence' => ['dates' => self::normalizeSequence($rule['dates'] ?? [])],
                default => [],
            };
        } catch (InvalidFields) {
            throw new InvalidFields(['default_due_rule' => "Values for \"{$kind}\" are not valid. Check day / month numbers."]);
        }

        return (object) (['kind' => $kind] + $values);
    }

    private static function normalizeSequence(mixed $dates): object
    {
        if (!is_array($dates) || !$dates) {
            throw new InvalidFields(['dates' => 'Enter a date per period sequence.']);
        }
        $result = [];
        foreach ($dates as $number => $date) {
            if (!ctype_digit((string) $number) || $number < 1 || $number > 12
                || !is_string($date) || !preg_match('/\A(0?[1-9]|1[0-2])-(0?[1-9]|[12][0-9]|3[01])\z/', $date, $parts)) {
                throw new InvalidFields(['dates' => 'Enter a date per period sequence.']);
            }
            $result[(int) $number] = sprintf('%02d-%02d', $parts[1], $parts[2]);
        }

        return (object) $result;
    }

    public static function calculate(array $rule, DateTimeImmutable $today, ?array $period, ?array $year): string
    {
        $yearEnd = isset($year['end_date']) ? new DateTimeImmutable($year['end_date']) : null;
        $periodEnd = isset($period['end_date']) ? new DateTimeImmutable($period['end_date']) : $yearEnd;
        $fallback = $today->modify('+15 days');
        $kind = $rule['kind'] ?? 'days_after_creation';

        $due = match ($kind) {
            'fixed_day_after_period_end' => $periodEnd
                ? self::clamp($periodEnd->modify('first day of this month')->modify('+'.(int) ($rule['months_after'] ?? 1).' months'), (int) ($rule['day'] ?? 20))
                : $fallback,
            'fixed_date' => self::next((int) ($rule['month'] ?? 7), (int) ($rule['day'] ?? 31), $yearEnd?->modify('+1 day') ?? $today),
            'per_period_sequence' => isset($period['sequence'], $rule['dates'][$period['sequence']])
                ? self::sequence($rule['dates'][$period['sequence']], $period['start_date'])
                : $fallback,
            'days_after_creation' => $today->modify('+'.(int) ($rule['days'] ?? 15).' days'),
            default => $fallback,
        };

        return $due->format('Y-m-d');
    }

    private static function sequence(string $value, string $start): DateTimeImmutable
    {
        [$month, $day] = explode('-', $value, 2);

        return self::next((int) $month, (int) $day, new DateTimeImmutable($start));
    }

    private static function next(int $month, int $day, DateTimeImmutable $start): DateTimeImmutable
    {
        $year = (int) $start->format('Y');
        $candidate = self::clamp($start->setDate($year, $month, 1), $day);

        return $candidate >= $start ? $candidate : self::clamp($start->setDate($year + 1, $month, 1), $day);
    }

    private static function clamp(DateTimeImmutable $month, int $day): DateTimeImmutable
    {
        return $month->modify('+'.(min((int) $month->format('t'), max(1, $day)) - 1).' days');
    }
}
