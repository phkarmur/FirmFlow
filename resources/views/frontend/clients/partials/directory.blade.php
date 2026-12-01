<div data-directory-total="{{ $clients->total() }}">
    @if ($clients->isEmpty())
        <x-theme::card class="directory-empty">
            <x-theme::icon name="Users" />
            <h2>No matching clients found</h2>
            <p class="muted">Try adjusting your search query or entity filter.</p>
        </x-theme::card>
    @else
        <x-theme::table class="directory-table">
            <thead><tr>
                <th scope="col">Client Legal Name</th><th scope="col">Entity Type</th><th scope="col">PAN (Masked)</th>
                <th scope="col">GSTIN</th><th scope="col">Contact</th><th scope="col">State</th>
                @if ($canManage)<th scope="col">Actions</th>@endif
            </tr></thead>
            <tbody>
                @foreach ($clients as $client)
                    <tr>
                        <td><a href="{{ route('clients.show', $client->id) }}" data-open-dialog="client-details" data-dialog-title="{{ $client->name }}">{{ $client->name }}</a>
                            @unless ($client->is_active)<x-badge>Inactive</x-badge>@endunless
                            @if ($client->is_blocked_for_new_tasks)<x-badge>Blocked</x-badge>@endif</td>
                        <td><x-badge>{{ ucfirst($client->client_type) }}</x-badge></td>
                        <td>@if ($client->pan_masked)<code>{{ $client->pan_masked }}</code>@else<i class="muted">Not provided</i>@endif</td>
                        <td>@if ($client->gstin)<code>{{ $client->gstin }}</code>@else — @endif</td>
                        <td>{{ $client->email ?: '—' }}<br><small>{{ $client->phone }}</small></td>
                        <td>{{ $client->state_code ?: '—' }}</td>
                        @if ($canManage)
                            <td class="directory-row-actions">
                                @if ($client->pan_masked)<a class="secondary-link" href="{{ route('clients.reveal', $client->id) }}" data-open-dialog="client-reveal">Reveal PAN</a>@endif
                                <a href="{{ route('clients.delete', $client->id) }}" data-open-dialog="client-delete" aria-label="Delete {{ $client->name }}">Delete</a>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
            <x-slot:footer>
                <div class="directory-footer">
                    <span>Showing {{ $clients->firstItem() }}–{{ $clients->lastItem() }} of {{ $clients->total() }} clients</span>
                    <span data-directory-pagination>
                        <x-theme::pagination :pages="$clients" label="Client pages" />
                    </span>
                    <span>All PANs are AES-256 encrypted at rest</span>
                </div>
            </x-slot:footer>
        </x-theme::table>
    @endif
</div>
