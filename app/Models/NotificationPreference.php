<?php

namespace App\Models;

final class NotificationPreference extends BaseModel
{
    protected $table = 'notifications_notificationpreference';

    protected $fillable = ['user_id', 'email_enabled', 'in_app_enabled', 'digest_enabled'];

    protected $attributes = ['email_enabled' => true, 'in_app_enabled' => true, 'digest_enabled' => true];

    protected function casts(): array
    {
        return ['email_enabled' => 'boolean', 'in_app_enabled' => 'boolean', 'digest_enabled' => 'boolean'];
    }
}
