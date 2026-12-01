<?php

namespace App\Models;

use App\Services\PanEncryption;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Client extends BaseModel
{
    public const TYPES = [
        'individual' => 'Individual', 'huf' => 'HUF', 'partnership' => 'Partnership Firm', 'llp' => 'LLP',
        'company' => 'Company (Pvt/Public)', 'trust' => 'Trust', 'aop' => 'AOP / BOI', 'other' => 'Other',
    ];

    protected $table = 'clients_client';

    protected $hidden = ['pan_encrypted', 'pan_hash'];

    protected $fillable = [
        'firm_id', 'name', 'client_group_id', 'client_type', 'gstin', 'tan', 'cin',
        'email', 'phone', 'address', 'state_code', 'is_active', 'is_blocked_for_new_tasks', 'notes',
    ];

    protected $attributes = ['pan_encrypted' => '', 'address' => '', 'notes' => ''];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_blocked_for_new_tasks' => 'boolean'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ClientGroup::class, 'client_group_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(ClientContact::class)->orderByDesc('is_primary')->orderBy('name');
    }

    public function setPan(string $pan, PanEncryption $encryption): void
    {
        $this->pan_encrypted = $encryption->encrypt($pan);
        $this->pan_masked = $encryption->mask($pan);
        $this->pan_hash = $encryption->blindIndex($pan);
    }
}
