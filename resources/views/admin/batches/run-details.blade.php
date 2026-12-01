<p>{{ ucfirst($run->status) }} · {{ $run->created_count }} {{ $run->status === 'preview' ? 'to create' : 'created' }} · {{ $run->skipped_count }} skipped · {{ $run->error_count }} errors</p>
@if ($run->status === 'preview' && $run->created_count > 0)
    <x-task-action :endpoint="route('api.bulk.commit', $batch->id)" data-confirm="Create tasks for the clients in this preview?">
        <input type="hidden" name="run_id" value="{{ $run->id }}">
        <x-button>Commit run</x-button>
    </x-task-action>
@endif
<div class="batch-results-table">
    <x-theme::table>
        <thead><tr><th>Client</th><th>Task</th><th>Outcome</th><th>Details</th></tr></thead>
        <tbody>
            @foreach ($items as $item)
                <tr><td>{{ $item->client->name }}</td>
                    <td>@if ($item->task)<a href="{{ route('tasks.show', $item->task->id) }}">{{ $item->task->task_number }}</a>@endif</td>
                    <td><span class="batch-outcome" data-outcome="{{ $item->outcome }}">{{ ucfirst(str_replace('_', ' ', $item->outcome)) }}</span></td>
                    <td>{{ $item->message }}</td></tr>
            @endforeach
        </tbody>
    </x-theme::table>
</div>
