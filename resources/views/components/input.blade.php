@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'required' => false, 'help' => null, 'id' => null])
@php
    $id ??= 'f_'.str_replace(['[', ']', '.'], '_', $name);
    $errorKey = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $serverError = $errors->first($errorKey);
    $current = $type === 'password' || $type === 'file' ? null : old($errorKey, $value);
@endphp
<div {{ $attributes->only('class')->merge(['class' => '']) }}>
    @if ($label)
        <label for="{{ $id }}" class="label">{{ $label }} @if ($required)<span class="text-red-500" aria-hidden="true">*</span>@endif</label>
    @endif
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
        @if ($current !== null) value="{{ $current }}" @endif
        @if ($required) required @endif
        {{ $attributes->except('class')->merge(['class' => 'input'.($serverError ? ' input-error' : '')]) }}
        x-bind:aria-invalid="(typeof errors !== 'undefined' && errors['{{ $errorKey }}']) ? 'true' : '{{ $serverError ? 'true' : 'false' }}'"
        aria-describedby="{{ $id }}_error">
    @if ($help)
        <p class="mt-1 text-xs muted">{{ $help }}</p>
    @endif
    <p id="{{ $id }}_error" class="field-error" role="alert"
        x-show="(typeof errors !== 'undefined' && errors['{{ $errorKey }}']) || {{ $serverError ? 'true' : 'false' }}"
        x-text="(typeof errors !== 'undefined' && errors['{{ $errorKey }}']) ? errors['{{ $errorKey }}'][0] : @js($serverError)"
        @if (! $serverError) style="display:none" @endif>{{ $serverError }}</p>
</div>
