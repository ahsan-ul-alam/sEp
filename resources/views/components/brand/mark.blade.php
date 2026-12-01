{{-- Sellbees hexagon bee mark. --}}
@props(['class' => 'size-9'])
<svg {{ $attributes->merge(['class' => $class]) }} viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <path d="M24 2.5 42.6 13.25v21.5L24 45.5 5.4 34.75v-21.5L24 2.5Z" fill="#FBB924"/>
    <path d="M24 2.5 42.6 13.25v21.5L24 45.5 5.4 34.75v-21.5L24 2.5Z" fill="url(#sb-shine)"/>
    <ellipse cx="17.5" cy="15.5" rx="6.2" ry="3.6" transform="rotate(-28 17.5 15.5)" fill="#fff" fill-opacity=".9"/>
    <ellipse cx="30.5" cy="15.5" rx="6.2" ry="3.6" transform="rotate(28 30.5 15.5)" fill="#fff" fill-opacity=".9"/>
    <rect x="15" y="20" width="18" height="16" rx="8" fill="#0A0E16"/>
    <path d="M15.6 25.5h16.8M15.6 30.5h16.8" stroke="#FBB924" stroke-width="2.6"/>
    <defs>
        <linearGradient id="sb-shine" x1="10" y1="4" x2="38" y2="44" gradientUnits="userSpaceOnUse">
            <stop stop-color="#FFE08A"/>
            <stop offset="1" stop-color="#F0A30A" stop-opacity="0"/>
        </linearGradient>
    </defs>
</svg>
