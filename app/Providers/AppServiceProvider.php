<?php

namespace App\Providers;

use App\Events\FirmNotificationRequested;
use App\Events\TaskActivity;
use App\Services\FirmNotifications;
use App\Services\OperationsSchedules;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(TaskActivity::class, fn (TaskActivity $event) => app(FirmNotifications::class)->fromTask($event));
        Event::listen(FirmNotificationRequested::class, fn (FirmNotificationRequested $event) => app(FirmNotifications::class)->fromFirm($event));
        Blade::anonymousComponentPath(resource_path('views/themes/'.config('theme.name').'/components'), 'theme');
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => app(OperationsSchedules::class)->register($schedule));
    }
}
