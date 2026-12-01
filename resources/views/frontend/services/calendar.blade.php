@extends('layouts.frontend')
@section('title', 'Compliance calendar')
@section('content')
    <div class="page-heading">
        <h1>Compliance calendar</h1>
        @if ($canManage)<a class="action-link" href="{{ route('services.new', 'compliance-calendar') }}" data-open-dialog="catalog-editor" data-dialog-title="Add calendar event">Add event</a>@endif
    </div>
    @include('frontend.services.calendar-table')
    @if ($canManage)<x-workbench-dialog id="catalog-editor" heading="Calendar event" />@endif
@endsection
