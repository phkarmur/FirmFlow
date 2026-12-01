<div class="team-form-fields">
<x-forms.input label="Name" name="name" :value="$batch?->name" maxlength="150" required />
<x-forms.select label="Task type" name="task_type" required>
    <option value="">Select task type</option>
    @foreach ($types as $type)<option value="{{ $type->id }}" @selected($batch?->task_type_id === $type->id)>{{ $type->service->name }} — {{ $type->name }}</option>@endforeach
</x-forms.select>
</div>
@php
    $selection = $batch?->client_selection ?? 'all';
    $groupId = str_starts_with($selection, 'group:') ? substr($selection, 6) : '';
    $selectionMode = $groupId !== '' ? 'group' : (str_starts_with($selection, 'list:') ? 'list' : 'all');
@endphp
<div class="batch-client-picker" data-client-selection data-client-url="{{ route('api.clients.index') }}">
    <input type="hidden" name="client_selection" value="{{ $selection }}">
    <label>Client selection
        <select data-selection-mode>
            <option value="all" @selected($selectionMode === 'all')>All active clients</option>
            <option value="group" @selected($selectionMode === 'group')>Client group</option>
            <option value="list" @selected($selectionMode === 'list')>Selected clients</option>
        </select>
    </label>
    <label data-selection-group hidden>Client group
        <select>
            <option value="">Choose a group</option>
            @foreach ($groups as $group)<option value="{{ $group->id }}" @selected($groupId === $group->id)>{{ $group->name }}</option>@endforeach
        </select>
    </label>
    <section data-selection-list hidden aria-label="Selected clients">
        <div data-chosen-clients></div>
        <label>Search clients <input type="search" autocomplete="off" data-client-search></label>
        <p role="status" data-client-status></p>
        <div data-client-results></div>
    </section>
</div>
<div class="batch-assignees">
@foreach (['default_assigned_user' => 'Assign to', 'default_leader_user' => 'Leader', 'default_manager_user' => 'Manager'] as $name => $label)
    <x-forms.select :label="$label" :name="$name" data-nullable>
        <option value="">Unassigned</option>
        @foreach ($staff as $user)<option value="{{ $user->id }}" @selected($batch?->{$name.'_id'} === $user->id)>{{ $user->full_name }}</option>@endforeach
    </x-forms.select>
@endforeach
</div>
<fieldset class="batch-schedule">
    <legend>Schedule (optional)</legend>
    <div class="team-form-fields">
        <x-forms.input label="Run on day of month" name="day_of_month" type="number" :value="$batch?->schedule['day_of_month'] ?? ''" min="1" max="28" data-schedule data-nullable />
        <x-forms.select label="Create tasks for" name="period_offset" data-schedule>
            <option value="-1">Previous period (e.g. October, on 1 November)</option>
            <option value="0" @selected(($batch?->schedule['period_offset'] ?? -1) === 0)>Current period</option>
        </x-forms.select>
    </div>
    <div class="batch-months" role="group" aria-label="Schedule months">
        @foreach (range(1, 12) as $month)
            <label><input type="checkbox" name="months" value="{{ $month }}" data-array data-schedule @checked(in_array($month, $batch?->schedule['months'] ?? []))>
                <span>{{ date('M', mktime(0, 0, 0, $month, 1)) }}</span>
            </label>
        @endforeach
    </div>
    <p>Days 1–28. Leave the day empty for manual runs. No month selected means every month.</p>
</fieldset>
@if ($batch)<x-forms.checkbox label="Active" name="is_active" :checked="$batch->is_active" data-boolean />@endif
