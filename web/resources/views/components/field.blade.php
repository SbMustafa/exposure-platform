@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null])
<div>
    <label for="{{ $name }}" class="label">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}"
           @if ($type !== 'password') value="{{ old($name, $value) }}" @endif
           {{ $attributes->class(['input', 'border-red-400' => $errors->has($name)]) }}
           @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
    @if ($hint)<p class="mt-1.5 text-xs text-muted">{{ $hint }}</p>@endif
    @error($name)<p id="{{ $name }}-error" class="error">{{ $message }}</p>@enderror
</div>
