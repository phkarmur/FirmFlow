@props(['label', 'name', 'id' => null])
<label for="{{ $id ?? $name }}">{{ $label }}
    <select name="{{ $name }}" id="{{ $id ?? $name }}" {{ $attributes }}>{{ $slot }}</select>
    @error($name)<span class="field-error">{{ $message }}</span>@enderror
</label>
