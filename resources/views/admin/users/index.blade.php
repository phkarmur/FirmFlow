@extends('layouts.admin')
@section('title', 'Team')
@section('content')
    <div class="team-workspace">
        <div class="page-heading">
            <div>
                <h1>Team &amp; Staff Directory</h1>
                <p>Manage practice partners, senior associates, article assistants, and branch assignments.</p>
            </div>
            <x-button type="button" data-open-dialog="team-add"><x-theme::icon name="Plus" /> Add Team Member</x-button>
        </div>
        <div class="team-summary">
            @foreach ($summary as $label => $count)
                <div class="workspace-panel"><span>{{ $label }}</span><strong>{{ $count }}</strong></div>
            @endforeach
        </div>
        <form class="workspace-panel team-filter" method="get" action="{{ route('team.index') }}" data-team-filter>
            <label><span class="visually-hidden">Search team</span>
                <input name="search" type="search" value="{{ $search }}" maxlength="254" placeholder="Search team by name, email, designation…">
            </label>
            <label>Role
                <select name="role">
                    <option value="">All Roles</option>
                    <option value="superadmin" @selected($role === \App\Enums\UserRole::Superadmin)>Superadmin</option>
                    <option value="admin" @selected($role === \App\Enums\UserRole::Admin)>Admin / Partner</option>
                    <option value="staff" @selected($role === \App\Enums\UserRole::Staff)>Staff / Article</option>
                </select>
            </label>
            <x-button>Search</x-button>
        </form>
        <div data-team-directory>@include('admin.users.directory')</div>
    </div>

    <x-workbench-dialog id="team-add" heading="Add Team Member" class="team-dialog">
        <form class="team-form" method="post" action="{{ route('api.accounts.users.store') }}" data-api-form data-workbench-close data-reset-on-close>
            <x-forms.input label="Full name" name="full_name" id="team-add-full_name" required maxlength="150" placeholder="e.g. Priya Sharma, CA" />
            <x-forms.input label="Email address" name="email" id="team-add-email" type="email" required maxlength="254" />
            <x-forms.input label="Initial password" name="password" id="team-add-password" type="password" required autocomplete="new-password" minlength="10" />
            <div class="team-form-fields">
                <x-forms.select label="System role" name="system_role" id="team-add-system_role"><option value="staff">Staff / Article Assistant</option><option value="admin">Admin / Partner</option></x-forms.select>
                <x-forms.input label="Designation" name="designation" id="team-add-designation" maxlength="100" />
            </div>
            <x-forms.select label="Branch" name="branch_ids" id="team-add-branch_ids" data-array>
                <option value="" disabled selected>Head Office (Default)</option>
                @foreach ($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }} ({{ $branch->city ?: 'Office' }})</option>@endforeach
            </x-forms.select>
            <p role="status" data-form-status></p>
            <div class="team-dialog-actions"><x-button type="button" data-close-dialog>Cancel</x-button><x-button>Create Member</x-button></div>
        </form>
    </x-workbench-dialog>
    <x-workbench-dialog id="team-action" heading="Manage team member" class="team-dialog" />
@endsection
