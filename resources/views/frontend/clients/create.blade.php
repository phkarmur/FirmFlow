@extends('layouts.frontend')
@section('title', 'New client')
@section('content')
    <h1>New client</h1>
    <x-theme::card>
        <form class="settings-form" method="post" action="{{ route('api.clients.store') }}" data-api-form data-record-url="{{ url('/clients') }}">
            @include('frontend.clients.partials.form')
            <x-button>Create client</x-button>
            <p role="status" data-form-status></p>
        </form>
    </x-theme::card>
@endsection
