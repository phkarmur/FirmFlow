@props(['type' => 'success'])
<div {{ $attributes->class(['auth-alert', 'auth-alert-error' => $type === 'error', 'auth-alert-success' => $type !== 'error']) }}
    role="{{ $type === 'error' ? 'alert' : 'status' }}">{{ $slot }}</div>
