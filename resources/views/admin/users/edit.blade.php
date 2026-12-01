<x-layouts.app :title="$user->name">
    <x-page-header :title="$user->name" :subtitle="$user->email" :back="route('users.index')">
        @if ($user->id !== auth()->id())
            <x-ajax-form :action="route('users.reset-password', $user)" :confirm="__('Generate a temporary password? The user is signed out everywhere.')" :reload="true">
                <x-submit variant="secondary">{{ __('Reset password') }}</x-submit>
            </x-ajax-form>
            <x-ajax-form :action="route('users.status', $user)" :confirm="$user->is_active ? __('Deactivate this account? Sessions end immediately.') : __('Activate this account?')" :danger="$user->is_active" :reload="true">
                <x-submit :variant="$user->is_active ? 'danger' : 'success'">{{ $user->is_active ? __('Deactivate') : __('Activate') }}</x-submit>
            </x-ajax-form>
        @endif
    </x-page-header>

    @if (session('temporary_password'))
        <div class="mb-6 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200" role="alert">
            <p class="font-semibold">{{ __('Temporary password (shown once)') }}</p>
            <p class="mt-2 inline-block rounded-lg bg-white px-3 py-1.5 font-mono text-base tracking-wider dark:bg-slate-900">{{ session('temporary_password') }}</p>
        </div>
    @endif

    <x-ajax-form :action="route('users.update', $user)" method="PUT" :reset="false" class="grid gap-6 lg:grid-cols-2">
        <x-card :title="__('Roles')">
            <div class="space-y-3">
                @foreach ($roles as $role)
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="roles[]" value="{{ $role->id }}" @checked($user->roles->contains('id', $role->id)) class="mt-0.5 size-4 rounded">
                        <span><span class="font-medium">{{ $role->name }}</span><span class="block text-xs muted">{{ $role->description }}</span></span>
                    </label>
                @endforeach
            </div>
        </x-card>
        <x-card :title="__('Managed departments')" :subtitle="__('Department Managers can only access employees of these departments.')">
            <x-select name="managed_departments[]" :options="$departments" :value="$user->managedDepartments->pluck('id')->all()" multiple size="8" :label="__('Departments')" />
        </x-card>
        <div class="flex justify-end lg:col-span-2"><x-submit>{{ __('Save access') }}</x-submit></div>
    </x-ajax-form>
</x-layouts.app>
