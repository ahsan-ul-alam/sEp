@props(['title', 'subtitle' => null, 'back' => null, 'eyebrow' => null])
<div class="mb-7 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
    <div class="min-w-0">
        @if ($back)
            <a href="{{ $back }}" class="no-print mb-3 inline-flex items-center gap-1.5 rounded-lg bg-ink-900/[0.04] px-2.5 py-1 text-xs font-bold text-ink-500 transition hover:bg-ink-900/[0.08] hover:text-ink-900 dark:bg-white/5 dark:text-ink-300 dark:hover:text-white">&larr; {{ __('Back') }}</a>
        @endif
        @if ($eyebrow)
            <p class="eyebrow mb-1.5">{{ $eyebrow }}</p>
        @endif
        <h1 class="truncate font-display text-[1.75rem] leading-tight font-extrabold tracking-tight text-ink-900 sm:text-[2rem] dark:text-white">{{ $title }}</h1>
        @if ($subtitle)
            <p class="mt-1.5 max-w-3xl text-sm text-ink-400 dark:text-ink-300">{{ $subtitle }}</p>
        @endif
    </div>
    @if (trim($slot) !== '')
        <div class="no-print flex flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</div>
