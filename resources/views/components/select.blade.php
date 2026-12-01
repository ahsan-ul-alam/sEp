@props(['name', 'label' => null, 'options' => [], 'value' => null, 'required' => false, 'placeholder' => null, 'help' => null, 'id' => null, 'multiple' => false])
@php
    $id ??= 'f_'.str_replace(['[', ']', '.'], '_', $name);
    $errorKey = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $serverError = $errors->first($errorKey);
    $current = old($errorKey, $value);
    $selected = collect(is_array($current) ? $current : [$current])->map(fn ($v) => $v instanceof \BackedEnum ? (string) $v->value : (string) $v)->all();
@endphp
<div {{ $attributes->only('class') }}>
    @if ($label)
        <label for="{{ $id }}" class="label">{{ $label }} @if ($required)<span class="text-red-500" aria-hidden="true">*</span>@endif</label>
    @endif
    <select id="{{ $id }}" name="{{ $name }}" @if ($required) required @endif @if ($multiple) multiple @endif
        {{ $attributes->except('class')->merge(['class' => 'input'.($serverError ? ' input-error' : '')]) }}
        x-bind:aria-invalid="(typeof errors !== 'undefined' && errors['{{ $errorKey }}']) ? 'true' : 'false'">
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected(in_array((string) $optionValue, $selected, true))>{{ $optionLabel }}</option>
        @endforeach
    </select>
    @if ($help)
        <p class="mt-1 text-xs muted">{{ $help }}</p>
    @endif
    <p class="field-error" role="alert"
        x-show="(typeof errors !== 'undefined' && errors['{{ $errorKey }}']) || {{ $serverError ? 'true' : 'false' }}"
        x-text="(typeof errors !== 'undefined' && errors['{{ $errorKey }}']) ? errors['{{ $errorKey }}'][0] : @js($serverError)"
        @if (! $serverError) style="display:none" @endif>{{ $serverError }}</p>
</div>
