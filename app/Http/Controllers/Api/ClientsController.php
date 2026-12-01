<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\ApiPagination;
use App\Http\Resources\ClientResource;
use App\Models\Client;
use App\Policies\ClientPolicy;
use App\Services\AuditTrail;
use App\Services\ClientDirectory;
use App\Services\ClientSpreadsheet;
use App\Services\PanEncryption;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class ClientsController
{
    public function __construct(private readonly ClientDirectory $clients, private readonly ClientPolicy $policy) {}

    public function index(Request $request, ApiPagination $pages): JsonResponse
    {
        abort_unless($this->policy->viewAny($request->user()), 403);
        $picker = $request->query('picker') === 'true';
        $query = $this->clients->filter($this->clients->visible($request->user(), $picker), $request);

        return response()->json($pages->paginate($request, $query, fn (Client $client) => new ClientResource($client, $picker ? 'picker' : 'list')));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(new ClientResource($this->find($request, $id)));
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($this->policy->manage($actor), 403);
        $client = $this->clients->save($actor, $this->attributes($request, true), $request);
        $data = (new ClientResource($client))->resolve($request);
        if ($client->phone !== '') {
            $duplicate = Client::where('firm_id', $actor->firm_id)->whereKeyNot($client->id)
                ->whereRaw('lower(name) = ?', [mb_strtolower($client->name)])->where('phone', $client->phone)->orderBy('name')->first();
            if ($duplicate) {
                $data['warnings'] = ["Possible duplicate of existing client \"{$duplicate->name}\" (same name and phone)."];
            }
        }

        return response()->json($data, 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $actor = $request->user();
        abort_unless($this->policy->manage($actor), 403);
        $data = $this->attributes($request, $request->isMethod('PUT'));

        return DB::transaction(function () use ($request, $id, $actor, $data): JsonResponse {
            $actor->firm()->lockForUpdate()->firstOrFail();
            $client = $this->clients->visible($actor)->lockForUpdate()->findOrFail($id);
            $deactivating = $client->is_active && array_key_exists('is_active', $data) && ! (bool) $data['is_active'];
            if ($deactivating && ! $request->boolean('confirm_deactivate')) {
                $tasks = $this->clients->openTasks($client);
                if ($tasks && ($count = $tasks->count()) > 0) {
                    return response()->json([
                        'error' => "{$client->name} has {$count} open task(s). Confirm to deactivate anyway.",
                        'open_tasks' => $tasks->limit(50)->get(['id', 'task_number', 'title']),
                        'requires_confirmation' => true,
                    ], 409);
                }
            }

            return response()->json(new ClientResource($this->clients->save($actor, $data, $request, $client)));
        });
    }

    public function destroy(Request $request, string $id): Response
    {
        abort_unless($this->policy->manage($request->user()), 403);
        $count = $this->clients->delete($this->find($request, $id), $request);

        return $count > 0
            ? response()->json(['error' => "Client has {$count} associated tasks and cannot be deleted. Deactivate instead."], 400)
            : response()->noContent();
    }

    public function summary(Request $request, string $id): JsonResponse
    {
        return response()->json($this->clients->summary($this->find($request, $id), $request->user()));
    }

    public function revealPan(Request $request, string $id, PanEncryption $pan, AuditTrail $audit): JsonResponse
    {
        abort_unless($this->policy->manage($request->user()), 403);
        $client = $this->find($request, $id);
        $reason = $request->string('reason')->trim()->toString();
        if (mb_strlen($reason) < 3) {
            return response()->json(['error' => 'A valid reason (minimum 3 characters) is required to reveal full PAN.'], 400);
        }
        $clear = $pan->decrypt($client->pan_encrypted);
        if ($clear === '') {
            return response()->json(['error' => 'No PAN on record for this client.'], 404);
        }

        $redacted = preg_replace('/[A-Z]{5}[0-9]{4}[A-Z]/i', '[redacted]', $reason);
        $audit->record($client->firm_id, 'client.pan_revealed', 'Client', $client->id, newValue: ['reason' => $redacted], request: $request);

        return response()->json(['pan' => $clear, 'name' => $client->name])->header('Cache-Control', 'no-store');
    }

    public function import(Request $request, ClientSpreadsheet $sheet): JsonResponse
    {
        $actor = $request->user();
        abort_unless($this->policy->manage($actor), 403);
        if (! $request->hasFile('file')) {
            return response()->json(['error' => 'Please upload a spreadsheet file.'], 400);
        }
        $data = $request->validate(['file' => ['file', 'max:'.(1024 * $actor->firm->max_upload_mb)]]);

        return response()->json($sheet->import($actor, $data['file']));
    }

    public function template(Request $request): Response
    {
        abort_unless($this->policy->manage($request->user()), 403);

        return response()->streamDownload(function (): void {
            $stream = fopen('php://output', 'wb');
            foreach (ClientSpreadsheet::TEMPLATE as $line) {
                fputcsv($stream, $line, escape: '', eol: "\r\n");
            }
            fclose($stream);
        }, 'clients_import_template.csv', ['Content-Type' => 'text/csv']);
    }

    private function find(Request $request, string $id): Client
    {
        abort_unless($this->policy->viewAny($request->user()), 403);

        return $this->clients->visible($request->user())->with(['group', 'contacts'])->findOrFail($id);
    }

    private function attributes(Request $request, bool $requireName): array
    {
        $values = $request->validate([
            'name' => [$requireName ? 'required' : 'sometimes', 'required', 'string', 'max:255'],
            'client_group' => ['nullable', 'uuid', Rule::exists('clients_clientgroup', 'id')->where('firm_id', $request->user()->firm_id)],
            'client_type' => [Rule::in(array_keys(Client::TYPES))],
            'pan' => ['nullable', 'string', 'max:10'],
            'remove_pan' => ['boolean'],
            'gstin' => ['nullable', 'string', 'max:15'],
            'tan' => ['nullable', 'string', 'max:10'],
            'cin' => ['nullable', 'string', 'max:21'],
            'email' => ['nullable', 'email', 'max:254'],
            'phone' => ['nullable', 'string', 'max:25'],
            'address' => ['nullable', 'string'],
            'state_code' => ['nullable', 'string', 'max:2'],
            'is_active' => ['boolean'],
            'is_blocked_for_new_tasks' => ['boolean'],
            'notes' => ['nullable', 'string'],
        ]);
        if (array_key_exists('client_group', $values)) {
            $values['client_group_id'] = $values['client_group'];
            unset($values['client_group']);
        }
        foreach (['pan', 'gstin', 'tan', 'cin', 'email', 'phone', 'address', 'state_code', 'notes'] as $field) {
            if (array_key_exists($field, $values)) {
                $values[$field] ??= '';
            }
        }

        return $values;
    }
}
