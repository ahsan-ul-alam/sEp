{{-- Single-series horizontal bar list. Labels and values are always visible as text (no color-only encoding). --}}
@props(['items' => [], 'format' => null, 'max' => null])
@php
    $fmt = $format ?? fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $max = $max ?? max(1, ...(array_values($items) ?: [1]));
@endphp
<div {{ $attributes->merge(['class' => 'space-y-2.5']) }}>
    @forelse ($items as $label => $value)
        <div title="{{ $label }}: {{ $fmt($value) }}">
            <div class="flex justify-between gap-2 text-xs">
                <span class="truncate text-slate-700 dark:text-slate-300">{{ $label }}</span>
                <span class="shrink-0 font-medium tabular-nums text-slate-900 dark:text-white">{{ $fmt($value) }}</span>
            </div>
            <div class="mt-1 h-2 rounded-full bg-slate-100 dark:bg-slate-800">
                <div class="h-2 rounded-full" style="background: var(--series-1); width: {{ $max > 0 ? max(0, min(100, $value / $max * 100)) : 0 }}%"></div>
            </div>
        </div>
    @empty
        <x-empty :title="__('No data yet')" icon="chart" class="py-6" />
    @endforelse
</div>
