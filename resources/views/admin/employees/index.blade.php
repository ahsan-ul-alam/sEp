<x-layouts.app :title="__('Employees')">
    <x-page-header :title="__('Employees')" :subtitle="__('Search, filter and manage employee records.')">
        @can('employees.create')
            <a href="{{ route('employees.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />{{ __('Add Employee') }}</a>
        @endcan
    </x-page-header>

    <div x-data="bulkSelect('{{ route('bulk.handle', 'employees') }}')" x-on:table-loaded="clear()">
    <x-bulk.bar resource="employees" />
    <div x-data="ajaxTable">
        <form action="{{ route('employees.index') }}" method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-6" x-on:submit.prevent="filter($event)" x-on:change="filter($event)">
            <div class="relative lg:col-span-2">
                <label for="search" class="sr-only">{{ __('Search') }}</label>
                <x-icon name="search" class="pointer-events-none absolute top-2.5 left-3 size-4 text-slate-400" />
                <input id="search" type="search" name="search" value="{{ request('search') }}" placeholder="{{ __('Name, ID, email or phone') }}" class="input pl-9" x-on:input="debounced($event)" x-on:change.stop>
            </div>
            @foreach (['department' => [$departments, __('All departments')], 'designation' => [$designations, __('All designations')], 'office' => [$offices, __('All offices')], 'status' => [$statuses, __('All statuses')]] as $key => [$options, $placeholder])
                <div>
                    <label for="f-{{ $key }}" class="sr-only">{{ $placeholder }}</label>
                    <select id="f-{{ $key }}" name="{{ $key }}" class="input">
                        <option value="">{{ $placeholder }}</option>
                        @foreach ($options as $value => $label)
                            <option value="{{ $value }}" @selected((string) request($key) === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
        </form>

        <div class="card relative overflow-hidden">
            <x-table-loading />
            <div data-table>
                @fragment('table')
                    @if ($employees->isEmpty())
                        <x-empty :title="__('No employees found')" :message="__('Try adjusting your search or filters.')" icon="users" />
                    @else
                        <div class="table-wrap">
                            <table class="table">
                                <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Employee') }}</th><th class="hidden md:table-cell">{{ __('Department') }}</th><th class="hidden lg:table-cell">{{ __('Office') }}</th><th class="hidden sm:table-cell">{{ __('Type') }}</th><th>{{ __('Status') }}</th></tr></thead>
                                <tbody>
                                    @foreach ($employees as $employee)
                                        <tr>
                                            <td><x-bulk.check :id="$employee->id" :label="$employee->full_name" /></td>
                                            <td>
                                                <a href="{{ route('employees.show', $employee) }}" class="flex items-center gap-3">
                                                    @if ($employee->photo_path)
                                                        <img src="{{ route('employees.photo', $employee) }}" alt="" class="size-9 rounded-full object-cover" loading="lazy">
                                                    @else
                                                        <span class="grid size-9 place-items-center rounded-full bg-brand-100 text-xs font-semibold text-brand-700">{{ $employee->initials() }}</span>
                                                    @endif
                                                    <span class="min-w-0"><span class="block truncate font-medium text-slate-900 dark:text-white">{{ $employee->full_name }}</span><span class="text-xs muted">{{ $employee->employee_code }} · {{ $employee->designation?->name }}</span></span>
                                                </a>
                                            </td>
                                            <td class="hidden md:table-cell">{{ $employee->department?->name ?? '—' }}</td>
                                            <td class="hidden lg:table-cell">{{ $employee->office?->name ?? '—' }}</td>
                                            <td class="hidden sm:table-cell">{{ $employee->employment_type->label() }}</td>
                                            <td><x-status :value="$employee->status" /></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        {{ $employees->links() }}
                    @endif
                @endfragment
            </div>
        </div>
    </div>
    </div>
</x-layouts.app>
