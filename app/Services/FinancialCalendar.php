<?php

namespace App\Services;

use App\Helpers\FirmDate;
use App\Models\FinancialYear;
use App\Models\Firm;
use App\Models\Period;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class FinancialCalendar
{
    public function ensure(Firm $firm, ?CarbonImmutable $reference = null, int $yearsAhead = 1): array
    {
        return DB::transaction(function () use ($firm, $reference, $yearsAhead): array {
            $firm = Firm::whereKey($firm->id)->lockForUpdate()->firstOrFail();
            $today = $reference ?? FirmDate::today($firm->timezone);
            $month = $firm->fy_start_month ?: 4;
            $last = $today->year - (int) ($today->month < $month) + $yearsAhead;
            $years = FinancialYear::where('firm_id', $firm->id)->with('periods')->orderBy('start_date')->get();
            $first = $years->first()?->start_date->year ?? 2004;
            $indexed = $years->keyBy('label');

            for ($year = $first; $year <= $last; $year++) {
                $start = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'UTC');
                $end = $start->addYear()->subDay();
                $label = $month === 1 ? (string) $year : sprintf('%d-%02d', $year, ($year + 1) % 100);
                $fy = $indexed->get($label) ?? FinancialYear::create([
                    'firm_id' => $firm->id, 'label' => $label, 'start_date' => $start, 'end_date' => $end,
                ])->setRelation('periods', collect());
                $this->generatePeriods($fy, $start, $end);
            }

            return [$first, $last];
        });
    }

    public function currentYear(Firm $firm, ?CarbonImmutable $date = null): ?FinancialYear
    {
        $day = ($date ?? FirmDate::today($firm->timezone))->toDateString();

        return FinancialYear::where('firm_id', $firm->id)->where('start_date', '<=', $day)->where('end_date', '>=', $day)
            ->orderByDesc('start_date')->first();
    }

    public function periods(?string $firmId): Builder
    {
        return Period::whereIn('fy_id', FinancialYear::where('firm_id', $firmId)->select('id'));
    }

    public function findPeriod(Firm $firm, string $kind, CarbonImmutable $date, int $offset = 0): ?Period
    {
        $query = $this->periods($firm->id)->where('kind', $kind)->with('financialYear');
        $day = $date->toDateString();
        $current = (clone $query)->where('start_date', '<=', $day)->where('end_date', '>=', $day)
            ->orderBy('start_date')->orderBy('sequence')->first();
        if (! $current || $offset === 0) {
            return $current;
        }
        if ($offset === PHP_INT_MIN) {
            return null;
        }

        return ($offset < 0
            ? $query->where('end_date', '<', $current->start_date->toDateString())->orderByDesc('start_date')
            : $query->where('start_date', '>', $current->end_date->toDateString())->orderBy('start_date'))
            ->offset(abs($offset) - 1)->first();
    }

    private function generatePeriods(FinancialYear $fy, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $existing = $fy->periods->groupBy('kind')->map(fn ($periods) => $periods->keyBy('sequence'));
        $rows = [];
        $stamp = now()->format('Y-m-d H:i:s.u');
        $record = function (string $kind, int $sequence, string $label, CarbonImmutable $from, CarbonImmutable $to) use ($fy, $existing, $stamp, &$rows): void {
            if (isset($existing[$kind][$sequence])) {
                return;
            }

            $rows[] = [
                'id' => (string) Str::uuid(), 'fy_id' => $fy->id, 'kind' => $kind, 'sequence' => $sequence, 'label' => $label,
                'start_date' => $from->toDateString(), 'end_date' => $to->toDateString(), 'created_at' => $stamp, 'updated_at' => $stamp,
            ];
        };

        $record('year', 1, 'FY '.$fy->label, $start, $end);
        $months = [];
        for ($i = 1; $i <= 12; $i++) {
            $from = $start->addMonths($i - 1);
            $to = $from->endOfMonth();
            $record('month', $i, $from->format('M Y'), $from, $to);
            $stored = $existing['month'][$i] ?? null;
            $months[$i] = [$stored?->start_date ?? $from, $stored?->end_date ?? $to];
        }
        foreach (['quarter' => [3, 'Q'], 'half' => [6, 'H']] as $kind => [$length, $prefix]) {
            for ($i = 1; $i <= intdiv(12, $length); $i++) {
                $record($kind, $i, $prefix.$i.' '.$fy->label, $months[($i - 1) * $length + 1][0], $months[$i * $length][1]);
            }
        }
        if ($rows !== []) {
            Period::insert($rows);
        }
    }
}
