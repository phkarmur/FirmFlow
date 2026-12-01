<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title') · {{ config('app.name') }}</title>
@if (config('theme.favicon'))
    <link rel="icon" href="{{ asset(config('theme.favicon')) }}">
@endif
<style>
    :root {
        --theme-primary: {{ config('theme.primary_color') }};
        --theme-secondary: {{ config('theme.secondary_color') }};
    }
</style>
@stack('head')
