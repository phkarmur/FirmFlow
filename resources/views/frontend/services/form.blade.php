    @php
        $sectionArgs = ['section' => $section->value, 'include_inactive' => 'true'];
        $path = $record ? route('api.catalog.update', $sectionArgs + ['id' => $record->id]) : route('api.catalog.store', $sectionArgs);
        $labelForParent = ucwords(str_replace('_', ' ', $parent ?? ''));
        $active = !in_array($section->value, ['milestones', 'todo-templates']);
    @endphp
        <form class="settings-form" method="post" action="{{ $path }}" data-api-form data-method="{{ $record ? 'PATCH' : 'POST' }}" @if (!empty($inline)) data-reload @else data-workbench-close data-redirect="{{ $back }}" @endif>
            @if ($parent && empty($inline))
                <x-forms.select :label="$labelForParent" :name="$parent" required>
                    <option value="">Choose {{ strtolower($labelForParent) }}</option>
                    @foreach ($parents as $choice)
                        <option value="{{ $choice->id }}" @selected(($record?->{$parent.'_id'} ?? request('parent')) === $choice->id)>{{ $choice->name }}</option>
                    @endforeach
                </x-forms.select>
            @endif
            @if ($section->value === 'compliance-calendar')
                <x-forms.input label="Title" name="title" :value="$record?->title" required maxlength="150" />
                <x-forms.input label="Code" name="code" :value="$record?->code" required maxlength="30" />
                <x-forms.input label="Scope" name="scope" :value="$record?->scope" maxlength="150" />
                <x-forms.textarea label="Description" name="description" :value="$record?->description" maxlength="255" />
                <x-forms.input label="Due day" name="due_day" type="number" :value="$record?->due_day ?? 1" min="1" max="31" required />
                <x-forms.input label="Warning days" name="warn_days" type="number" :value="$record?->warn_days ?? 2" min="0" max="15" required />
                <x-forms.select label="Months (leave empty for every month)" name="due_months" multiple data-array>
                    @foreach (range(1, 12) as $month)
                        <option value="{{ $month }}" @selected(in_array($month, $record?->due_months ?? [], true))>{{ \Carbon\CarbonImmutable::create(2000, $month, 1)->format('F') }}</option>
                    @endforeach
                </x-forms.select>
            @elseif ($section->value === 'todo-templates')
                <x-forms.input label="Checklist text" name="text" :value="$record?->text" required maxlength="255" />
                <x-forms.checkbox label="Mandatory" name="is_mandatory" :checked="$record?->is_mandatory ?? false" data-boolean />
            @else
                <x-forms.input label="Name" name="name" :value="$record?->name" required :maxlength="$section->value === 'issue-labels' ? 100 : 150" />
            @endif
            @if ($section->value === 'task-types')
                <x-forms.input label="Code" name="code" :value="$record?->code" maxlength="50" />
                <x-forms.select label="Recurrence" name="recurrence">
                    @foreach ($recurrences as $option)
                        <option value="{{ $option }}" @selected(($record?->recurrence ?? 'monthly') === $option)>{{ str_replace('_', ' ', ucfirst($option)) }}</option>
                    @endforeach
                </x-forms.select>
                <x-forms.select label="Period" name="period_kind">
                    @foreach ($periodKinds as $option)
                        <option value="{{ $option }}" @selected(($record?->period_kind ?? 'month') === $option)>{{ ucfirst($option) }}</option>
                    @endforeach
                </x-forms.select>
                <x-forms.select label="Default priority" name="default_priority">
                    <option value="normal">Normal</option>
                    <option value="high" @selected($record?->default_priority === 'high')>High</option>
                </x-forms.select>
                @include('frontend.services.due-rule')
                <x-forms.checkbox label="Requires a financial year" name="requires_fy" :checked="$record?->requires_fy ?? true" data-boolean />
                <x-forms.checkbox label="Requires a period" name="requires_period" :checked="$record?->requires_period ?? true" data-boolean />
                <x-forms.checkbox label="Billable by default" name="is_billable_default" :checked="$record?->is_billable_default ?? true" data-boolean />
                <x-forms.checkbox label="Uses assessment year" name="uses_assessment_year" :checked="$record?->uses_assessment_year ?? false" data-boolean />
                <x-forms.checkbox label="Allow out-of-order milestones" name="allow_out_of_order_milestones" :checked="$record?->allow_out_of_order_milestones ?? false" data-boolean />
            @elseif ($section->value === 'milestones')
                <x-forms.checkbox label="Completes the task" name="is_terminal" :checked="$record?->is_terminal ?? false" data-boolean />
                <x-forms.select label="Roles allowed to complete this milestone" name="can_be_completed_by" multiple data-array>
                    @foreach ($roles as $role)
                        <option value="{{ $role }}" @selected(in_array($role, $record?->can_be_completed_by ?? [], true))>{{ ucfirst($role) }}</option>
                    @endforeach
                </x-forms.select>
                <x-forms.select label="Issue labels to resolve on completion" name="auto_resolve_issue_labels" multiple data-array>
                    @foreach ($labels as $issueLabel)
                        <option value="{{ $issueLabel }}" @selected(in_array($issueLabel, $record?->auto_resolve_issue_labels ?? [], true))>{{ $issueLabel }}</option>
                    @endforeach
                </x-forms.select>
            @elseif ($section->value === 'issue-labels')
                <x-forms.checkbox label="Waiting on client" name="is_client_side" :checked="$record?->is_client_side ?? false" data-boolean />
                <x-forms.checkbox label="Blocks completion" name="blocks_completion" :checked="$record?->blocks_completion ?? true" data-boolean />
            @endif
            @if (!in_array($section->value, ['task-types', 'issue-labels']))
                <x-forms.input label="Sort order" name="sort_order" type="number" :value="$record?->sort_order ?? (int) request('position', 0)" min="0" required />
            @endif
            @if ($active)<x-forms.checkbox label="Active" name="is_active" :checked="$record?->is_active ?? true" data-boolean />@endif
            <x-button>Save {{ strtolower($label) }}</x-button>
            <p role="status" data-form-status></p>
        </form>

    @if ($record && empty($inline))
        <form class="settings-form" method="post" action="{{ route('api.catalog.destroy', $sectionArgs + ['id' => $record->id]) }}" data-api-form data-method="DELETE" data-workbench-close data-redirect="{{ $back }}" data-confirm="Delete this record?">
            <button class="secondary-link" type="submit">Delete {{ strtolower($label) }}</button>
            <p role="status" data-form-status></p>
        </form>
    @endif
