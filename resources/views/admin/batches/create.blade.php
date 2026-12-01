@extends('layouts.admin')
@section('title', 'New batch')
@section('content')
    <h1>New batch</h1>
    <section class="workspace-panel">@include('admin.batches.editor')</section>
@endsection
