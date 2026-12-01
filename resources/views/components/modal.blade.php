@props(['title', 'trigger' => null, 'triggerClass' => 'btn btn-secondary', 'maxWidth' => 'max-w-lg'])
<div x-data="{ open: false }" x-on:ajax-success.window="open = false" {{ $attributes->only('class') }}>
    <button type="button" class="{{ $triggerClass }}" x-on:click="open = true">{{ $trigger }}</button>
    <template x-teleport="body">
        <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center" role="dialog" aria-modal="true" x-on:keydown.escape.window="open = false">
            <div class="absolute inset-0 bg-slate-950/40 backdrop-blur-sm" x-on:click="open = false"></div>
            <div class="card relative w-full {{ $maxWidth }} max-h-[90vh] overflow-y-auto" x-effect="open && $nextTick(() => $el.querySelector('input:not([type=hidden]),select,textarea')?.focus())">
                <header class="flex items-center justify-between border-b border-slate-100 px-5 py-4 dark:border-slate-800">
                    <h2 class="card-title">{{ $title }}</h2>
                    <button type="button" class="btn-ghost btn btn-sm" x-on:click="open = false" aria-label="{{ __('Close') }}"><x-icon name="x" class="size-4" /></button>
                </header>
                <div class="card-body">{{ $slot }}</div>
            </div>
        </div>
    </template>
</div>
