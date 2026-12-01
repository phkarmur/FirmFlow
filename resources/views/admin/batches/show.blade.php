@extends('layouts.admin')
@section('title', $batch->name)
@section('content')
    <div class="page-heading"><h1>{{ $batch->name }}</h1><a href="{{ route('batches.index') }}">Back to batches</a></div>
    <x-theme::card heading="Preview a run">
        <form action="{{ route('api.bulk.preview', $batch->id) }}" method="post" class="settings-form" data-api-form data-record-label="run" data-record-url="{{ url('/batches/'.$batch->id.'/runs') }}">
            <x-forms.select label="Period" name="period_id" required>
                <option value="">Select period</option>
                @foreach ($periods as $period)<option value="{{ $period->id }}" @selected($suggested?->id === $period->id)>{{ $period->label }}</option>@endforeach
            </x-forms.select>
            <x-button>Preview</x-button>
            <p role="status" data-form-status></p>
        </form>
    </x-theme::card>
    <x-theme::card heading="Run history">
        @forelse ($runs as $run)
            <p><a href="{{ route('batches.run', ['id' => $batch->id, 'run' => $run->id]) }}">{{ $run->period->label }} · {{ ucfirst($run->status) }}</a> · {{ \App\Helpers\FirmDate::display($run->run_at, auth()->user()->firm, true) }} · {{ $run->created_count }} created</p>
        @empty
            <p>No runs yet.</p>
        @endforelse
    </x-theme::card>
    <details class="workspace-panel"><summary>Edit batch</summary>
        <form action="{{ route('api.bulk.batches.update', $batch->id) }}" method="post" class="settings-form" data-api-form data-method="PATCH" data-reload>
            @include('admin.batches.form')
            <x-button>Save batch</x-button>
            <p role="status" data-form-status></p>
        </form>
        <x-task-action :endpoint="route('api.bulk.batches.destroy', $batch->id)" method="DELETE" :reload="false" :data-redirect="route('batches.index')" data-confirm="Delete this batch and its run history?">
            <x-button>Delete batch</x-button>
        </x-task-action>
    </details>
@endsection
