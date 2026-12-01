<x-layouts.app :title="__('Leave balances')">
    <x-page-header :title="__('Leave Management')" :subtitle="__('Balances for :year', ['year' => $year])">
        <x-ajax-form :action="route('leave.balances.allocate')" :confirm="__('Allocate :year balances for all employees? Previous-year carry-forward and expiry are applied once (safe to repeat).', ['year' => $year])">
            <input type="hidden" name="year" value="{{ $year }}">
            <x-submit variant="secondary">{{ __('Run :year allocation', ['year' => $year]) }}</x-submit>
        </x-ajax-form>
    </x-page-header>
    @include('admin.leave._nav')

    <div x-data="bulkSelect('{{ route('bulk.handle', 'leave-balances') }}')" x-on:table-loaded="clear()">
    <x-bulk.bar resource="leave-balances" />
    <div x-data="ajaxTable">
        <form action="{{ route('leave.balances.index') }}" method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-4" x-on:submit.prevent="filter($event)" x-on:change="filter($event)">
            <input type="number" name="year" value="{{ $year }}" class="input" aria-label="{{ __('Year') }}" min="2000" max="2100">
            <input type="search" name="search" value="{{ request('search') }}" placeholder="{{ __('Search employee') }}" class="input" aria-label="{{ __('Search') }}" x-on:input="debounced($event)" x-on:change.stop>
            <select name="department" class="input" aria-label="{{ __('Department') }}">
                <option value="">{{ __('All departments') }}</option>
                @foreach ($departments as $id => $name)<option value="{{ $id }}" @selected((int) request('department') === $id)>{{ $name }}</option>@endforeach
            </select>
            <select name="type" class="input" aria-label="{{ __('Leave type') }}">
                <option value="">{{ __('All types') }}</option>
                @foreach ($types as $id => $name)<option value="{{ $id }}" @selected((int) request('type') === $id)>{{ $name }}</option>@endforeach
            </select>
        </form>

        <div class="card relative overflow-hidden">
            <x-table-loading />
            <div data-table>
                @fragment('table')
                    @if ($balances->isEmpty())
                        <x-empty :title="__('No balances for this year')" :message="__('Run the yearly allocation to create balances.')" icon="calendar" />
                    @else
                        <div class="table-wrap"><table class="table">
                            <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Employee') }}</th><th>{{ __('Type') }}</th><th>{{ __('Entitled') }}</th><th>{{ __('Carried') }}</th><th>{{ __('Adjusted') }}</th><th>{{ __('Used') }}</th><th>{{ __('Available') }}</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($balances as $balance)
                                    <tr>
                                        <td><x-bulk.check :id="$balance->id" /></td><td>{{ $balance->employee->full_name }}<span class="block text-xs muted">{{ $balance->employee->employee_code }}</span></td>
                                        <td>{{ $balance->leaveType->name }}</td>
                                        <td>{{ format_days($balance->entitled) }}</td>
                                        <td>{{ format_days($balance->carried_forward) }}</td>
                                        <td>{{ format_days($balance->adjusted) }}</td>
                                        <td>{{ format_days($balance->used) }}</td>
                                        <td class="font-semibold">{{ format_days($balance->available()) }}</td>
                                        <td class="text-right">
                                            @if (auth()->user()->employee?->id !== $balance->employee_id)
                                                <x-modal :title="__('Adjust balance — :name', ['name' => $balance->employee->full_name])" :trigger="__('Adjust')" trigger-class="btn btn-ghost btn-sm" class="inline-block text-left">
                                                    <x-ajax-form :action="route('leave.balances.adjust', $balance)" class="space-y-4" :reload="true">
                                                        <x-input name="days" type="number" step="0.5" :label="__('Days (+ to add, − to deduct)')" required :id="'days_'.$balance->id" />
                                                        <x-textarea name="remarks" :label="__('Reason')" required :id="'remarks_'.$balance->id" />
                                                        <div>
                                                            <p class="mb-1 text-xs font-semibold muted uppercase">{{ __('Recent history') }}</p>
                                                            @forelse ($balance->transactions as $t)
                                                                <p class="text-xs">{{ format_date($t->created_at) }} · {{ \Illuminate\Support\Str::headline($t->type) }} {{ (float) $t->days > 0 ? '+' : '' }}{{ format_days($t->days) }} <span class="muted">{{ $t->remarks }} {{ $t->creator?->name }}</span></p>
                                                            @empty
                                                                <p class="text-xs muted">—</p>
                                                            @endforelse
                                                        </div>
                                                        <div class="flex justify-end"><x-submit>{{ __('Save adjustment') }}</x-submit></div>
                                                    </x-ajax-form>
                                                </x-modal>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table></div>
                        {{ $balances->links() }}
                    @endif
                @endfragment
            </div>
        </div>
    </div>
    </div>
</x-layouts.app>
