@props(['label', 'name', 'value' => ''])
<label for="{{ $name }}">{{ $label }}
    <textarea name="{{ $name }}" id="{{ $name }}" {{ $attributes }}>{{ old($name, $value) }}</textarea>
    @error($name)<span class="field-error">{{ $message }}</span>@enderror
</label>
