<x-theme::table>
    <thead>
        <tr><th scope="col">On</th><th scope="col">Code</th><th scope="col">Title</th><th scope="col">Due</th><th scope="col">Warn</th><th scope="col">Next due</th>
            @if ($canManage)<th scope="col">Actions</th>@endif
        </tr>
    </thead>
    <tbody>
        @forelse ($events as [$event, $details])
            <tr class="calendar-event-row" data-calendar-active="{{ $event->is_active ? '1' : '0' }}">
                <td>
                    <input type="checkbox" role="switch" aria-label="Show {{ $event->title }} on dashboard"
                        @checked($event->is_active) @disabled(!$canManage)
                        @if($canManage) data-calendar-toggle="{{ route('api.catalog.update', ['section' => 'compliance-calendar', 'id' => $event->id]) }}" @endif>
                </td>
                <td><code>{{ $event->code }}</code></td>
                <td>{{ $event->title }} @if ($event->scope)<small>· {{ $event->scope }}</small>@endif <p role="status" data-calendar-status></p></td>
                <td>{{ $details['due_text'] }}</td>
                <td>{{ $event->warn_days }}d</td>
                <td>{{ \App\Helpers\FirmDate::display($details['next_due_date'], $event->firm) }}</td>
                @if ($canManage)
                    <td><div class="workbench-actions">
                        <a href="{{ route('services.edit', ['section' => 'compliance-calendar', 'id' => $event->id]) }}"
                           data-open-dialog="catalog-editor" data-dialog-title="Edit calendar event" aria-label="Edit {{ $event->title }}">Edit</a>
                        <x-task-action :endpoint="route('api.catalog.destroy', ['section' => 'compliance-calendar', 'id' => $event->id])"
                            method="DELETE" data-confirm="Delete this calendar event?">
                            <x-button aria-label="Delete {{ $event->title }}">Delete</x-button>
                        </x-task-action>
                    </div></td>
                @endif
            </tr>
        @empty
            <tr><td colspan="{{ $canManage ? 7 : 6 }}">No calendar events available.</td></tr>
        @endforelse
    </tbody>
</x-theme::table>
