@extends('layouts.frontend')
@section('title', $heading)
@section('content')
    <h1>{{ $heading }}</h1>
    <x-theme::card>
        @include('frontend.clients.partials.'.$actionView)
    </x-theme::card>
    <a href="{{ route('clients.index') }}">Back to Clients Directory</a>
@endsection
