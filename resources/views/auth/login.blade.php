<x-layouts.guest :title="__('Sign in')">
    <h2 class="mb-1 text-lg font-semibold text-slate-900 dark:text-white">{{ __('Welcome back') }}</h2>
    <p class="mb-6 text-sm muted">{{ __('Sign in with the credentials provided by HR.') }}</p>

    <form method="POST" action="{{ route('login') }}" class="space-y-4" x-data="{ busy: false }" x-on:submit="busy = true">
        @csrf
        <x-input name="email" type="email" :label="__('Email')" required autofocus autocomplete="username" />
        <x-input name="password" type="password" :label="__('Password')" required autocomplete="current-password" />
        <div class="flex items-center justify-between">
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="remember" value="1" class="size-4 rounded border-slate-300 text-brand-600">
                {{ __('Remember me') }}
            </label>
            <a href="{{ route('password.request') }}" class="text-sm link">{{ __('Forgot password?') }}</a>
        </div>
        <button type="submit" class="btn btn-primary w-full py-2.5" x-bind:disabled="busy">{{ __('Sign in') }}</button>
    </form>
</x-layouts.guest>
