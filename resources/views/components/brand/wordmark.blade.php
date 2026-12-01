{{-- "Sellbees Portal" lockup. tone: light (on dark backgrounds) | dark (on light backgrounds). --}}
@props(['tone' => 'dark', 'size' => 'md'])
@php
    [$first, $rest] = array_pad(explode(' ', config('hr.brand'), 2), 2, '');
    $markSize = ['sm' => 'size-8', 'md' => 'size-9', 'lg' => 'size-12'][$size];
    $textSize = ['sm' => 'text-base', 'md' => 'text-lg', 'lg' => 'text-2xl'][$size];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5']) }}>
    <x-brand.mark :class="$markSize.' shrink-0 drop-shadow-[0_4px_12px_rgba(240,163,10,0.35)]'" />
    <span class="font-display {{ $textSize }} leading-none font-extrabold tracking-tight {{ $tone === 'light' ? 'text-white' : 'text-ink-900 dark:text-white' }}">
        {{ $first }}@if ($rest)<span class="font-semibold {{ $tone === 'light' ? 'text-brand-300' : 'text-brand-600 dark:text-brand-300' }}"> {{ $rest }}</span>@endif
    </span>
</span>
