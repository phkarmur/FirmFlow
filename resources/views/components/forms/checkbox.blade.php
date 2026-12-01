@props(['label', 'name', 'checked' => false])
<label class="check-row">
    <input type="checkbox" name="{{ $name }}" value="1" @checked($checked) {{ $attributes }}>
    {{ $label }}
</label>
