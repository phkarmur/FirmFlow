<header class="workspace-header">
    <div class="workspace-brand">
        <button type="button" class="menu-toggle" aria-label="Open menu" aria-expanded="false" aria-controls="workspace-menu" data-menu-toggle><x-theme::icon name="Menu" /></button>
        <a class="workspace-brand" href="{{ route('dashboard.index') }}">
            @if ($firm?->logo)
                <img src="{{ '/media/'.$firm->logo }}" width="36" height="36" alt="">
            @elseif (config('theme.logo'))
                <img src="{{ asset(config('theme.logo')) }}" width="36" height="36" alt="">
            @else
                <span class="brand-mark" aria-hidden="true">FF</span>
            @endif
            <span class="brand-description">
                <strong>{{ config('app.name') }} <span class="practice-badge">CA Practice</span></strong>
                @if (config('theme.header.show_firm_name') && $firm)
                    <small>{{ $firm->name }}</small>
                @endif
            </span>
        </a>
    </div>
    @if (Route::has('tasks.index'))
        <form class="global-search" action="{{ route('tasks.index') }}" method="get" role="search">
            <x-theme::icon name="Search" class="global-search-icon" />
            <input type="search" name="search" autocomplete="off" aria-label="Search tasks" placeholder="Search tasks, clients, GSTIN or full PAN — press Enter" data-global-search>
            <kbd aria-hidden="true">/</kbd>
        </form>
    @endif
    <div class="workspace-account">
        <details class="notification-popover" data-notifications data-index="{{ route('api.notifications.index') }}"
            data-unread="{{ route('api.notifications.unread') }}" data-read-all="{{ route('api.notifications.readAll') }}">
            <summary aria-label="Notifications" title="Notifications"><x-theme::icon name="Bell" /> <span data-notification-count hidden></span></summary>
            <section aria-label="Recent notifications">
                <div class="page-heading"><strong>Notifications</strong><button type="button" data-notification-read-all>Mark all read</button></div>
                <div data-notification-results aria-live="polite"></div>
            </section>
        </details>
        <a class="profile-link" href="{{ route('profile') }}" aria-label="My profile">{{ $actor->full_name }}<small>@if ($actor->isSuperadmin())<x-theme::icon name="Shield" />@endif {{ ucfirst($actor->system_role->value) }}</small></a>
        <form method="post" action="{{ route('auth.logout') }}">
            @csrf
            <button type="submit" aria-label="Sign out" title="Sign out"><x-theme::icon name="LogOut" /></button>
        </form>
    </div>
</header>
