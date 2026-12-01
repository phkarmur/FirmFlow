<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

final class ClientGroup extends BaseModel
{
    protected $table = 'clients_clientgroup';

    protected $fillable = ['firm_id', 'name'];

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }
}
