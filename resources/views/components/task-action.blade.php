@props(['endpoint', 'method' => 'POST', 'reload' => true])
<form method="post" action="{{ $endpoint }}" data-api-form data-method="{{ $method }}" @if($reload) data-reload @endif
    {{ $attributes->class('settings-form task-action') }}>
    {{ $slot }}
    <p role="status" data-form-status></p>
</form>
