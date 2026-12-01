@extends('layouts.frontend')
@section('title', $label)
@section('content')
    <h1>{{ $record ? 'Edit' : 'Add' }} {{ strtolower($label) }}</h1>
    <x-theme::card>@include('frontend.services.form')</x-theme::card>
@endsection
