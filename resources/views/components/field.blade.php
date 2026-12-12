@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'hint' => null, 'required' => false])
<div {{ $attributes->only('class') }}>
    @if ($label)<label for="{{ $name }}" class="label">{{ $label }}@if ($required) <span class="text-rose-500">*</span>@endif</label>@endif
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ $type === 'password' ? '' : old(str_replace(['[', ']'], ['.', ''], $name), $value) }}" @if ($required) required @endif
        {{ $attributes->except('class')->merge(['class' => 'input']) }}>
    @if ($hint)<p class="hint">{{ $hint }}</p>@endif
    @error(str_replace(['[', ']'], ['.', ''], $name))<p class="error">{{ $message }}</p>@enderror
</div>
