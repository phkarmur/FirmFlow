<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ClientContact extends BaseModel
{
    public const ROLES = [
        'owner' => 'Owner / Proprietor',
        'director' => 'Director / Partner',
        'accountant' => 'Accountant / Manager',
        'other' => 'Other',
    ];

    protected $table = 'clients_clientcontact';

    protected $fillable = ['client_id', 'name', 'role', 'email', 'phone', 'is_primary', 'receives_task_emails'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'receives_task_emails' => 'boolean'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
