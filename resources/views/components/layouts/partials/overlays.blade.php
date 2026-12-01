{{-- Toast notifications --}}
<div class="no-print pointer-events-none fixed inset-x-0 bottom-4 z-[60] flex flex-col items-center gap-2 px-4 sm:items-end sm:pr-6" aria-live="polite" x-data>
    <template x-for="toast in $store.toasts.items" :key="toast.id">
        <div class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-2xl border px-4 py-3 text-sm shadow-lg glass"
            :class="toast.type === 'error' ? 'border-red-200 text-red-800 dark:text-red-200' : 'border-emerald-200 text-emerald-800 dark:text-emerald-200'"
            x-transition.opacity role="status">
            <span class="mt-0.5 size-2 shrink-0 rounded-full" :class="toast.type === 'error' ? 'bg-red-500' : 'bg-emerald-500'"></span>
            <p class="flex-1" x-text="toast.message"></p>
            <button type="button" class="opacity-60 hover:opacity-100" x-on:click="$store.toasts.remove(toast.id)" aria-label="{{ __('Dismiss') }}">&times;</button>
        </div>
    </template>
</div>

{{-- Confirmation modal --}}
<div x-data x-show="$store.confirm.open" x-cloak class="no-print fixed inset-0 z-[70] flex items-end justify-center p-4 sm:items-center" role="alertdialog" aria-modal="true"
    x-on:keydown.escape.window="$store.confirm.open && $store.confirm.answer(false)">
    <div class="absolute inset-0 bg-slate-950/40 backdrop-blur-sm" x-on:click="$store.confirm.answer(false)"></div>
    <div class="card relative w-full max-w-md p-6" x-effect="$store.confirm.open && $nextTick(() => $refs.confirmYes.focus())">
        <h2 class="text-base font-semibold text-slate-900 dark:text-white" x-text="$store.confirm.title"></h2>
        <p class="mt-2 text-sm muted" x-text="$store.confirm.message"></p>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" class="btn btn-secondary" x-on:click="$store.confirm.answer(false)">{{ __('Cancel') }}</button>
            <button type="button" x-ref="confirmYes" class="btn" :class="$store.confirm.danger ? 'btn-danger' : 'btn-primary'" x-on:click="$store.confirm.answer(true)">{{ __('Confirm') }}</button>
        </div>
    </div>
</div>

@foreach (['success' => 'success', 'error' => 'error', 'status' => 'success'] as $key => $type)
    @if (session($key))
        <div x-data x-init="$store.toasts.push(@js(session($key)), '{{ $type }}')"></div>
    @endif
@endforeach
