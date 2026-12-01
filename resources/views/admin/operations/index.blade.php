@extends('layouts.admin')
@section('title', 'Administration')
@section('content')
    <div class="page-heading">
        <div><h1>Administration</h1><p>Manage instance-wide schedules and operator groups.</p></div>
        @if (auth()->user()->isAdmin() && auth()->user()->firm)<a href="{{ route('settings.index') }}">Firm settings</a>@endif
    </div>
    <x-theme::card heading="Periodic tasks">
        <x-theme::table>
            <thead><tr><th>Task</th><th>Schedule</th><th>Time zone</th><th>Status</th>@if($canEdit)<th>Actions</th>@endif</tr></thead>
            <tbody>
                @foreach ($schedules as $key => $schedule)
                    @php
                        $description = match ($schedule->type) {
                            'cron' => $schedule->settings['expression'],
                            'interval' => 'Every '.$schedule->settings['minutes'].' minutes',
                            'clocked' => \Carbon\CarbonImmutable::parse($schedule->settings['at'])->setTimezone($schedule->timezone)->format('d M Y H:i'),
                            'solar' => \App\Services\OperationsSchedules::SOLAR_EVENTS[$schedule->settings['event']],
                        };
                    @endphp
                    <tr>
                        <td><strong>{{ $jobs[$key][0] }}</strong><small class="operations-command">{{ $jobs[$key][1] }}</small></td>
                        <td>{{ $description }}</td><td>{{ $schedule->timezone }}</td>
                        <td><x-badge :tone="$schedule->is_enabled ? 'positive' : 'neutral'">{{ $schedule->is_enabled ? 'Enabled' : 'Disabled' }}</x-badge></td>
                        @if($canEdit)<td><a href="{{ route('admin.schedules.edit', $key) }}">Edit schedule</a></td>@endif
                    </tr>
                @endforeach
            </tbody>
        </x-theme::table>
    </x-theme::card>
    @if ($groups !== null)
        <x-theme::card heading="Groups">
            <p><a href="{{ route('admin.groups.create') }}">Add group</a></p>
            <x-theme::table>
                <thead><tr><th>Group</th><th>Permissions</th><th>Members</th></tr></thead>
                <tbody>
                    @forelse ($groups as $group)
                        <tr><td><a href="{{ route('admin.groups.edit', $group) }}">{{ $group->name }}</a></td>
                            <td>{{ collect($group->permissions)->map(fn ($key) => \App\Services\OperationsAccess::PERMISSIONS[$key] ?? $key)->implode(', ') ?: 'None' }}</td>
                            <td>{{ $group->members_count }}</td></tr>
                    @empty
                        <tr><td colspan="3">No operator groups.</td></tr>
                    @endforelse
                </tbody>
            </x-theme::table>
        </x-theme::card>
    @endif
@endsection
