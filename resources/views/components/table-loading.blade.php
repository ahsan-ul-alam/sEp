{{-- Overlay skeleton shown while an ajaxTable region reloads. --}}
<div x-show="loading" x-cloak class="absolute inset-0 z-10 space-y-3 bg-white/70 p-5 backdrop-blur-[1px] dark:bg-slate-900/70" aria-live="polite" aria-busy="true">
    <span class="sr-only">{{ __('Loading…') }}</span>
    @for ($i = 0; $i < 5; $i++)
        <div class="skeleton h-8"></div>
    @endfor
</div>
