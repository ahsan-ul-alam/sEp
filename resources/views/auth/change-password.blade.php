<x-layouts.app :title="__('Change Password')">
    <x-page-header :title="__('Change Password')" :subtitle="$forced ? __('You are using a temporary password. Please choose a new password to continue.') : __('Update the password you use to sign in.')" />

    <div class="max-w-xl">
        <x-card>
            <x-ajax-form :action="route('password.change.update')" method="PUT" class="space-y-4">
                <x-input name="current_password" type="password" :label="$forced ? __('Temporary password') : __('Current password')" required autocomplete="current-password" />
                <x-input name="password" type="password" :label="__('New password')" required autocomplete="new-password" :help="__('At least 8 characters with upper and lower case letters and a number.')" />
                <x-input name="password_confirmation" type="password" :label="__('Confirm new password')" required autocomplete="new-password" />
                <div class="flex justify-end">
                    <x-submit>{{ __('Update password') }}</x-submit>
                </div>
            </x-ajax-form>
        </x-card>
    </div>
</x-layouts.app>
