<form class="settings-form task-create-form" action="{{ route('api.tasks.store') }}" method="post" data-api-form data-record-url="{{ url('/tasks') }}" data-record-label="task"
    data-period-form data-suggest-url="{{ route('api.periods.suggest') }}" data-periods-url="{{ route('api.periods.index') }}">
    <div class="task-form-pair">
        <div class="task-client-picker" data-task-client-picker data-client-url="{{ route('api.clients.index') }}">
            <x-forms.select id="create-task-client-fallback" label="Client *" name="client" required>
                <option value="">Choose a client</option>
                @foreach ($clients as $client)<option value="{{ $client->id }}">{{ $client->name }}</option>@endforeach
            </x-forms.select>
            <label hidden>Client *
                <span class="task-picker-field">
                    <x-theme::icon name="Search" />
                    <input type="search" data-client-search autocomplete="off" placeholder="Type client name, GSTIN or full PAN" role="combobox" aria-controls="create-task-client-results" aria-expanded="false" aria-autocomplete="list">
                </span>
            </label>
            <div class="task-picker-results" role="listbox" id="create-task-client-results" hidden></div>
            <small class="muted" data-picker-status role="status"></small>
        </div>
        <x-forms.select label="Task type *" name="task_type" required>
            <option value="">Select service / task type…</option>
            @foreach ($types as $type)
                <option value="{{ $type->id }}" data-period-kind="{{ $type->period_kind }}">{{ $type->service->category->name }} → {{ $type->service->name }} → {{ $type->name }}</option>
            @endforeach
        </x-forms.select>
    </div>
    <div class="task-form-pair">
        <x-forms.select label="Financial year" name="fy" data-nullable>
            <option value="">Current FY</option>
            @foreach ($years as $year)<option value="{{ $year->id }}">FY {{ $year->label }}</option>@endforeach
        </x-forms.select>
        <x-forms.select label="Period" name="period" data-nullable><option value="">Select period…</option></x-forms.select>
    </div>
    <div class="task-form-pair">
        <x-forms.input label="Due date" name="due_date" type="date" data-nullable aria-describedby="task-due-help" />
        <x-forms.select label="Priority" name="priority"><option value="normal">Normal</option><option value="high">High</option></x-forms.select>
        <small id="task-due-help" class="muted">Leave blank to use the task type rule.</small>
    </div>
    <div class="task-form-roles">
        @foreach (['assigned_user' => 'Assigned to', 'leader_user' => 'Leader', 'manager_user' => 'Manager'] as $name => $label)
            <x-forms.select :label="$label" :name="$name" data-nullable>
                <option value="">{{ $name === 'assigned_user' ? 'Unassigned pool' : 'None' }}</option>
                @foreach ($staff as $person)<option value="{{ $person->id }}">{{ $person->full_name }}</option>@endforeach
            </x-forms.select>
        @endforeach
    </div>
    <div class="task-form-pair">
        <x-forms.input label="Title (optional)" name="title" maxlength="255" />
        <x-forms.select label="Branch" name="branch" data-nullable>
            <option value="">Use my branch</option>
            @foreach ($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
        </x-forms.select>
    </div>
    <x-forms.textarea label="Notes" name="description" rows="2" />
    <p role="status" data-form-status></p>
    <footer class="task-form-actions">
        @if (request()->boolean('fragment'))
            <button class="secondary-link" type="button" data-task-dialog-cancel>Cancel</button>
        @else
            <a class="secondary-link" href="{{ route('tasks.index') }}">Cancel</a>
        @endif
        <x-button>Create task</x-button>
    </footer>
</form>
