@extends('layouts.app')
@section('title', 'My profile')
@section('content')
    <div class="profile-workspace">
        <header>
            <h1>My profile</h1>
            <p>{{ $profile['email'] }} · {{ $profile['designation'] ?: $profile['system_role'] }}</p>
        </header>

        <form class="workspace-panel profile-panel" method="post" action="{{ route('profile.update') }}">
            @csrf
            @method('PATCH')
            <div class="team-form-fields">
                <x-forms.input label="Full name" name="full_name" :value="$profile['full_name']" maxlength="150" required />
                <x-forms.input label="Phone" name="phone" type="tel" :value="$profile['phone']" maxlength="20" />
            </div>
            <fieldset>
                <legend><x-theme::icon name="Bell" /> Notifications</legend>
                <p>You always see notifications in the bell. These settings control email only.</p>
                <input type="hidden" name="notifications[email_enabled]" value="0">
                <x-forms.checkbox label="Email me about my tasks (assignments, comments, issues, and due dates)" name="notifications[email_enabled]" :checked="$profile['notifications']['email_enabled']" />
                <input type="hidden" name="notifications[digest_enabled]" value="0">
                <x-forms.checkbox label="Daily digest email at 07:00 (admins only)" name="notifications[digest_enabled]" :checked="$profile['notifications']['digest_enabled']" />
            </fieldset>
            <div class="profile-actions"><x-button>Save</x-button></div>
        </form>

        <form class="workspace-panel profile-panel" method="post" action="{{ route('profile.password') }}" id="profile-password">
            @csrf
            <h2>Change password</h2>
            <x-forms.input label="Current password" name="current_password" type="password" autocomplete="current-password" required />
            <div class="team-form-fields">
                <x-forms.input label="New password" name="new_password" type="password" autocomplete="new-password" required minlength="10" />
                <x-forms.input label="Repeat new password" name="password_confirmation" type="password" autocomplete="new-password" required minlength="10" />
            </div>
            <p>Use at least 10 characters and avoid common or all-numeric passwords.</p>
            <div class="profile-actions"><x-button>Change password</x-button></div>
        </form>

        <section class="workspace-panel profile-panel">
            <h2>Signed-in devices</h2>
            <p>Use this if you signed in on a shared or lost computer or phone. This device stays signed in.</p>
            <form method="post" action="{{ route('api.auth.logoutOthers') }}" data-api-form data-confirm="Sign out on all other devices?">
                <p role="status" data-form-status></p>
                <div class="profile-actions"><x-button>Sign out all other devices</x-button></div>
            </form>
        </section>
    </div>
@endsection
