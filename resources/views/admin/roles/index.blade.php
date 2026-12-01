<x-layouts.app :title="__('Roles & Permissions')">
    <x-page-header :title="__('Roles & Permissions')" :subtitle="__('Users can hold multiple roles; permissions are combined.')">
        <a href="{{ route('roles.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />{{ __('New role') }}</a>
    </x-page-header>
    <div x-data="bulkSelect('{{ route('bulk.handle', 'roles') }}')" x-on:table-loaded="clear()">
    <x-bulk.bar resource="roles" />
    <div class="card">
        <div class="table-wrap"><table class="table">
            <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Role') }}</th><th>{{ __('Users') }}</th><th>{{ __('Permissions') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($roles as $role)
                    <tr>
                        <td><x-bulk.check :id="$role->id" /></td><td><span class="font-medium">{{ $role->name }}</span> @if ($role->is_system)<x-badge color="blue">{{ __('System') }}</x-badge>@endif<span class="block text-xs muted">{{ $role->description }}</span></td>
                        <td>{{ $role->users_count }}</td>
                        <td>{{ $role->slug === 'super-admin' ? __('All') : $role->permissions_count }}</td>
                        <td class="text-right whitespace-nowrap">
                            <a href="{{ route('roles.edit', $role) }}" class="btn btn-ghost btn-sm">{{ __('Edit') }}</a>
                            @if ((! $role->is_system && $role->users_count === 0) || (auth()->user()->isSuperAdmin() && $role->slug !== 'super-admin'))
                                <x-ajax-form :action="route('roles.destroy', $role)" method="DELETE" :confirm="__('Delete this role?')" :danger="true" :reload="true" class="inline">
                                    <x-submit variant="ghost" class="btn-sm text-red-600">{{ __('Delete') }}</x-submit>
                                </x-ajax-form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    </div>
    </div>
</x-layouts.app>
