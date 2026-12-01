@props(['label', 'name', 'id' => null, 'type' => 'text', 'value' => null])
<label for="{{ $id ?? $name }}">{{ $label }}
    <input id="{{ $id ?? $name }}" name="{{ $name }}" type="{{ $type }}"
        @if ($value !== null && $type !== 'password') value="{{ old($name, $value) }}" @endif
        @error($name) aria-invalid="true" aria-describedby="{{ $id ?? $name }}-error" @enderror
        {{ $attributes }}>
    @error($name)<span id="{{ $id ?? $name }}-error" class="field-error">{{ $message }}</span>@enderror
</label>
