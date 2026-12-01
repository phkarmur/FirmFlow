<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\Firm;
use App\Services\AccountPasswords;
use App\Services\FinancialCalendar;
use Database\Seeders\ServiceCatalogSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class InitializeFirm extends Command
{
    protected $signature = 'firmflow:initialize
        {--firm= : Display name of the firm}
        {--owner= : Full name of the first Superadmin}
        {--email= : Sign-in email for the first Superadmin}';

    protected $description = 'Initialize an empty FirmFlow database with its first firm, branch and Superadmin';

    public function handle(AccountPasswords $passwords, FinancialCalendar $calendar, ServiceCatalogSeeder $catalog): int
    {
        if (Firm::exists()) {
            $this->error('This database already contains a firm.');

            return self::FAILURE;
        }

        $data = [
            'firm' => trim((string) ($this->option('firm') ?? $this->ask('Firm name'))),
            'owner' => trim((string) ($this->option('owner') ?? $this->ask('Superadmin full name'))),
            'email' => mb_strtolower(trim((string) ($this->option('email') ?? $this->ask('Superadmin email')))),
        ];
        $validation = Validator::make($data, [
            'firm' => ['required', 'string', 'max:255'],
            'owner' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:254'],
        ]);
        if ($validation->fails()) {
            foreach ($validation->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $password = (string) $this->secret('Choose a password for the Superadmin', fallback: false);
        if ($errors = $passwords->errors($password, $data['email'])) {
            foreach ($errors as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $initialized = Cache::lock('firmflow.initialize', 120)->block(5, function () use ($data, $passwords, $password, $calendar, $catalog): bool {
            return DB::transaction(function () use ($data, $passwords, $password, $calendar, $catalog): bool {
                if (Firm::exists()) {
                    return false;
                }

                $firm = Firm::create(['name' => $data['firm']])->refresh();
                $branch = $firm->branches()->create(['name' => 'Main Branch', 'code' => 'MAIN', 'is_default' => true]);
                $owner = $firm->users()->make([
                    'full_name' => $data['owner'], 'email' => $data['email'], 'system_role' => UserRole::Superadmin,
                ]);
                $owner->forceFill(['password' => $passwords->make($password), 'is_staff' => true, 'is_superuser' => true])->save();
                $owner->branches()->attach($branch, ['is_default' => true]);
                $calendar->ensure($firm);
                $catalog->run();

                return true;
            });
        });

        if (! $initialized) {
            $this->error('This database already contains a firm.');

            return self::FAILURE;
        }

        $this->info("FirmFlow initialized. Sign in with {$data['email']}.");

        return self::SUCCESS;
    }
}
