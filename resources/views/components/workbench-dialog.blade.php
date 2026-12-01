@props(['id', 'heading'])
<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-heading" data-workbench-dialog {{ $attributes->class('workbench-dialog') }}>
    <header class="page-heading">
        <h2 id="{{ $id }}-heading" tabindex="-1">{{ $heading }}</h2>
        <form method="dialog"><button type="submit" title="Close" aria-label="Close"><x-theme::icon name="X" /></button></form>
    </header>
    <div data-workbench-content>{{ $slot }}</div>
</dialog>
