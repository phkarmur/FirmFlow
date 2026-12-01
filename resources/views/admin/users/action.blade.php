@php($update = route('api.accounts.users.update', $user->id))
@if ($action === 'edit')
    <form class="team-form" method="post" action="{{ $update }}" data-api-form data-method="PATCH" data-workbench-close data-redirect="{{ route('team.index') }}">
        <x-forms.input label="Full name" name="full_name" :value="$user->full_name" required maxlength="150" />
        <div class="team-form-fields">
            <x-forms.input label="Email (login)" name="email" type="email" :value="$user->email" required maxlength="254" />
            <x-forms.input label="Phone" name="phone" type="tel" :value="$user->phone" maxlength="20" />
            <x-forms.input label="Designation" name="designation" :value="$user->designation" maxlength="100" />
            <x-forms.select label="System role" name="system_role" :disabled="$user->is(auth()->user()) && !auth()->user()->isSuperadmin()">
                <option value="staff" @selected($user->system_role === \App\Enums\UserRole::Staff)>Staff</option>
                <option value="admin" @selected($user->system_role === \App\Enums\UserRole::Admin)>Admin / Partner</option>
                @if (auth()->user()->isSuperadmin())
                    <option value="superadmin" @selected($user->system_role === \App\Enums\UserRole::Superadmin)>Superadmin</option>
                @endif
            </x-forms.select>
        </div>
        <p role="status" data-form-status></p>
        <div class="team-dialog-actions"><x-button type="button" data-close-dialog data-return-url="{{ route('team.index') }}">Cancel</x-button><x-button>Save</x-button></div>
    </form>
@elseif ($action === 'password')
    <form class="team-form" method="post" action="{{ route('api.accounts.users.temporaryPassword', $user->id) }}" data-api-form data-team-password>
        <div data-team-password-confirm>
            <ul>
                <li>A new random password is made for {{ $user->email }}.</li>
                <li>The old password stops working and the person is signed out on all devices.</li>
                <li>At the next sign-in, they must choose a new password.</li>
            </ul>
            <div class="team-dialog-actions"><x-button type="button" data-close-dialog data-return-url="{{ route('team.index') }}">Cancel</x-button><x-button>Make temporary password</x-button></div>
        </div>
        <p role="status" data-form-status></p>
        <div data-team-password-result hidden>
            <div class="team-password-value"><code></code><x-button type="button" data-team-copy>Copy</x-button></div>
            <p>Share this one-time display privately with the team member.</p>
            <div class="team-dialog-actions"><x-button type="button" data-close-dialog data-return-url="{{ route('team.index') }}">Done</x-button></div>
        </div>
    </form>
@elseif ($action === 'reactivate')
    <form class="team-form" method="post" action="{{ $update }}" data-api-form data-method="PATCH" data-workbench-close data-redirect="{{ route('team.index') }}">
        <input type="hidden" name="is_active" value="1">
        <p>Reactivate <strong>{{ $user->full_name }}</strong> ({{ $user->email }})?</p>
        <p role="status" data-form-status></p>
        <div class="team-dialog-actions"><x-button type="button" data-close-dialog data-return-url="{{ route('team.index') }}">Cancel</x-button><x-button>Confirm Reactivation</x-button></div>
    </form>
@else
    @php($deactivate = $action === 'deactivate')
    <form class="team-form" method="post" action="{{ route('api.accounts.users.moveTasks', $user->id) }}" data-team-handover data-return-url="{{ route('team.index') }}" @if($deactivate) data-deactivate-url="{{ $update }}" @endif>
        <p role="status" data-form-status>Counting open tasks…</p>
        <div class="team-form" data-team-handover-fields hidden>
            <p data-team-no-tasks hidden>{{ $user->full_name }} has no open tasks.@if ($deactivate) The account can be deactivated now. History is kept.@endif</p>
            <div class="team-form" data-team-has-tasks hidden>
                <p>{{ $user->full_name }} has open tasks. Choose who gets them.@if ($deactivate) The account is deactivated after the move. History is kept.@endif</p>
                <fieldset class="team-role-fields">
                    <legend class="visually-hidden">Roles to move</legend>
                    @foreach (['assigned' => 'Assigned to', 'leader' => 'Leader', 'manager' => 'Manager', 'member' => 'Member'] as $key => $label)
                        <label><input type="checkbox" name="roles" value="{{ $key }}" checked @disabled($deactivate && $key === 'assigned')>
                            {{ $label }} <strong data-team-role="{{ $key }}"></strong>
                        </label>
                    @endforeach
                </fieldset>
                @if ($deactivate)<p>Assigned tasks must move before deactivation.</p>@endif
                <x-forms.select label="Give the tasks to" name="to_user_id">
                    <option value="">Choose a person…</option>
                    @foreach ($handoverTargets as $target)<option value="{{ $target->id }}">{{ $target->full_name }}{{ $target->designation ? ' · '.$target->designation : '' }}</option>@endforeach
                </x-forms.select>
                <x-forms.input label="Reason" name="reason" minlength="3" :value="$deactivate ? 'Leaving the firm' : ''" />
                <details data-team-task-sample hidden><summary>Show tasks</summary><ul></ul></details>
                <p>Each person gets a notification. Every change is in the task history.</p>
            </div>
        </div>
        <div class="team-dialog-actions"><x-button type="button" data-close-dialog data-return-url="{{ route('team.index') }}">Cancel</x-button><x-button data-team-handover-submit disabled>{{ $deactivate ? 'Deactivate' : 'Move tasks' }}</x-button></div>
    </form>
@endif
