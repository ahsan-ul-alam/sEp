<x-layouts.app :title="$role->exists ? $role->name : __('New role')">
    <x-page-header :title="$role->exists ? $role->name : __('New role')" :back="route('roles.index')" />
    <x-ajax-form :action="$role->exists ? route('roles.update', $role) : route('roles.store')" :method="$role->exists ? 'PUT' : 'POST'" :reset="false" class="space-y-6">
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input name="name" :label="__('Role name')" :value="$role->name" required />
                <x-input name="description" :label="__('Description')" :value="$role->description" />
            </div>
        </x-card>
        @if ($role->slug === 'super-admin')
            <x-card><p class="text-sm muted">{{ __('Super Admin always has every permission.') }}</p></x-card>
        @else
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($permissions as $group => $items)
                    <x-card :title="__($group)">
                        <div class="space-y-2">
                            @foreach ($items as $permission)
                                <label class="flex items-start gap-2 text-sm">
                                    <input type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked(in_array($permission->id, $assigned, true)) class="mt-0.5 size-4 rounded">
                                    <span>{{ __($permission->name) }}<span class="block font-mono text-[11px] muted">{{ $permission->slug }}</span></span>
                                </label>
                            @endforeach
                        </div>
                    </x-card>
                @endforeach
            </div>
        @endif
        <div class="flex justify-end"><x-submit>{{ __('Save role') }}</x-submit></div>
    </x-ajax-form>
</x-layouts.app>
