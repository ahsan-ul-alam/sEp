<x-layouts.app :title="__('Attendance exceptions')">
    <x-page-header :title="__('Remote work & outside duty exceptions')" :subtitle="__('Approved exceptions let an employee record attendance outside the office network for the given dates. Every exception is audited.')" :back="route('attendance.index')">
        @can('attendance.approve')
            <x-modal :title="__('Approve exception')" :trigger="__('New exception')" trigger-class="btn btn-primary">
                <x-ajax-form :action="route('attendance.exceptions.store')" class="space-y-4" :reload="true">
                    <x-select name="employee_id" :label="__('Employee')" :options="$employees" :placeholder="__('Select…')" required />
                    <x-select name="type" :label="__('Type')" :options="['remote_work' => __('Remote work'), 'outside_duty' => __('Official outside duty')]" required />
                    <div class="grid grid-cols-2 gap-3">
                        <x-input name="start_date" type="date" :label="__('From')" required />
                        <x-input name="end_date" type="date" :label="__('To')" required />
                    </div>
                    <x-textarea name="reason" :label="__('Reason')" required />
                    <div class="flex justify-end"><x-submit>{{ __('Approve') }}</x-submit></div>
                </x-ajax-form>
            </x-modal>
        @endcan
    </x-page-header>
    <div x-data="bulkSelect('{{ route('bulk.handle', 'attendance-exceptions') }}')" x-on:table-loaded="clear()">
    <x-bulk.bar resource="attendance-exceptions" />
    <div class="card">
        @if ($exceptions->isEmpty())
            <x-empty :title="__('No exceptions')" icon="wifi" />
        @else
            <div class="table-wrap"><table class="table">
                <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Employee') }}</th><th>{{ __('Type') }}</th><th>{{ __('Dates') }}</th><th>{{ __('Approved by') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($exceptions as $exception)
                        <tr>
                            <td><x-bulk.check :id="$exception->id" /></td><td>{{ $exception->employee->full_name }}<span class="block text-xs muted">{{ $exception->application?->tracking_number }}</span></td>
                            <td>{{ $exception->type === 'remote_work' ? __('Remote work') : __('Outside duty') }}</td>
                            <td class="whitespace-nowrap">{{ format_date($exception->start_date) }} – {{ format_date($exception->end_date) }}</td>
                            <td>{{ $exception->approver?->name ?? '—' }}</td>
                            <td>@if ($exception->revoked_at)<x-badge>{{ __('Revoked') }}</x-badge>@elseif ($exception->end_date->isPast() && ! $exception->end_date->isToday())<x-badge>{{ __('Expired') }}</x-badge>@else<x-badge color="green">{{ __('Active') }}</x-badge>@endif</td>
                            <td class="text-right">
                                @if (! $exception->revoked_at)
                                    @can('attendance.approve')
                                        <x-ajax-form :action="route('attendance.exceptions.revoke', $exception)" :confirm="__('Revoke this exception?')" :danger="true" :reload="true">
                                            <x-submit variant="ghost" class="btn-sm text-red-600">{{ __('Revoke') }}</x-submit>
                                        </x-ajax-form>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            {{ $exceptions->links() }}
        @endif
    </div>
    </div>
</x-layouts.app>
