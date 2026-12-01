@extends('layouts.frontend')
@section('title', $task->task_number)
@section('content')
    @include('frontend.tasks.detail')
@endsection
