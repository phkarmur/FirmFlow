<?php

namespace App\Console\Commands;

use App\Services\RecurringBatches;
use Illuminate\Console\Command;

final class RunScheduledBatches extends Command
{
    protected $signature = 'firmflow:run-scheduled-batches';

    protected $description = 'Commit due recurring batches for their target financial periods';

    public function handle(RecurringBatches $batches): int
    {
        $this->info('Processed '.$batches->scheduled().' batch(es).');

        return self::SUCCESS;
    }
}
