<x-layouts.guest :title="__('Sign in')">
    <p class="eyebrow">{{ __('Welcome back') }}</p>
    <h2 class="mt-2 font-display text-3xl font-extrabold tracking-tight text-ink-900 dark:text-white">{{ __('Sign in to :brand', ['brand' => config('hr.brand')]) }}</h2>
    <p class="mt-2 mb-8 text-sm muted">{{ __('Use the work email and password provided by HR.') }}</p>

    <form method="POST" action="{{ route('login') }}" class="space-y-5" x-data="{ busy: false, show: false }" x-on:submit="busy = true">
        @csrf
        <x-input name="email" type="email" :label="__('Work email')" required autofocus autocomplete="username" placeholder="you@company.com" />
        <div>
            <div class="mb-1.5 flex items-center justify-between">
                <label for="f_password" class="label mb-0">{{ __('Password') }}</label>
                <a href="{{ route('password.request') }}" class="text-xs link">{{ __('Forgot password?') }}</a>
            </div>
            <div class="relative">
                <input id="f_password" name="password" :type="show ? 'text' : 'password'" type="password" required autocomplete="current-password" class="input pr-11 @error('password') input-error @enderror">
                <button type="button" class="absolute inset-y-0 right-0 grid w-11 place-items-center text-ink-400 hover:text-ink-700 dark:hover:text-white" x-on:click="show = !show" :aria-label="show ? '{{ __('Hide password') }}' : '{{ __('Show password') }}'">
                    <x-icon name="eye" class="size-[18px]" />
                </button>
            </div>
            @error('password')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <label class="flex items-center gap-2.5 text-sm font-semibold text-ink-600 dark:text-ink-200">
            <input type="checkbox" name="remember" value="1" class="size-4 rounded border-ink-300 text-brand-500 focus:ring-brand-400">
            {{ __('Keep me signed in') }}
        </label>
        <button type="submit" class="btn btn-primary w-full py-3 text-[15px]" x-bind:disabled="busy">
            <span x-show="!busy">{{ __('Sign in') }}</span>
            <span x-show="busy" x-cloak>{{ __('Signing in…') }}</span>
        </button>
    </form>

    <p class="mt-8 rounded-2xl border border-ink-900/[0.06] bg-white/70 p-4 text-xs leading-relaxed muted dark:border-white/[0.06] dark:bg-white/[0.03]">
        <x-icon name="shield" class="mr-1 inline size-4 align-text-bottom text-brand-600" />
        {{ __('Accounts are created by HR. There is no public sign-up. Attendance actions only work on an authorized office network.') }}
    </p>
</x-layouts.guest>
