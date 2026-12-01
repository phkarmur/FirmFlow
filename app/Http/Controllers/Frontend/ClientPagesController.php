<?php

namespace App\Http\Controllers\Frontend;

use App\Models\Client;
use App\Models\ClientContact;
use App\Models\ClientGroup;
use App\Models\User;
use App\Policies\ClientPolicy;
use App\Services\ClientDirectory;
use App\Services\ClientIdentifiers;
use App\Services\PanEncryption;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ClientPagesController
{
    public function __construct(private readonly ClientDirectory $clients, private readonly ClientPolicy $policy) {}

    public function index(Request $request): View
    {
        $actor = $request->user();
        abort_unless($this->policy->viewAny($actor), 403);
        $query = $this->clients->filter($this->clients->visible($actor), $request);

        return view($request->query('fragment') === 'directory' ? 'frontend.clients.partials.directory' : 'frontend.clients.index', [
            'clients' => $query->paginate(50)->appends($request->except('fragment')),
            'groups' => $this->groups($actor),
            'canManage' => $this->policy->manage($actor),
            'types' => Client::TYPES,
        ]);
    }

    public function show(Request $request, string $id): View
    {
        $actor = $request->user();
        $client = $this->find($actor, $id);

        return view($request->boolean('fragment') ? 'frontend.clients.partials.detail' : 'frontend.clients.show', [
            'client' => $client,
            'types' => Client::TYPES,
            'groups' => $this->groups($actor),
            'contactRoles' => ClientContact::ROLES,
            'summary' => $this->clients->summary($client, $actor),
            'panWarning' => app(ClientIdentifiers::class)->warning(app(PanEncryption::class)->decrypt($client->pan_encrypted), $client->client_type),
            'canManage' => $this->policy->manage($actor),
            'breadcrumbs' => ['Clients' => route('clients.index'), $client->name => null],
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($this->policy->manage($request->user()), 403);

        return $request->boolean('fragment')
            ? view('frontend.clients.partials.create-form', ['types' => Client::TYPES])
            : $this->form($request->user());
    }

    public function edit(Request $request, string $id): View
    {
        abort_unless($this->policy->manage($request->user()), 403);

        return $this->form($request->user(), $this->find($request->user(), $id));
    }

    public function groupsPage(Request $request): View
    {
        abort_unless($this->policy->manage($request->user()), 403);
        $view = $request->boolean('fragment') ? 'partials.groups' : 'action';

        return view('frontend.clients.'.$view, [
            'groups' => $this->groups($request->user()),
            'actionView' => 'groups',
            'heading' => 'Client groups',
        ]);
    }

    public function reveal(Request $request, string $id): View
    {
        abort_unless($this->policy->manage($request->user()), 403);
        $client = $this->find($request->user(), $id);
        $view = $request->boolean('fragment') ? 'partials.reveal' : 'action';

        return view('frontend.clients.'.$view, [
            'client' => $client,
            'actionView' => 'reveal',
            'heading' => 'Admin PAN Decryption',
        ]);
    }

    public function deletePage(Request $request, string $id): View
    {
        abort_unless($this->policy->manage($request->user()), 403);
        $view = $request->boolean('fragment') ? 'partials.delete' : 'action';

        return view('frontend.clients.'.$view, [
            'client' => $this->find($request->user(), $id),
            'actionView' => 'delete',
            'heading' => 'Delete client',
        ]);
    }

    private function form(User $actor, ?Client $client = null): View
    {
        return view($client ? 'frontend.clients.edit' : 'frontend.clients.create', [
            'client' => $client,
            'types' => Client::TYPES,
            'groups' => $this->groups($actor),
            'breadcrumbs' => ['Clients' => route('clients.index'), $client ? 'Edit client' : 'New client' => null],
        ]);
    }

    private function find(User $actor, string $id): Client
    {
        abort_unless($this->policy->viewAny($actor), 403);

        return $this->clients->visible($actor)->with(['group', 'contacts'])->findOrFail($id);
    }

    private function groups(User $actor)
    {
        return $this->policy->manage($actor)
            ? ClientGroup::where('firm_id', $actor->firm_id)->orderBy('name')->get()
            : collect();
    }
}
