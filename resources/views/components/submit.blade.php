@props(['variant' => 'primary', 'label' => null])
<button type="submit" {{ $attributes->merge(['class' => 'btn btn-'.$variant]) }} x-bind:disabled="busy" x-bind:aria-busy="busy">
    <svg x-show="busy" x-cloak class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"></circle>
        <path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path>
    </svg>
    {{ $label ?? $slot }}
</button>
