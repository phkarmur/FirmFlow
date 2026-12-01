@extends('layouts.frontend')
@section('title', $client->name)
@section('content')
    <h1>{{ $client->name }}</h1>
    @include('frontend.clients.partials.detail')
    @if ($canManage && $client->pan_masked)
        <a href="{{ route('clients.reveal', $client->id) }}" data-open-dialog="client-reveal">Reveal PAN</a>
        <x-workbench-dialog id="client-reveal" heading="Admin PAN Decryption" />
    @endif
@endsection
