@props(['tone' => 'neutral'])
<span {{ $attributes->class(['badge', 'badge-positive' => $tone === 'positive']) }}>{{ $slot }}</span>
