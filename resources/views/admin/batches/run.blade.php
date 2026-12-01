@extends('layouts.admin')
@section('title', 'Batch run')
@section('content')
    <h1>{{ $batch->name }} · {{ $run->period->label }}</h1>
    @include('admin.batches.run-details')
@endsection
