<x-layouts.app :title="__('Departments')">
    <x-page-header :title="__('Departments')" :subtitle="__('Department managers can only access employees of the departments assigned to them.')">
        <x-modal :title="__('New department')" :trigger="__('Add Department')" trigger-class="btn btn-primary">
            @include('admin.departments._form', ['department' => new \App\Models\Department(['is_active' => true]), 'action' => route('departments.store'), 'method' => 'POST'])
        </x-modal>
    </x-page-header>

    <div x-data="bulkSelect('{{ route('bulk.handle', 'departments') }}')" x-on:table-loaded="clear()">
    <x-bulk.bar resource="departments" />
    <div class="card">
        @if ($departments->isEmpty())
            <x-empty :title="__('No departments yet')" icon="building" />
        @else
            <div class="table-wrap"><table class="table">
                <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Department') }}</th><th>{{ __('Managers') }}</th><th>{{ __('Employees') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($departments as $department)
                        <tr>
                            <td><x-bulk.check :id="$department->id" /></td><td><span class="font-medium">{{ $department->name }}</span><span class="block text-xs muted">{{ $department->code }}</span></td>
                            <td class="text-xs">{{ $department->managers->pluck('name')->implode(', ') ?: '—' }}</td>
                            <td>{{ $department->employees_count }}</td>
                            <td>@if ($department->is_active)<x-badge color="green">{{ __('Active') }}</x-badge>@else<x-badge>{{ __('Inactive') }}</x-badge>@endif</td>
                            <td class="text-right whitespace-nowrap">
                                <x-modal :title="__('Edit department')" :trigger="__('Edit')" trigger-class="btn btn-ghost btn-sm" class="inline-block text-left">
                                    @include('admin.departments._form', ['action' => route('departments.update', $department), 'method' => 'PUT'])
                                </x-modal>
                                @if ($department->employees_count === 0 || auth()->user()->isSuperAdmin())
                                    <x-ajax-form :action="route('departments.destroy', $department)" method="DELETE" :confirm="__('Delete this department?')" :danger="true" :reload="true" class="inline">
                                        <x-submit variant="ghost" class="btn-sm text-red-600">{{ __('Delete') }}</x-submit>
                                    </x-ajax-form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </div>
    </div>
</x-layouts.app>
