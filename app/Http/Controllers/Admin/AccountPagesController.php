<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CatalogSection;
use App\Enums\UserRole;
use App\Services\ComplianceCalendar;
use App\Services\ServiceCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class AccountPagesController
{
    public function team(Request $request): View
    {
        $actor = $request->user();
        abort_unless($actor->isAdmin() && $actor->firm, 403);
        $search = $request->string('search')->trim()->limit(254)->toString();
        $role = UserRole::tryFrom($request->string('role')->toString());
        $team = $actor->firm->users();
        $users = (clone $team)->with(['branches', 'firm'])->when($search !== '', function ($query) use ($search): void {
            $query->where(fn ($fields) => $fields->whereLike('full_name', '%'.$search.'%')
                ->orWhereLike('email', '%'.$search.'%')->orWhereLike('designation', '%'.$search.'%'));
        })->when($role, fn ($query) => $query->where('system_role', $role->value))
            ->orderBy('full_name')->orderBy('id')->paginate(25)->appends($request->except('fragment'));

        return view($request->query('fragment') === 'directory' ? 'admin.users.directory' : 'admin.users.index', [
            'users' => $users,
            'branches' => $actor->firm->branches()->where('is_active', true)->orderBy('name')->get(),
            'search' => $search,
            'role' => $role,
            'summary' => [
                'Total Staff' => (clone $team)->count(),
                'Active Members' => (clone $team)->where('is_active', true)->count(),
                'Firm Admins' => (clone $team)->whereIn('system_role', [UserRole::Superadmin->value, UserRole::Admin->value])->count(),
                'Staff / Articles' => $team->where('system_role', UserRole::Staff->value)->count(),
            ],
        ]);
    }

    public function edit(Request $request, string $id): View
    {
        $actor = $request->user();
        abort_unless($actor->isAdmin() && $actor->firm, 403);
        $user = $actor->firm->users()->with('branches')->findOrFail($id);
        Gate::authorize('manage', $user);

        $action = $request->string('action', 'edit')->toString();
        abort_unless(in_array($action, ['edit', 'move', 'deactivate', 'reactivate', 'password'], true), 404);
        abort_if(in_array($action, ['deactivate', 'reactivate', 'password'], true) && $actor->is($user), 403);
        abort_if(($action === 'reactivate' && $user->is_active) || (in_array($action, ['move', 'deactivate', 'password'], true) && ! $user->is_active), 404);

        return view($request->boolean('fragment') ? 'admin.users.action' : 'admin.users.edit', [
            'user' => $user, 'action' => $action,
            'handoverTargets' => $actor->firm->users()->where('is_active', true)->whereKeyNot($id)->orderBy('full_name')->get(),
            'breadcrumbs' => ['Team' => route('team.index'), $user->full_name => null],
        ]);
    }

    public function settings(Request $request, ServiceCatalog $catalog, ComplianceCalendar $calendar): View
    {
        $actor = $request->user();
        abort_unless($actor->isAdmin() && $actor->firm, 403);

        return view('admin.settings.index', [
            'firm' => $actor->firm,
            'hasTasks' => $actor->firm->hasTasks(),
            'events' => $catalog->listing(CatalogSection::Calendar, $request)->get()
                ->map(fn ($event) => [$event, $calendar->details($event)]),
            'canManage' => true,
        ]);
    }
}
