@extends('layouts.admin')
@section('title', 'Reports and analytics')
@section('content')
    <h1>Reports &amp; Analytics</h1>
    <p class="muted">Review firm workload, activity, and audit history. Export eligible reports to CSV.</p>
    <nav class="catalog-links" aria-label="Task report shortcuts">
        @foreach (['long_due'=>'Long due','unbilled'=>'Unbilled completed','completed_fy'=>'Completed this FY','waiting_on_client'=>'Waiting on client','overdue'=>'Overdue','due_in_7_days'=>'Due in 7 days'] as $tile => $caption)
            <a href="{{ route('tasks.index', ['tile' => $tile]) }}">{{ $caption }}</a>
        @endforeach
    </nav>
    <div class="report-layout">
    <nav class="workspace-panel report-menu" aria-label="Reports">
        @foreach ($labels as $path => $label)
            <a href="{{ route('reports.index', ['report' => $path]) }}" @if($path === $name) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <section class="report-content" aria-label="{{ $labels[$name] }}">
    <form class="workspace-panel toolbar filters" method="get" action="{{ route('reports.index') }}">
        <input type="hidden" name="report" value="{{ $name }}">
        @if (in_array($name, ['timelogs','issues','performers','activity','assignment-changes','audit-log']))
            <x-forms.input label="From date" name="start_date" type="date" :value="request()->string('start_date')->toString()" />
            <x-forms.input label="To date" name="end_date" type="date" :value="request()->string('end_date')->toString()" />
        @endif
        @if ($name === 'clients')
            <x-forms.input label="Client" name="search" type="search" :value="request()->string('search')->toString()" />
        @endif
        @if ($name === 'service-staff')
            <x-forms.select label="Count" name="tile">
                @foreach (['pending'=>'Pending','overdue'=>'Overdue','due_in_7_days'=>'Due in 7 days','completed_fy'=>'Completed this FY'] as $tile => $caption)
                    <option value="{{ $tile }}" @selected(request('tile') === $tile)>{{ $caption }}</option>
                @endforeach
            </x-forms.select>
        @endif
        @if (in_array($name, ['employees', 'service-staff']))
            <x-forms.select label="Task role" name="role">
                @foreach ($name === 'employees' ? ['assigned','leader','manager','member'] : ['assigned','leader','manager'] as $role)
                    <option value="{{ $role }}" @selected(request('role') === $role)>{{ ucfirst($role) }}</option>
                @endforeach
            </x-forms.select>
        @endif
        @if ($name === 'issues')
            <input type="hidden" name="label" value="{{ request('label') }}">
            <x-forms.select label="Issue status" name="status">
                @foreach (['open','resolved','all'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>@endforeach
            </x-forms.select>
        @endif
        @if ($name === 'audit-log')
            <x-forms.select label="Actor" name="actor">
                <option value="">All users</option>
                @foreach ($data['actors'] as $person)<option value="{{ $person['id'] }}" @selected(request('actor') === $person['id'])>{{ $person['name'] }}</option>@endforeach
            </x-forms.select>
            <x-forms.select label="Action" name="action">
                <option value="">All actions</option>
                @foreach ($data['actions'] as $action)<option @selected(request('action') === $action)>{{ $action }}</option>@endforeach
            </x-forms.select>
            <x-forms.input label="Entity id" name="entity_id" :value="request()->string('entity_id')->toString()" />
        @endif
        @if ($name === 'performers')
            <x-forms.select label="Rank by" name="metric">
                @foreach (['completed','hours','issues_resolved','comments'] as $metric)
                    <option value="{{ $metric }}" @selected($data['metric'] === $metric)>{{ ucfirst(str_replace('_',' ',$metric)) }}</option>
                @endforeach
            </x-forms.select>
        @endif
        @if (!in_array($name, ['task-types','deleted','inactive-staff-tasks']))<x-button>Run report</x-button>@endif
    </form>
    <div class="page-heading">
        <h2>{{ $labels[$name] }}</h2>
        @if ($exportable)<a href="{{ route('api.reports.report', ['name' => $name, 'export' => 'csv'] + request()->except(['report','page','export'])) }}">Export CSV</a>@endif
    </div>
    @if (isset($data['total_hours']))<p>Total hours {{ $data['total_hours'] }}</p>@endif
    @if ($name === 'issues')
        <p>{{ $data['raised_count'] }} raised · {{ $data['resolved_count'] }} resolved · {{ $data['overdue_followups'] }} overdue follow-ups</p>
        <nav class="catalog-links" aria-label="Issue labels">
            @foreach ($data['by_label'] as $label)
                <a href="{{ request()->fullUrlWithQuery(['label' => $label['label__name'], 'page' => 1]) }}">{{ $label['label__name'] }} {{ $label['open'] }}</a>
            @endforeach
        </nav>
    @endif
    @if ($name === 'performers' && $data['top'])
        <div class="task-detail-grid">
            @foreach (['top' => 'Top','bottom' => 'Needs attention'] as $group => $caption)
                <x-theme::card :heading="$caption">
                    @foreach ($data[$group] as $entry)<p>{{ $entry['name'] }} <strong>{{ $entry[$data['metric']] }}</strong></p>@endforeach
                </x-theme::card>
            @endforeach
        </div>
    @endif
    @if ($name === 'activity')
        <x-theme::card>
            <div class="report-counts">
                @foreach (['created','completed','deleted'] as $action)
                    <div><strong>{{ $data[$action.'_count'] }}</strong> {{ ucfirst($action) }}</div>
                @endforeach
            </div>
            @foreach (['created','completed','deleted'] as $action)
                <h3>Latest {{ $action }}</h3>
                @forelse ($data['recent_'.$action] as $event)
                    <p>{{ $event['number'] }} · {{ $event['title'] }} · {{ \App\Helpers\FirmDate::display($event['date'], auth()->user()->firm, true) }} @if(!empty($event['reason'])) · {{ $event['reason'] }} @endif</p>
                @empty
                    <p class="muted">None</p>
                @endforelse
            @endforeach
        </x-theme::card>
    @elseif ($rows === [])
        <x-theme::card>No results match the current report.</x-theme::card>
    @else
        <x-theme::table>
            <thead><tr>@foreach ($columns as $caption)<th scope="col">{{ $caption }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        @foreach ($columns as $key => $caption)
                            @php($value = $row[$key] ?? null)
                            <td>
                                @if ($key === 'task_number' && !empty($row['task_id']))
                                    <a href="{{ route('tasks.show', $row['task_id']) }}">{{ $value }}</a>
                                @elseif ($key === 'details')
                                    <details><summary>Values</summary><pre>{{ json_encode(array_intersect_key($row, array_flip(['entity_id','old_value','new_value','ip'])), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></details>
                                @elseif ($value && in_array($key, ['created_at','changed_at','raised_at','deleted_at','due_date','work_date']))
                                    {{ \App\Helpers\FirmDate::display($value, auth()->user()->firm, str_ends_with($key, '_at')) }}
                                @elseif (is_array($value))
                                    <details><summary>Values</summary><pre>{{ json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></details>
                                @elseif (is_bool($value))
                                    {{ $value ? 'Yes' : 'No' }}
                                @else
                                    {{ $value === null || $value === '' ? ($name === 'service-staff' ? '0' : '—') : $value }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </x-theme::table>
    @endif
    @if (($data['total_pages'] ?? 0) > 1)
        <nav class="pagination" aria-label="Report pages">
            @if ($data['page'] > 1)<a href="{{ request()->fullUrlWithQuery(['page' => $data['page'] - 1]) }}">Previous</a>@endif
            <span>Page {{ $data['page'] }} of {{ $data['total_pages'] }}</span>
            @if ($data['page'] < $data['total_pages'])<a href="{{ request()->fullUrlWithQuery(['page' => $data['page'] + 1]) }}">Next</a>@endif
        </nav>
    @endif
    </section>
    </div>
@endsection
