<label for="{{ $fieldPrefix }}name">Name
    <input id="{{ $fieldPrefix }}name" name="name" value="{{ $contact?->name }}" required maxlength="150">
</label>
<label for="{{ $fieldPrefix }}role">Role
    <select id="{{ $fieldPrefix }}role" name="role">
        @foreach ($contactRoles as $value => $label)
            <option value="{{ $value }}" @selected(($contact?->role ?? 'owner') === $value)>{{ $label }}</option>
        @endforeach
    </select>
</label>
<label>Email <input type="email" name="email" value="{{ $contact?->email }}" maxlength="254"></label>
<label>Phone <input type="tel" name="phone" value="{{ $contact?->phone }}" maxlength="25"></label>
<x-forms.checkbox label="Primary contact" name="is_primary" :checked="$contact?->is_primary ?? ($primaryDefault ?? false)" data-boolean />
<x-forms.checkbox label="Receives task emails" name="receives_task_emails" :checked="$contact?->receives_task_emails ?? true" data-boolean />
