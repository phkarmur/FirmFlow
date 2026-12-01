@extends('layouts.admin')
@section('title', $group ? 'Edit group' : 'Add group')
@section('content')
    <div class="page-heading"><h1>{{ $group ? 'Edit group' : 'Add group' }}</h1><a href="{{ route('admin.index') }}">Administration</a></div>
    <form method="post" action="{{ $group ? route('admin.groups.update', $group) : route('admin.groups.store') }}" class="workspace-panel operations-form">
        @csrf
        @if ($group) @method('PUT') @endif
        <x-forms.input label="Name" name="name" :value="$group?->name ?? ''" maxlength="150" required />
        <fieldset>
            <legend>Permissions</legend>
            @foreach ($permissions as $key => $label)
                <label class="check-row"><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key, old('permissions', $group?->permissions ?? [])))> {{ $label }}</label>
            @endforeach
        </fieldset>
        <fieldset>
            <legend>Members</legend>
            @forelse ($operators as $operator)
                <label class="check-row"><input type="checkbox" name="members[]" value="{{ $operator->id }}" @checked(in_array($operator->id, old('members', $selected)))> {{ $operator->full_name }} · {{ $operator->email }}</label>
            @empty
                <p>No delegates configured for this instance.</p>
            @endforelse
        </fieldset>
        <div><x-button>Save group</x-button></div>
    </form>
    @if ($group)
        <form method="post" action="{{ route('admin.groups.destroy', $group) }}" class="workspace-panel operations-form">
            @csrf
            @method('DELETE')
            <x-forms.checkbox label="Remove this group and revoke its permissions for its members" name="confirm_delete" required />
            <div><x-button>Delete group</x-button></div>
        </form>
    @endif
@endsection
