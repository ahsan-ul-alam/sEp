@props(['title', 'subtitle' => null, 'back' => null])
<div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
    <div class="min-w-0">
        @if ($back)
            <a href="{{ $back }}" class="no-print mb-2 inline-flex items-center gap-1 text-xs font-medium muted hover:text-slate-900 dark:hover:text-white">&larr; {{ __('Back') }}</a>
        @endif
        <h1 class="truncate text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">{{ $title }}</h1>
        @if ($subtitle)
            <p class="mt-1 text-sm muted">{{ $subtitle }}</p>
        @endif
    </div>
    @if (trim($slot) !== '')
        <div class="no-print flex flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</div>
