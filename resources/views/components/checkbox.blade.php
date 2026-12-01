@props(['name', 'label', 'checked' => false, 'value' => '1', 'help' => null])
@php
    $errorKey = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $isChecked = old($errorKey) !== null ? (bool) old($errorKey) : (bool) $checked;
@endphp
<label {{ $attributes->merge(['class' => 'flex items-start gap-3 text-sm']) }}>
    @unless (str_ends_with($name, '[]'))
        <input type="hidden" name="{{ $name }}" value="0">
    @endunless
    <input type="checkbox" name="{{ $name }}" value="{{ $value }}" @checked($isChecked)
        class="mt-0.5 size-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-slate-600 dark:bg-slate-900">
    <span>
        <span class="font-medium text-slate-700 dark:text-slate-200">{{ $label }}</span>
        @if ($help)
            <span class="block text-xs muted">{{ $help }}</span>
        @endif
    </span>
</label>
