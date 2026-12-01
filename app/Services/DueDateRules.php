<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

final class DueDateRules
{
    public const KINDS = ['fixed_day_after_period_end', 'fixed_date', 'per_period_sequence', 'days_after_creation', 'none'];

    public function normalize(mixed $rule): array
    {
        if ($rule === null || $rule === []) {
            return [];
        }
        $kind = is_array($rule) ? ($rule['kind'] ?? null) : null;
        if (! in_array($kind, self::KINDS, true)) {
            throw ValidationException::withMessages(['default_due_rule' => 'kind must be one of: '.implode(', ', self::KINDS).'.']);
        }

        $values = match ($kind) {
            'fixed_day_after_period_end' => ['day' => $rule['day'] ?? 20, 'months_after' => $rule['months_after'] ?? 1],
            'fixed_date' => ['month' => $rule['month'] ?? null, 'day' => $rule['day'] ?? null],
            'per_period_sequence' => ['dates' => $rule['dates'] ?? []],
            'days_after_creation' => ['days' => $rule['days'] ?? 15],
            default => [],
        };
        $checks = [
            'day' => 'required|integer|between:1,31',
            'month' => 'required|integer|between:1,12',
            'months_after' => 'required|integer|between:0,12',
            'days' => 'required|integer|between:0,3650',
            'dates' => 'required|array|min:1',
        ];
        $invalid = Validator::make($values, array_intersect_key($checks, $values))->fails();
        if (! $invalid && $kind === 'per_period_sequence') {
            $dates = [];
            foreach ($values['dates'] as $sequence => $date) {
                if (! ctype_digit((string) $sequence) || $sequence < 1 || $sequence > 12
                    || ! is_string($date) || ! preg_match('/\A(0?[1-9]|1[0-2])-(0?[1-9]|[12][0-9]|3[01])\z/', $date, $parts)) {
                    $invalid = true;
                    break;
                }
                $dates[(int) $sequence] = sprintf('%02d-%02d', $parts[1], $parts[2]);
            }
            $values['dates'] = $dates;
        }
        if ($invalid) {
            throw ValidationException::withMessages(['default_due_rule' => "Values for \"{$kind}\" are not valid. Check day / month numbers."]);
        }

        return ['kind' => $kind] + array_map(fn ($value) => is_array($value) ? $value : (int) $value, $values);
    }

    public function calculate(
        array $rule,
        CarbonImmutable $today,
        ?CarbonImmutable $periodStart = null,
        ?CarbonImmutable $periodEnd = null,
        ?int $sequence = null,
        ?CarbonImmutable $yearEnd = null,
    ): array {
        $kind = $rule['kind'] ?? 'days_after_creation';
        $end = $periodEnd ?? $yearEnd;
        try {
            return match ($kind) {
                'fixed_day_after_period_end' => $end
                    ? [$this->clamp($end->startOfMonth()->addMonths((int) ($rule['months_after'] ?? 1)), (int) ($rule['day'] ?? 20)), "{$kind} from period end {$end->toDateString()}"]
                    : [$today->addDays(15), "fallback: rule {$kind} not applicable"],
                'fixed_date' => [
                    $this->nextDate((int) ($rule['month'] ?? 7), (int) ($rule['day'] ?? 31), $yearEnd?->addDay() ?? $today),
                    $yearEnd ? "{$kind} after FY end {$yearEnd->toDateString()}" : "{$kind} from today (no FY)",
                ],
                'per_period_sequence' => isset($rule['dates'][$sequence]) && $periodStart
                    ? [$this->sequenceDate($rule['dates'][$sequence], $periodStart), "{$kind} seq {$sequence}"]
                    : [$today->addDays(15), "fallback: rule {$kind} not applicable"],
                'days_after_creation' => [$today->addDays((int) ($rule['days'] ?? 15)), $kind],
                default => [$today->addDays(15), "fallback: rule {$kind} not applicable"],
            };
        } catch (Throwable) {
            return [$today->addDays(15), 'fallback: bad rule'];
        }
    }

    private function sequenceDate(string $value, CarbonImmutable $start): CarbonImmutable
    {
        [$month, $day] = explode('-', $value, 2);

        return $this->nextDate((int) $month, (int) $day, $start);
    }

    private function nextDate(int $month, int $day, CarbonImmutable $start): CarbonImmutable
    {
        $next = $this->clamp($start->setDate($start->year, $month, 1), $day);

        return $next >= $start ? $next : $this->clamp($start->setDate($start->year + 1, $month, 1), $day);
    }

    private function clamp(CarbonImmutable $month, int $day): CarbonImmutable
    {
        return $month->setDay(min($day, $month->daysInMonth));
    }
}
