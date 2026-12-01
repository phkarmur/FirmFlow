@extends('layouts.frontend')
@section('title', 'Clients Directory')
@section('content')
    <div class="page-heading workbench-heading">
        <div>
            <h1>Clients Directory</h1>
            <p class="muted">Manage practice clients, AES-256 masked PANs, GSTINs, and compliance contacts.</p>
        </div>
        @if ($canManage)
            <div class="workbench-actions">
                <a class="secondary-link" href="{{ route('clients.groups') }}" data-open-dialog="client-groups">Groups</a>
                <button type="button" class="secondary-link" data-open-dialog="client-import">Import CSV</button>
                <a class="action-link" href="{{ route('clients.create') }}" data-open-dialog="client-create">+ New Client</a>
            </div>
        @endif
    </div>
    <form class="workspace-panel client-directory-filter" method="get" action="{{ route('clients.index') }}" data-client-filter>
        <label class="client-search">
            <span class="visually-hidden">Search clients</span>
            <x-theme::icon name="Search" />
            <input name="search" type="search" placeholder="Search client name, GSTIN, email, phone or full PAN" autocomplete="off" value="{{ request()->string('search') }}">
        </label>
        <label class="client-type-filter">Entity
            <select name="client_type">
                <option value="">All Entity Types</option>
                @foreach ($types as $value => $label)
                    <option value="{{ $value }}" @selected(request('client_type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <span data-client-count>{{ $clients->total() }} {{ Str::plural('client', $clients->total()) }}</span>
        <noscript><button type="submit">Apply</button></noscript>
    </form>
    <p class="visually-hidden" role="status" data-directory-status></p>
    <div data-client-directory>
        @include('frontend.clients.partials.directory')
    </div>
    <x-workbench-dialog id="client-details" heading="Client details" class="workbench-wide" />
    @if ($canManage)
        <x-workbench-dialog id="client-groups" heading="Client groups" />
        <x-workbench-dialog id="client-create" heading="New Client Registration" />
        <x-workbench-dialog id="client-reveal" heading="Admin PAN Decryption" />
        <x-workbench-dialog id="client-delete" heading="Delete client" />
        <x-workbench-dialog id="client-import" heading="Import Client Spreadsheet">
            <form class="settings-form" method="post" action="{{ route('api.clients.import') }}" enctype="multipart/form-data" data-api-form data-import-results data-reset-on-close>
                <a href="{{ route('api.clients.template') }}">Download CSV template</a>
                <x-forms.input label="CSV or Excel file" name="file" type="file" accept=".csv,.xlsx,.xls" required />
                <x-button>Import</x-button>
                <p role="status" data-form-status></p>
            </form>
        </x-workbench-dialog>
    @endif
@endsection
