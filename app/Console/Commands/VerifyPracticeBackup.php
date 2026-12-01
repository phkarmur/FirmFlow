<?php

namespace App\Console\Commands;

use App\Services\PracticeBackup;
use Illuminate\Console\Command;
use RuntimeException;

final class VerifyPracticeBackup extends Command
{
    protected $signature = 'firmflow:verify-backup {archive}';

    protected $description = 'Verify the backup manifest and archive checksums';

    public function handle(PracticeBackup $backup): int
    {
        try {
            $backup->verify($this->argument('archive'));
            $this->info('Backup checksums verified.');

            return self::SUCCESS;
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
