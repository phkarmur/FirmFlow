<p>Delete <strong>{{ $client->name }}</strong>?</p>
<p class="muted">Clients with associated tasks must be deactivated from their details.</p>
<form class="settings-form" method="post" action="{{ route('api.clients.destroy', $client->id) }}" data-api-form data-method="DELETE" data-workbench-close data-redirect="{{ route('clients.index') }}">
    <x-button>Delete client</x-button>
    <p role="status" data-form-status></p>
</form>
