@php($theme = 'themes.'.config('theme.name'))
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include($theme.'.partials.head')
    @include($theme.'.partials.scripts')
</head>
<body class="guest" data-theme-mode="{{ config('theme.mode') }}">
    <main class="auth-card">
        <header class="auth-header">
            @if (config('theme.logo'))
                <img src="{{ asset(config('theme.logo')) }}" width="48" height="48" alt="">
            @else
                <span class="auth-mark" aria-hidden="true">FF</span>
            @endif
            <h1>{{ config('app.name') }}</h1>
            <p>Chartered Accountant &amp; Tax Practice Management System</p>
        </header>
        @include($theme.'.partials.alerts')
        @yield('content')
    </main>
    @stack('scripts')
</body>
</html>
