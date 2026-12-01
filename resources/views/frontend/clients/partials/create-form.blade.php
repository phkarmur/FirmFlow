<form class="settings-form" method="post" action="{{ route('api.clients.store') }}" data-api-form data-workbench-close data-client-create>
    <x-forms.input label="Legal Client Name" name="name" maxlength="255" required />
    <div class="workbench-fields">
        <x-forms.select label="Entity Type" name="client_type">
            @foreach ($types as $value => $label)
                <option value="{{ $value }}" @selected($value === 'company')>{{ $label }}</option>
            @endforeach
        </x-forms.select>
        <x-forms.input label="PAN" name="pan" maxlength="10" autocomplete="off" data-client-pan />
        <x-forms.input label="GSTIN" name="gstin" maxlength="15" data-uppercase />
        <x-forms.input label="Email" name="email" type="email" maxlength="254" />
        <x-forms.input label="Phone" name="phone" type="tel" maxlength="25" />
    </div>
    <x-button>Register Client</x-button>
    <p role="status" data-form-status></p>
</form>
