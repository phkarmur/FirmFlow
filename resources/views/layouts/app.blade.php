@php
    $theme = 'themes.'.config('theme.name');
    $actor = auth()->user();
    $firm = $actor->firm;
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include($theme.'.partials.head')
    @include($theme.'.partials.scripts')
</head>
<body class="workspace" data-theme-mode="{{ config('theme.mode') }}">
    <a class="skip-link" href="#workspace-main">Skip to content</a>
    @include($theme.'.partials.header')
    <div class="workspace-layout">
        @include($theme.'.partials.sidebar')
        <main class="workspace-main" id="workspace-main">
            @include($theme.'.partials.breadcrumbs')
            @include($theme.'.partials.alerts')
            @yield('content')
        </main>
    </div>
    @include($theme.'.partials.footer')
    <x-theme::modal id="account-confirmation" heading="Confirm change">
        <p data-confirmation-text></p>
    </x-theme::modal>
    @stack('scripts')
</body>
</html>
