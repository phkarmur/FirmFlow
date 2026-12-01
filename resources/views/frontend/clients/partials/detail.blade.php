<div data-client-tabs>
    <nav class="task-tab-list" aria-label="Client information">
        <a href="#client-panel-details" data-client-tab="details">Details</a>
        <a href="#client-panel-contacts" data-client-tab="contacts">Contacts ({{ $client->contacts->count() }})</a>
        <a href="#client-panel-tasks" data-client-tab="tasks">Tasks</a>
    </nav>
<section id="client-panel-details" data-client-panel="details">
    @if ($panWarning)<p class="workbench-warning">{{ $panWarning }}</p>@endif
    @if ($canManage)
        <form class="settings-form client-detail-form" method="post" action="{{ route('api.clients.update', $client->id) }}" data-api-form data-method="PATCH" data-reload>
            @include('frontend.clients.partials.form')
            <x-button>Save</x-button>
            <p role="status" data-form-status></p>
        </form>
    @else
        <dl class="detail-list">
            @foreach (['Name' => $client->name, 'Client type' => $types[$client->client_type] ?? $client->client_type, 'Group' => $client->group?->name, 'PAN' => $client->pan_masked, 'GSTIN' => $client->gstin, 'TAN' => $client->tan, 'CIN' => $client->cin, 'Email' => $client->email, 'Phone' => $client->phone, 'Address' => $client->address, 'State code' => $client->state_code, 'Notes' => $client->notes] as $label => $value)
                <div><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>
            @endforeach
        </dl>
    @endif
</section>
    <section id="client-panel-contacts" data-client-panel="contacts">
        @forelse ($client->contacts as $contact)
            <details>
                <summary>{{ $contact->name }} @if($contact->is_primary) · Primary @endif</summary>
                <p>{{ $contactRoles[$contact->role] ?? $contact->role }} · {{ $contact->email ?: '—' }} · {{ $contact->phone ?: '—' }}</p>
                @if ($canManage)
                    <form class="settings-form" action="{{ route('api.clients.contacts.update', $contact->id) }}" method="post" data-api-form data-reload data-method="PATCH">
                        @include('frontend.clients.partials.contact-form', ['contact' => $contact, 'fieldPrefix' => $contact->id.'-'])
                        <x-button>Save contact</x-button>
                        <p role="status" data-form-status></p>
                    </form>
                    <form class="settings-form" action="{{ route('api.clients.contacts.destroy', $contact->id) }}" method="post" data-api-form data-method="DELETE" data-reload data-confirm="Remove this contact?">
                        <x-button>Remove contact</x-button>
                        <p role="status" data-form-status></p>
                    </form>
                @endif
            </details>
        @empty
            <p>No contacts yet.</p>
        @endforelse
        @if ($canManage)
            <details>
                <summary>+ Contact</summary>
                <form class="settings-form" action="{{ route('api.clients.contacts.store') }}" method="post" data-api-form data-reload>
                    <input type="hidden" name="client" value="{{ $client->id }}">
                    @include('frontend.clients.partials.contact-form', ['contact' => null, 'fieldPrefix' => 'new-', 'primaryDefault' => $client->contacts->isEmpty()])
                    <x-button>Add contact</x-button>
                    <p role="status" data-form-status></p>
                </form>
            </details>
        @endif
    </section>
    <section id="client-panel-tasks" data-client-panel="tasks">
        <p>{{ $summary['open_tasks'] }} open · {{ $summary['overdue'] }} overdue</p>
        @if ($summary['by_fy'])
            <table>
                <thead><tr><th scope="col">Financial year</th><th scope="col">Total</th><th scope="col">Pending</th><th scope="col">Completed</th><th scope="col">Unbilled</th></tr></thead>
                <tbody>
                    @foreach ($summary['by_fy'] as $year)
                        <tr><th scope="row">{{ $year['fy__label'] }}</th><td>{{ $year['total'] }}</td><td>{{ $year['pending'] }}</td><td>{{ $year['completed'] }}</td><td>{{ $year['unbilled'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <p class="muted">No tasks.</p>
        @endif
        <a href="{{ route('tasks.index', ['client' => $client->id]) }}">Open this client's tasks</a>
    </section>
</div>
