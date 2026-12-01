@extends('layouts.frontend')
@section('title', 'Create task')
@section('content')
    <h1>Create task</h1>
    <x-theme::card>
        @include('frontend.tasks.form')
    </x-theme::card>
@endsection
