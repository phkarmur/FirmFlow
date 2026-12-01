<div class="team-directory">
    <x-theme::table>
        <thead><tr><th scope="col">Member Name</th><th scope="col">System Role</th><th scope="col">Designation</th><th scope="col">Primary Branch</th><th scope="col">Status</th><th scope="col">Can create tasks</th><th scope="col">Actions</th></tr></thead>
        <tbody>
            @forelse ($users as $user)
                @php
                    $mine = auth()->user()->is($user);
                    $edit = route('team.edit', $user->id);
                    $roleLabel = match ($user->system_role) {
                        \App\Enums\UserRole::Superadmin => 'Superadmin',
                        \App\Enums\UserRole::Admin => 'Admin / Partner',
                        \App\Enums\UserRole::Staff => 'Staff',
                    };
                    $initials = collect(preg_split('/\s+/', trim($user->full_name), -1, PREG_SPLIT_NO_EMPTY))
                        ->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
                @endphp
                <tr>
                    <td><div class="team-person"><span aria-hidden="true">{{ $initials ?: 'U' }}</span>
                        <div><strong>{{ $user->full_name }}</strong> @if ($mine)<x-badge>You</x-badge>@endif<small>{{ $user->email }}</small></div>
                    </div></td>
                    <td><x-badge :class="$user->isSuperadmin() ? 'team-owner' : ''">{{ $roleLabel }}</x-badge></td>
                    <td>{{ $user->designation ?: 'Not set' }}</td>
                    <td>{{ ($user->branches->firstWhere('pivot.is_default', true) ?? $user->branches->first())?->name ?? 'Head Office' }}</td>
                    <td><x-badge :tone="$user->is_active ? 'positive' : 'neutral'" :class="$user->is_active ? '' : 'team-danger'">{{ $user->is_active ? 'Active' : 'Deactivated' }}</x-badge></td>
                    <td>
                        @if ($user->isAdmin())
                            Always (admin)
                        @else
                            <form class="team-permission" method="post" action="{{ route('api.accounts.users.update', $user->id) }}" data-team-permission>
                                <select name="can_create_tasks" data-nullable aria-label="Can {{ $user->full_name }} create tasks">
                                    <option value="" @selected($user->can_create_tasks === null)>Firm default ({{ $user->firm->staff_can_create_task ? 'allowed' : 'blocked' }})</option>
                                    <option value="1" @selected($user->can_create_tasks === true)>Allow</option>
                                    <option value="0" @selected($user->can_create_tasks === false)>Block</option>
                                </select>
                                <small data-team-effective>Now: {{ $user->mayCreateTasks() ? 'can create' : 'cannot create' }}</small>
                                <p role="status" data-form-status></p>
                            </form>
                        @endif
                    </td>
                    <td><div class="team-actions">@can('manage', $user)
                        <a href="{{ $edit }}" data-open-dialog="team-action" data-dialog-title="Edit {{ $user->full_name }}">Edit</a>
                        @if ($user->is_active)
                            <a href="{{ route('team.edit', [$user->id, 'action' => 'move']) }}" data-open-dialog="team-action" data-dialog-title="Move open tasks of {{ $user->full_name }}">Move tasks</a>
                        @endif
                        @unless ($mine)
                            @if ($user->is_active)
                                <a href="{{ route('team.edit', [$user->id, 'action' => 'password']) }}" data-open-dialog="team-action" data-dialog-title="Reset password: {{ $user->full_name }}">Reset password</a>
                            @endif
                            <a class="{{ $user->is_active ? 'team-danger' : '' }}" href="{{ route('team.edit', [$user->id, 'action' => $user->is_active ? 'deactivate' : 'reactivate']) }}"
                               data-open-dialog="team-action" data-dialog-title="{{ $user->is_active ? 'Deactivate' : 'Reactivate' }} {{ $user->full_name }}">{{ $user->is_active ? 'Deactivate' : 'Reactivate' }}</a>
                        @endunless
                    @endcan</div></td>
                </tr>
            @empty
                <tr><td colspan="7">No team members match your search.</td></tr>
            @endforelse
        </tbody>
        <x-slot:footer>
            <p>Showing {{ $users->count() }} of {{ $summary['Total Staff'] }} team members</p>
            <x-theme::pagination :pages="$users" label="Team pages" />
        </x-slot:footer>
    </x-theme::table>
</div>
