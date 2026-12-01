<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\ApiPagination;
use App\Http\Resources\ClientContactResource;
use App\Models\ClientContact;
use App\Policies\ClientPolicy;
use App\Services\ClientDirectory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class ClientContactsController
{
    public function __construct(private readonly ClientDirectory $clients, private readonly ClientPolicy $policy) {}

    public function index(Request $request, ApiPagination $pages): JsonResponse
    {
        $query = $this->query($request)->orderByDesc('is_primary')->orderBy('name')->orderBy('id');

        return response()->json($pages->paginate($request, $query, fn (ClientContact $contact) => new ClientContactResource($contact)));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(new ClientContactResource($this->query($request)->findOrFail($id)));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($this->policy->manage($request->user()), 403);
        $contact = ClientContact::create($this->validate($request));

        return response()->json(new ClientContactResource($contact->refresh()), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        abort_unless($this->policy->manage($request->user()), 403);
        $contact = $this->query($request)->findOrFail($id);
        $contact->update($this->validate($request));

        return response()->json(new ClientContactResource($contact->refresh()));
    }

    public function destroy(Request $request, string $id): Response
    {
        abort_unless($this->policy->manage($request->user()), 403);
        $this->query($request)->findOrFail($id)->delete();

        return response()->noContent();
    }

    private function query(Request $request): Builder
    {
        $actor = $request->user();
        abort_unless($this->policy->viewAny($actor), 403);
        $clientId = $request->query('client_id');

        return ClientContact::whereIn('client_id', $this->clients->visible($actor)->select('id'))
            ->when(is_string($clientId) && $clientId !== '', fn (Builder $query) => $query->where('client_id', $clientId));
    }

    private function validate(Request $request): array
    {
        $presence = $request->isMethod('PATCH') ? 'sometimes' : 'required';
        $data = $request->validate([
            'client' => [$presence, 'required', 'uuid', Rule::exists('clients_client', 'id')->where('firm_id', $request->user()->firm_id)],
            'name' => [$presence, 'required', 'string', 'max:150'],
            'role' => [Rule::in(array_keys(ClientContact::ROLES))],
            'email' => ['nullable', 'email', 'max:254'],
            'phone' => ['nullable', 'string', 'max:25'],
            'is_primary' => ['boolean'],
            'receives_task_emails' => ['boolean'],
        ]);
        if (isset($data['client'])) {
            $data['client_id'] = $data['client'];
            unset($data['client']);
        }
        foreach (['email', 'phone'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] ??= '';
            }
        }

        return $data;
    }
}
