<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('components.layouts.partials.head')
</head>
<body class="min-h-screen bg-cream dark:bg-ink-950">
    <div class="grid min-h-screen lg:grid-cols-[1.05fr_1fr]">
        {{-- Brand panel --}}
        <aside class="honeycomb-dark relative hidden overflow-hidden bg-ink-950 p-12 text-white lg:flex lg:flex-col">
            <div class="pointer-events-none absolute -top-40 -left-40 size-[34rem] rounded-full bg-brand-500/20 blur-3xl"></div>
            <div class="pointer-events-none absolute -right-24 -bottom-48 size-[30rem] rounded-full bg-brand-400/10 blur-3xl"></div>

            <x-brand.wordmark tone="light" size="lg" class="relative" />

            <div class="relative my-auto max-w-lg">
                <p class="eyebrow text-brand-300">{{ __('Attendance · HR · Payroll') }}</p>
                <h1 class="mt-4 font-display text-5xl leading-[1.05] font-extrabold tracking-tight">
                    {{ __('Your whole team,') }}<br>
                    <span class="bg-gradient-to-r from-brand-200 via-brand-400 to-brand-500 bg-clip-text text-transparent">{{ __('working in sync.') }}</span>
                </h1>
                <p class="mt-5 max-w-md text-base leading-relaxed text-ink-300">
                    {{ __('Sign in from the office network in one tap, apply for leave from anywhere, and get your payslip the moment it is published.') }}
                </p>

                <ul class="mt-10 grid gap-3 text-sm">
                    @foreach ([
                        ['wifi', __('Office-network verified attendance')],
                        ['calendar', __('Leave & requests with clear approvals')],
                        ['banknotes', __('Accurate payroll and downloadable payslips')],
                    ] as [$icon, $text])
                        <li class="flex items-center gap-3">
                            <span class="hex grid size-9 place-items-center bg-brand-400/15 text-brand-300"><x-icon :name="$icon" class="size-[18px]" /></span>
                            <span class="font-semibold text-ink-100">{{ $text }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <p class="relative text-xs text-ink-500">© {{ now()->year }} {{ setting('company.name') ?: config('hr.brand') }}</p>
        </aside>

        {{-- Form panel --}}
        <main class="relative flex min-h-screen items-center justify-center px-5 py-10 sm:px-10">
            <div class="honeycomb pointer-events-none absolute inset-0 opacity-60 lg:hidden"></div>
            <div class="relative w-full max-w-[26rem]">
                <div class="mb-8 lg:hidden"><x-brand.wordmark size="lg" /></div>
                @if (setting('company.logo_path'))
                    <img src="{{ asset('storage/'.setting('company.logo_path')) }}" alt="{{ setting('company.name') }}" class="mb-6 h-10 w-auto">
                @endif
                {{ $slot }}
                <button type="button" class="mt-10 inline-flex items-center gap-2 text-xs font-semibold muted hover:text-ink-900 dark:hover:text-white" x-data x-on:click="$store.theme.toggle()">
                    <x-icon name="moon" class="size-4" x-show="!$store.theme.dark" />
                    <x-icon name="sun" class="size-4" x-show="$store.theme.dark" x-cloak />
                    <span x-text="$store.theme.dark ? '{{ __('Light mode') }}' : '{{ __('Dark mode') }}'"></span>
                </button>
            </div>
        </main>
    </div>
    @include('components.layouts.partials.overlays')
</body>
</html>
