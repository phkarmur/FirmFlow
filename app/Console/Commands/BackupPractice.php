<?php

namespace App\Console\Commands;

use App\Services\PracticeBackup;
use Illuminate\Console\Command;
use RuntimeException;

final class BackupPractice extends Command
{
    protected $signature = 'firmflow:backup {--dir=} {--keep= : Retain this many complete archives, or 0 for unlimited}';

    protected $description = 'Archive the MySQL database and both media disks';

    public function handle(PracticeBackup $backup): int
    {
        $keep = filter_var($this->option('keep') ?? config('firmflow.backup.keep'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($keep === false) {
            $this->error('Set backup retention to a non-negative whole number.');

            return self::INVALID;
        }
        try {
            $directory = $this->option('dir') ?: config('firmflow.backup.directory');
            $path = $backup->create($directory);
            $this->info('Backup written: '.$path);
            if ($keep > 0) {
                $backup->retain($directory, $keep);
            }

            return self::SUCCESS;
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
