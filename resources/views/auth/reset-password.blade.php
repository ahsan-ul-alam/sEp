<x-layouts.guest :title="__('Reset password')">
    <p class="eyebrow">{{ __('Account recovery') }}</p>
    <h2 class="mt-2 mb-8 font-display text-3xl font-extrabold tracking-tight text-ink-900 dark:text-white">{{ __('Choose a new password') }}</h2>

    <form method="POST" action="{{ route('password.store') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-input name="email" type="email" :label="__('Work email')" :value="$email" required />
        <x-input name="password" type="password" :label="__('New password')" required autocomplete="new-password" :help="__('At least 8 characters with upper and lower case letters and a number.')" />
        <x-input name="password_confirmation" type="password" :label="__('Confirm new password')" required autocomplete="new-password" />
        <button type="submit" class="btn btn-primary w-full py-3">{{ __('Reset password') }}</button>
    </form>
</x-layouts.guest>
