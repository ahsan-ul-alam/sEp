@props(['title' => __('Nothing here yet'), 'message' => null, 'icon' => 'inbox'])
<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center px-6 py-12 text-center']) }}>
    <span class="mb-3 grid size-12 place-items-center rounded-2xl bg-slate-100 text-slate-400 dark:bg-slate-800">
        <x-icon :name="$icon" class="size-6" />
    </span>
    <p class="text-sm font-semibold text-slate-900 dark:text-white">{{ $title }}</p>
    @if ($message)
        <p class="mt-1 max-w-sm text-sm muted">{{ $message }}</p>
    @endif
    @if (trim($slot) !== '')
        <div class="mt-4">{{ $slot }}</div>
    @endif
</div>
