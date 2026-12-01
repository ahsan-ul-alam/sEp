@props(['name', 'label' => null, 'value' => null, 'required' => false, 'rows' => 3, 'help' => null, 'id' => null])
@php
    $id ??= 'f_'.str_replace(['[', ']', '.'], '_', $name);
    $errorKey = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $serverError = $errors->first($errorKey);
@endphp
<div {{ $attributes->only('class') }}>
    @if ($label)
        <label for="{{ $id }}" class="label">{{ $label }} @if ($required)<span class="text-red-500" aria-hidden="true">*</span>@endif</label>
    @endif
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" @if ($required) required @endif
        {{ $attributes->except('class')->merge(['class' => 'input'.($serverError ? ' input-error' : '')]) }}
        x-bind:aria-invalid="(typeof errors !== 'undefined' && errors['{{ $errorKey }}']) ? 'true' : 'false'">{{ old($errorKey, $value) }}</textarea>
    @if ($help)
        <p class="mt-1 text-xs muted">{{ $help }}</p>
    @endif
    <p class="field-error" role="alert"
        x-show="(typeof errors !== 'undefined' && errors['{{ $errorKey }}']) || {{ $serverError ? 'true' : 'false' }}"
        x-text="(typeof errors !== 'undefined' && errors['{{ $errorKey }}']) ? errors['{{ $errorKey }}'][0] : @js($serverError)"
        @if (! $serverError) style="display:none" @endif>{{ $serverError }}</p>
</div>
