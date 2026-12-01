<?php

namespace App\Http\Resources;

use App\Models\Client;
use App\Services\ClientIdentifiers;
use App\Services\PanEncryption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ClientResource extends JsonResource
{
    public function __construct(Client $resource, private readonly string $representation = 'detail')
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $client = $this->resource;
        $basic = $client->only(['id', 'name', 'client_type', 'pan_masked', 'is_active']);
        if ($this->representation === 'picker') {
            return $basic;
        }

        $summary = $basic + $client->only(['gstin', 'email', 'phone', 'state_code', 'is_blocked_for_new_tasks']) + [
            'client_group' => $client->client_group_id,
            'group_name' => $client->group?->name ?? '',
            'created_at' => $client->created_at->toISOString(),
        ];

        if ($this->representation === 'list') {
            return $summary;
        }

        $pan = app(PanEncryption::class)->decrypt($client->pan_encrypted);

        return $summary + $client->only(['tan', 'cin', 'address', 'notes']) + [
            'pan_warning' => app(ClientIdentifiers::class)->warning($pan, $client->client_type),
            'contacts' => ClientContactResource::collection($client->contacts),
            'updated_at' => $client->updated_at->toISOString(),
        ];
    }
}
