<x-layouts.guest :title="__('Forgot password')">
    <p class="eyebrow">{{ __('Account recovery') }}</p>
    <h2 class="mt-2 font-display text-3xl font-extrabold tracking-tight text-ink-900 dark:text-white">{{ __('Reset your password') }}</h2>
    <p class="mt-2 mb-8 text-sm muted">{{ __('Enter your work email and we will send you a secure reset link.') }}</p>

    <form method="POST" action="{{ route('password.email') }}" class="space-y-5" x-data="{ busy: false }" x-on:submit="busy = true">
        @csrf
        <x-input name="email" type="email" :label="__('Work email')" required autofocus />
        <button type="submit" class="btn btn-primary w-full py-3" x-bind:disabled="busy">{{ __('Send reset link') }}</button>
        <p class="text-center text-sm"><a href="{{ route('login') }}" class="link">&larr; {{ __('Back to sign in') }}</a></p>
    </form>
</x-layouts.guest>
