@props(['title' => __('Nothing here yet'), 'message' => null, 'icon' => 'inbox'])
<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center px-6 py-12 text-center']) }}>
    <span class="relative mb-4 grid size-14 place-items-center">
        <span class="hex absolute inset-0 bg-brand-400/15"></span>
        <x-icon :name="$icon" class="relative size-6 text-brand-700 dark:text-brand-300" />
    </span>
    <p class="font-display text-base font-bold text-ink-900 dark:text-white">{{ $title }}</p>
    @if ($message)
        <p class="mt-1 max-w-sm text-sm muted">{{ $message }}</p>
    @endif
    @if (trim($slot) !== '')
        <div class="mt-5">{{ $slot }}</div>
    @endif
</div>
