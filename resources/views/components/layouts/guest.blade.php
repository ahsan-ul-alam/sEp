<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('components.layouts.partials.head')
</head>
<body class="min-h-screen bg-gradient-to-br from-slate-50 via-white to-brand-50 dark:from-slate-950 dark:via-slate-950 dark:to-slate-900">
    <main class="flex min-h-screen items-center justify-center px-4 py-10">
        <div class="w-full max-w-md">
            <div class="mb-8 flex flex-col items-center text-center">
                @if (setting('company.logo_path'))
                    <img src="{{ asset('storage/'.setting('company.logo_path')) }}" alt="" class="mb-3 h-12 w-auto">
                @else
                    <span class="mb-3 grid size-12 place-items-center rounded-2xl bg-brand-600 text-lg font-bold text-white">{{ mb_substr(setting('company.name', 'HR'), 0, 1) }}</span>
                @endif
                <h1 class="text-xl font-semibold text-slate-900 dark:text-white">{{ setting('company.name', config('app.name')) }}</h1>
                <p class="text-sm muted">{{ __('Attendance, HR & Payroll') }}</p>
            </div>
            <div class="glass rounded-3xl p-6 shadow-xl shadow-slate-200/50 sm:p-8 dark:shadow-none">
                {{ $slot }}
            </div>
        </div>
    </main>
    @include('components.layouts.partials.overlays')
</body>
</html>
