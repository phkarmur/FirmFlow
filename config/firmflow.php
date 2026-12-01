<?php

return [
    'default_firm_timezone' => 'Asia/Kolkata',
    'pan_key' => env('PAN_ENCRYPTION_KEY'),
    'auth' => [
        'max_failures' => (int) env('LOGIN_MAX_FAILURES', 10),
        'max_failures_per_ip' => (int) env('LOGIN_MAX_FAILURES_PER_IP', 50),
        'lockout_minutes' => (int) env('LOGIN_LOCKOUT_MINUTES', 15),
        'reset_requests_per_hour' => (int) env('PASSWORD_RESET_MAX_PER_HOUR', 5),
        'session_hours' => (int) env('SESSION_HOURS', 12),
    ],
    'backup' => [
        'daily' => env('FIRMFLOW_BACKUP_DAILY', false),
        'directory' => env('FIRMFLOW_BACKUP_DIRECTORY', storage_path('app/backups')),
        'mysqldump' => env('FIRMFLOW_MYSQLDUMP', 'mysqldump'),
        'mysql' => env('FIRMFLOW_MYSQL', 'mysql'),
        'keep' => env('FIRMFLOW_BACKUP_KEEP', 14),
    ],
    'operations' => [
        'administrators' => array_values(array_filter(array_map('trim', explode(',', (string) env('FIRMFLOW_OPERATIONS_ADMINS', ''))))),
        'delegates' => array_values(array_filter(array_map('trim', explode(',', (string) env('FIRMFLOW_OPERATIONS_DELEGATES', ''))))),
    ],
    'notifications' => ['async' => env('NOTIFY_EMAIL_ASYNC', false)],
    'health' => [
        'check_redis' => env('HEALTH_CHECK_REDIS', env('QUEUE_CONNECTION') === 'redis'),
        'require_redis' => env('HEALTH_REQUIRE_REDIS', env('QUEUE_CONNECTION') === 'redis'),
    ],
];
