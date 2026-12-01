<div {{ $attributes->class(['workspace-panel', 'table-scroll']) }}>
    <table>{{ $slot }}</table>
    {{ $footer ?? '' }}
</div>
