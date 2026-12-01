<x-layouts.guest :title="__('Forgot password')">
    <h2 class="mb-1 text-lg font-semibold text-slate-900 dark:text-white">{{ __('Reset your password') }}</h2>
    <p class="mb-6 text-sm muted">{{ __('Enter your work email and we will send you a reset link.') }}</p>

    <form method="POST" action="{{ route('password.email') }}" class="space-y-4" x-data="{ busy: false }" x-on:submit="busy = true">
        @csrf
        <x-input name="email" type="email" :label="__('Email')" required autofocus />
        <button type="submit" class="btn btn-primary w-full" x-bind:disabled="busy">{{ __('Send reset link') }}</button>
        <p class="text-center text-sm"><a href="{{ route('login') }}" class="link">{{ __('Back to sign in') }}</a></p>
    </form>
</x-layouts.guest>
