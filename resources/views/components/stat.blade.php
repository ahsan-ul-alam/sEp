@props(['label', 'value', 'icon' => 'chart', 'tone' => 'brand', 'href' => null, 'hint' => null])
@php
    $tones = [
        'brand' => 'bg-brand-400/15 text-brand-700 dark:text-brand-300',
        'green' => 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300',
        'red' => 'bg-red-500/12 text-red-700 dark:text-red-300',
        'amber' => 'bg-orange-500/12 text-orange-700 dark:text-orange-300',
        'blue' => 'bg-sky-500/12 text-sky-700 dark:text-sky-300',
        'purple' => 'bg-violet-500/12 text-violet-700 dark:text-violet-300',
    ];
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'card group relative flex items-center gap-4 overflow-hidden p-4 transition'.($href ? ' hover:-translate-y-0.5 hover:border-brand-300/60 hover:shadow-[var(--shadow-honey)]' : '')]) }}>
    <span class="hex grid size-12 shrink-0 place-items-center {{ $tones[$tone] ?? $tones['brand'] }}">
        <x-icon :name="$icon" class="size-5" />
    </span>
    <div class="min-w-0">
        <p class="truncate text-[12px] font-bold tracking-wide text-ink-400 uppercase dark:text-ink-300">{{ $label }}</p>
        <p class="truncate font-display text-2xl font-extrabold tracking-tight text-ink-900 tabular-nums dark:text-white">{{ $value }}</p>
        @if ($hint)
            <p class="truncate text-xs text-ink-400">{{ $hint }}</p>
        @endif
    </div>
    @if ($href)
        <x-icon name="chevron-down" class="absolute top-4 right-4 size-4 -rotate-90 text-ink-200 transition group-hover:text-brand-500 dark:text-ink-600" />
    @endif
</{{ $tag }}>
