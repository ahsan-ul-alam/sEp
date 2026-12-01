<x-layouts.app :title="__('Users')">
    <x-page-header :title="__('User accounts')" :subtitle="__('Accounts are created from employee records. Assign roles and department scope here.')" />
    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-3">
        <input type="search" name="search" value="{{ request('search') }}" placeholder="{{ __('Name or email') }}" class="input" aria-label="{{ __('Search') }}">
        <select name="role" class="input" aria-label="{{ __('Role') }}" onchange="this.form.submit()">
            <option value="">{{ __('All roles') }}</option>
            @foreach ($roles as $id => $name)<option value="{{ $id }}" @selected((int) request('role') === $id)>{{ $name }}</option>@endforeach
        </select>
        <button type="submit" class="btn btn-secondary">{{ __('Filter') }}</button>
    </form>
    <div x-data="bulkSelect('{{ route('bulk.handle', 'users') }}')" x-on:table-loaded="clear()">
    <x-bulk.bar resource="users" />
    <div class="card">
        <div class="table-wrap"><table class="table">
            <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('User') }}</th><th>{{ __('Roles') }}</th><th>{{ __('Employee') }}</th><th>{{ __('Status') }}</th><th class="hidden md:table-cell">{{ __('Last login') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($users as $user)
                    <tr>
                        <td><x-bulk.check :id="$user->id" /></td><td><span class="font-medium">{{ $user->name }}</span><span class="block text-xs muted">{{ $user->email }}</span></td>
                        <td class="text-xs">{{ $user->roles->pluck('name')->implode(', ') ?: '—' }}</td>
                        <td>{{ $user->employee?->employee_code ?? '—' }}</td>
                        <td>@if ($user->is_active)<x-badge color="green">{{ __('Active') }}</x-badge>@else<x-badge color="red">{{ __('Inactive') }}</x-badge>@endif @if ($user->must_change_password)<x-badge color="amber">{{ __('Temp password') }}</x-badge>@endif</td>
                        <td class="hidden text-xs md:table-cell">{{ format_datetime($user->last_login_at) }}</td>
                        <td class="text-right"><a href="{{ route('users.edit', $user) }}" class="btn btn-ghost btn-sm">{{ __('Manage') }}</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
        {{ $users->links() }}
    </div>
    </div>
</x-layouts.app>
