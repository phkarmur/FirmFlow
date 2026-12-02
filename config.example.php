<?php

declare(strict_types=1);

return [
    'host' => '127.0.0.1',
    'port' => 3306,
    'socket' => '',
    'database' => 'firmflow_core',
    'user' => 'firmflow',
    'password' => '',
    'base_path' => '',
    'app_url' => 'https://firmflow.example.com',
    'secure_cookies' => true,
    'from_email' => '',
    'pan_key' => '',
    'private_storage' => __DIR__.'/storage/private',
    'public_media' => __DIR__.'/storage/public',
    'daily_backup' => false,
    'backup_directory' => __DIR__.'/storage/backups',
    'backup_keep' => 14,
    'operations_administrators' => [],
    'operations_delegates' => [],
];
