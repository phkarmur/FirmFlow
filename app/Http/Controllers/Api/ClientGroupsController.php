<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\ApiPagination;
use App\Models\ClientGroup;
use App\Policies\ClientPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class ClientGroupsController
{
    public function __construct(private readonly ClientPolicy $policy) {}

    public function index(Request $request, ApiPagination $pages): JsonResponse
    {
        $query = $this->query($request)->withCount('clients')->orderBy('name')->orderBy('id');

        return response()->json($pages->paginate($request, $query, $this->serialize(...)));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json($this->serialize($this->query($request)->findOrFail($id)->loadCount('clients')));
    }

    public function store(Request $request): JsonResponse
    {
        $firmId = $request->user()->firm_id;
        $query = $this->query($request);
        $group = $query->create(['firm_id' => $firmId, ...$this->validate($request)]);

        return response()->json($this->serialize($group->loadCount('clients')), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $group = $this->query($request)->findOrFail($id);
        $group->update($this->validate($request, $group));

        return response()->json($this->serialize($group->loadCount('clients')));
    }

    public function destroy(Request $request, string $id): Response
    {
        $this->query($request)->findOrFail($id)->delete();

        return response()->noContent();
    }

    private function query(Request $request): Builder
    {
        abort_unless($this->policy->manage($request->user()), 403);

        return ClientGroup::where('firm_id', $request->user()->firm_id);
    }

    private function validate(Request $request, ?ClientGroup $group = null): array
    {
        $unique = Rule::unique('clients_clientgroup', 'name')->where('firm_id', $request->user()->firm_id);
        if ($group) {
            $unique->ignore($group);
        }

        return $request->validate(['name' => [$request->isMethod('PATCH') ? 'sometimes' : 'required', 'required', 'string', 'max:150', $unique]]);
    }

    private function serialize(ClientGroup $group): array
    {
        return $group->only(['id', 'name']) + [
            'client_count' => $group->clients_count,
            'created_at' => $group->created_at->toISOString(),
        ];
    }
}
