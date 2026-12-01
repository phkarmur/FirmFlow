<?php

namespace App\Console\Commands;

use App\Services\PracticeBackup;
use Illuminate\Console\Command;
use RuntimeException;

final class RestorePracticeBackup extends Command
{
    protected $signature = 'firmflow:restore-backup {archive}
        {--verify : Verify the archive only}
        {--yes : Restore into the configured empty MySQL database}
        {--public-media= : Existing empty directory for public media}
        {--private-media= : Existing empty directory for private media}';

    protected $description = 'Verify a FirmFlow backup or restore it into isolated empty targets';

    public function handle(PracticeBackup $backup): int
    {
        $archive = $this->argument('archive');
        try {
            if ($this->option('verify') || ! $this->option('yes')) {
                $backup->verify($archive);
                $this->info('Backup checksums verified.');

                return self::SUCCESS;
            }

            $publicMedia = $this->option('public-media');
            $privateMedia = $this->option('private-media');
            if (! $publicMedia || ! $privateMedia) {
                $this->error('Specify both --public-media and --private-media.');

                return self::INVALID;
            }

            $backup->restore($archive, $publicMedia, $privateMedia);
            $this->info('Backup restored. Run php artisan migrate for the restored environment before starting services.');

            return self::SUCCESS;
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
