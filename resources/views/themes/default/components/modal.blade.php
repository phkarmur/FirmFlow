@props(['id', 'heading'])
<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-title" {{ $attributes }}>
    <form method="dialog" class="settings-form">
        <h2 id="{{ $id }}-title">{{ $heading }}</h2>
        {{ $slot }}
        <div class="dialog-actions">
            <x-button value="cancel" autofocus>Cancel</x-button>
            <x-button value="confirm">Continue</x-button>
        </div>
    </form>
</dialog>
