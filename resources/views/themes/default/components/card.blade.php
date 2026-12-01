@props(['heading' => null])
<section {{ $attributes->class('workspace-panel') }}>
    @if ($heading)<h2>{{ $heading }}</h2>@endif
    {{ $slot }}
</section>
