<?php

use App\Models\Notification;
use App\Services\FirmNotifications;
use App\Services\PracticeDigest;
use App\Services\StructuredLog;
use Illuminate\Support\Facades\Artisan;

Artisan::command('firmflow:send-due-reminders', function (PracticeDigest $digest, FirmNotifications $notifications) {
    $digest->reminders($notifications);
})->purpose('Send a summary of due and overdue tasks to each assignee');

Artisan::command('firmflow:send-daily-digest', function (PracticeDigest $digest, StructuredLog $log) {
    $digest->send($log);
})->purpose('Email the daily practice digest to active administrators');

Artisan::command('firmflow:purge-notifications', function () {
    Notification::where('created_at', '<', now()->subDays(180))->delete();
})->purpose('Prune expired notifications');
