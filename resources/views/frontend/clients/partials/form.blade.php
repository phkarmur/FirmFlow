<div class="workbench-fields">
<x-forms.input label="Client name" name="name" :value="$client?->name" maxlength="255" required />
<x-forms.select label="Type" name="client_type">
    @foreach ($types as $value => $label)
        <option value="{{ $value }}" @selected(($client?->client_type ?? 'individual') === $value)>{{ $label }}</option>
    @endforeach
</x-forms.select>
<x-forms.select label="Group" name="client_group" data-nullable>
    <option value="">None</option>
    @foreach ($groups as $group)
        <option value="{{ $group->id }}" @selected($client?->client_group_id === $group->id)>{{ $group->name }}</option>
    @endforeach
</x-forms.select>
<x-forms.input label="PAN" name="pan" maxlength="10" autocomplete="off" data-uppercase />
@if ($client?->pan_masked)
    <p>Stored PAN {{ $client->pan_masked }}</p>
    <x-forms.checkbox label="Remove PAN" name="remove_pan" data-boolean />
@endif
<x-forms.input label="GSTIN" name="gstin" :value="$client?->gstin" maxlength="15" data-uppercase />
<x-forms.input label="TAN" name="tan" :value="$client?->tan" maxlength="10" data-uppercase />
<x-forms.input label="CIN" name="cin" :value="$client?->cin" maxlength="21" data-uppercase />
<x-forms.input label="Email" name="email" type="email" :value="$client?->email" maxlength="254" />
<x-forms.input label="Phone" name="phone" type="tel" :value="$client?->phone" maxlength="25" />
<x-forms.input label="State code" name="state_code" :value="$client?->state_code" maxlength="2" inputmode="numeric" />
</div>
<x-forms.textarea label="Address" name="address" :value="$client?->address" />
<x-forms.textarea label="Notes" name="notes" :value="$client?->notes" />
<x-forms.checkbox label="Active" name="is_active" :checked="$client?->is_active ?? true" data-boolean />
<x-forms.checkbox label="Block new tasks (e.g. fees pending)" name="is_blocked_for_new_tasks" :checked="$client?->is_blocked_for_new_tasks ?? false" data-boolean />
