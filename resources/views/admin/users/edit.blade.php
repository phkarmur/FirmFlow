@extends('layouts.admin')
@section('title', 'Manage team member')
@section('content')
    <h1>{{ $user->full_name }}</h1>
    @if ($action !== 'edit')
        <section class="workspace-panel">@include('admin.users.action')</section>
    @else
    <form class="workspace-panel settings-form" method="post" action="{{ route('api.accounts.users.update', $user->id) }}" data-api-form data-method="PATCH">
        <label>Name <input name="full_name" value="{{ $user->full_name }}" required maxlength="150"></label>
        <label>Email <input type="email" name="email" value="{{ $user->email }}" required maxlength="254"></label>
        <label>Designation <input name="designation" value="{{ $user->designation }}" maxlength="100"></label>
        <label>Phone <input name="phone" type="tel" value="{{ $user->phone }}" maxlength="20"></label>
        <label>Role
            <select name="system_role" @disabled($user->is(auth()->user()) && !auth()->user()->isSuperadmin())>
                @foreach (\App\Enums\UserRole::cases() as $role)
                    @if ($role !== \App\Enums\UserRole::Superadmin || auth()->user()->isSuperadmin())
                        <option value="{{ $role->value }}" @selected($user->system_role === $role)>{{ ucfirst($role->value) }}</option>
                    @endif
                @endforeach
            </select>
        </label>
        <label>Status
            <select name="is_active" @disabled($user->is(auth()->user()))>
                <option value="1" @selected($user->is_active)>Active</option>
                <option value="0" @selected(!$user->is_active)>Inactive</option>
            </select>
        </label>
        <label>Can create tasks
            <select name="can_create_tasks" data-nullable>
                <option value="" @selected($user->can_create_tasks === null)>Use firm setting</option>
                <option value="1" @selected($user->can_create_tasks === true)>Allow</option>
                <option value="0" @selected($user->can_create_tasks === false)>Block</option>
            </select>
        </label>
        <button type="submit">Save changes</button>
        <p role="status" data-form-status></p>
    </form>
    @if (!$user->is(auth()->user()) && $user->is_active)
        <form class="workspace-panel settings-form" method="post" action="{{ route('api.accounts.users.temporaryPassword', $user->id) }}" data-api-form data-confirm="Issue a temporary password and end this person's current sessions?">
            <button type="submit">Set temporary password</button>
            <p role="status" data-form-status></p>
        </form>
    @endif
    @if ($handoverTargets->isNotEmpty())
        <x-theme::card heading="Move open tasks">
            <form class="settings-form" action="{{ route('api.accounts.users.moveTasks', $user->id) }}" method="post" data-api-form data-move-preview>
                <input type="hidden" name="preview" value="1">
                <x-button>Preview open tasks</x-button>
                <p role="status" data-form-status></p>
            </form>
            <form class="settings-form" action="{{ route('api.accounts.users.moveTasks', $user->id) }}" method="post" data-api-form data-move-results data-confirm="Move the selected roles to this user?">
                <x-forms.select name="to_user_id" label="New staff member" required>
                    @foreach ($handoverTargets as $target)<option value="{{ $target->id }}">{{ $target->full_name }}</option>@endforeach
                </x-forms.select>
                <x-forms.select name="roles" label="Roles to move" multiple data-array>
                    @foreach (['assigned', 'leader', 'manager', 'member'] as $role)<option value="{{ $role }}" selected>{{ ucfirst($role) }}</option>@endforeach
                </x-forms.select>
                <x-forms.input label="Reason" name="reason" minlength="3" required />
                <x-button>Move tasks</x-button>
                <p role="status" data-form-status></p>
            </form>
        </x-theme::card>
    @endif
    @endif
@endsection
