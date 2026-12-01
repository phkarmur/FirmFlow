<?php

namespace App\Console\Commands;

use App\Models\Firm;
use App\Services\FinancialCalendar;
use App\Services\StructuredLog;
use Illuminate\Console\Command;

final class EnsureFinancialYears extends Command
{
    protected $signature = 'firmflow:ensure-financial-years';

    protected $description = 'Ensure financial periods exist through next financial year for each firm';

    public function handle(FinancialCalendar $calendar, StructuredLog $log): int
    {
        Firm::query()->each(function (Firm $firm) use ($calendar, $log): void {
            [$start, $end] = $calendar->ensure($firm);
            $log->event('fy.ensure', 'Firm', $firm->id, detail: ['first_start_year' => $start, 'last_start_year' => $end]);
        });

        return self::SUCCESS;
    }
}
