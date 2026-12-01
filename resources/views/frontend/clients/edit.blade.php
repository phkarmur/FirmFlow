@extends('layouts.frontend')
@section('title', 'Edit client')
@section('content')
    <h1>Edit {{ $client->name }}</h1>
    <x-theme::card>
        <form class="settings-form" method="post" action="{{ route('api.clients.update', $client->id) }}" data-api-form data-method="PATCH">
            @include('frontend.clients.partials.form')
            <x-button>Save changes</x-button>
            <p role="status" data-form-status></p>
        </form>
    </x-theme::card>
    <a href="{{ route('clients.show', $client->id) }}">View client</a>
@endsection
