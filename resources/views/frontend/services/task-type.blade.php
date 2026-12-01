@extends('layouts.frontend')
@section('title', $type->name)
@section('content')
    @include('frontend.services.task-type-panel')
    @if ($canManage)<x-workbench-dialog id="catalog-editor" heading="Edit catalogue" class="workbench-wide" />@endif
@endsection
