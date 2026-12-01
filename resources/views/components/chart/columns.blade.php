{{-- Single-series column chart (SVG). $labels/$values are parallel arrays; $format formats a value for display. --}}
@props(['labels' => [], 'values' => [], 'format' => null, 'caption' => '', 'height' => 180])
@php
    $values = array_map(fn ($v) => (float) $v, $values);
    $count = max(1, count($values));
    $max = max(1, ...($values ?: [1]));
    $width = 600;
    $plotTop = 16;
    $plotBottom = $height - 24;
    $plotHeight = $plotBottom - $plotTop;
    $slot = $width / $count;
    $barWidth = max(4, min(36, $slot - 6));
    $fmt = $format ?? fn ($v) => rtrim(rtrim(number_format($v, 1), '0'), '.');
    $peak = $values ? array_search(max($values), $values, true) : null;
    $labelEvery = (int) ceil($count / 10);
@endphp
<figure {{ $attributes->merge(['class' => 'w-full']) }}>
    @if (array_sum($values) == 0)
        <x-empty :title="__('No data yet')" icon="chart" class="py-8" />
    @else
        <svg viewBox="0 0 {{ $width }} {{ $height }}" class="h-auto w-full" role="img" aria-label="{{ $caption }}">
            @foreach ([0, 0.5, 1] as $tick)
                @php $y = $plotBottom - $plotHeight * $tick; @endphp
                <line x1="0" x2="{{ $width }}" y1="{{ $y }}" y2="{{ $y }}" stroke="var(--chart-grid)" stroke-width="1" />
            @endforeach
            @foreach ($values as $i => $value)
                @php
                    $h = $value > 0 ? max(2, $plotHeight * $value / $max) : 0;
                    $x = $slot * $i + ($slot - $barWidth) / 2;
                    $y = $plotBottom - $h;
                @endphp
                <g class="group">
                    <rect x="{{ $slot * $i }}" y="{{ $plotTop }}" width="{{ $slot }}" height="{{ $plotHeight }}" fill="transparent"><title>{{ $labels[$i] ?? '' }}: {{ $fmt($value) }}</title></rect>
                    @if ($h > 0)
                        <path d="M{{ $x }},{{ $plotBottom }} V{{ $y + min(4, $h) }} q0,-{{ min(4, $h) }} {{ min(4, $barWidth / 2) }},-{{ min(4, $h) }} H{{ $x + $barWidth - min(4, $barWidth / 2) }} q{{ min(4, $barWidth / 2) }},0 {{ min(4, $barWidth / 2) }},{{ min(4, $h) }} V{{ $plotBottom }} Z" fill="var(--series-1)" class="pointer-events-none transition-opacity group-hover:opacity-80" />
                    @endif
                    @if ($i === $peak || $i === $count - 1)
                        <text x="{{ $x + $barWidth / 2 }}" y="{{ $y - 4 }}" text-anchor="middle" class="fill-slate-600 text-[11px] dark:fill-slate-300">{{ $fmt($value) }}</text>
                    @endif
                    @if ($i % $labelEvery === 0)
                        <text x="{{ $slot * $i + $slot / 2 }}" y="{{ $height - 6 }}" text-anchor="middle" class="fill-slate-500 text-[10px] dark:fill-slate-400">{{ $labels[$i] ?? '' }}</text>
                    @endif
                </g>
            @endforeach
        </svg>
        <details class="mt-1 text-xs muted">
            <summary class="cursor-pointer">{{ __('View as table') }}</summary>
            <table class="mt-2 w-full">
                @foreach ($values as $i => $value)
                    <tr><td class="py-0.5">{{ $labels[$i] ?? '' }}</td><td class="py-0.5 text-right tabular-nums">{{ $fmt($value) }}</td></tr>
                @endforeach
            </table>
        </details>
    @endif
</figure>
