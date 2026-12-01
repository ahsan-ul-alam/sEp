@props(['label', 'value', 'icon' => 'chart', 'tone' => 'brand', 'href' => null, 'hint' => null])
@php
    $tones = [
        'brand' => 'bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-100',
        'green' => 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-300',
        'red' => 'bg-red-50 text-red-600 dark:bg-red-500/10 dark:text-red-300',
        'amber' => 'bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-300',
        'blue' => 'bg-blue-50 text-blue-600 dark:bg-blue-500/10 dark:text-blue-300',
        'purple' => 'bg-violet-50 text-violet-600 dark:bg-violet-500/10 dark:text-violet-300',
    ];
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'card card-body flex items-center gap-4 transition'.($href ? ' hover:border-brand-200 dark:hover:border-brand-500/30' : '')]) }}>
    <span class="grid size-11 shrink-0 place-items-center rounded-xl {{ $tones[$tone] ?? $tones['brand'] }}">
        <x-icon :name="$icon" />
    </span>
    <div class="min-w-0">
        <p class="truncate text-xs font-medium muted">{{ $label }}</p>
        <p class="truncate text-xl font-semibold text-slate-900 dark:text-white">{{ $value }}</p>
        @if ($hint)
            <p class="truncate text-xs muted">{{ $hint }}</p>
        @endif
    </div>
</{{ $tag }}>
