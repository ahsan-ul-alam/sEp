<x-layouts.app :title="__('Leave')">
    <x-page-header :title="__('Leave Management')" :subtitle="__('Leave approvals happen in Applications; this view tracks requests, cancellations and history.')">
        <a href="{{ route('applications.index', ['view' => 'pending']) }}" class="btn btn-primary">{{ __('Pending approvals') }}</a>
    </x-page-header>
    @include('admin.leave._nav')

    <div x-data="bulkSelect('{{ route('bulk.handle', 'leave-requests') }}')" x-on:table-loaded="clear()">
    <x-bulk.bar resource="leave-requests" />
    <div x-data="ajaxTable">
        <form action="{{ route('leave.requests.index') }}" method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-3" x-on:submit.prevent="filter($event)" x-on:change="filter($event)">
            <div>
                <label for="search" class="sr-only">{{ __('Search') }}</label>
                <input id="search" type="search" name="search" value="{{ request('search') }}" placeholder="{{ __('Search employee') }}" class="input" x-on:input="debounced($event)" x-on:change.stop>
            </div>
            <div>
                <label for="f-status" class="sr-only">{{ __('Status') }}</label>
                <select id="f-status" name="status" class="input">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach (\App\Enums\LeaveRequestStatus::options() + ['cancellation_requested' => __('Cancellation requested')] as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="f-type" class="sr-only">{{ __('Type') }}</label>
                <select id="f-type" name="type" class="input">
                    <option value="">{{ __('All types') }}</option>
                    @foreach ($types as $id => $name)<option value="{{ $id }}" @selected((int) request('type') === $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
        </form>

        <div class="card relative overflow-hidden">
            <x-table-loading />
            <div data-table>
                @fragment('table')
                    @if ($requests->isEmpty())
                        <x-empty :title="__('No leave requests')" icon="calendar" />
                    @else
                        <div class="table-wrap"><table class="table">
                            <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Employee') }}</th><th>{{ __('Type') }}</th><th>{{ __('Dates') }}</th><th>{{ __('Days') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($requests as $leaveRequest)
                                    <tr>
                                        <td><x-bulk.check :id="$leaveRequest->id" /></td><td>{{ $leaveRequest->employee->full_name }}<span class="block text-xs muted">{{ $leaveRequest->employee->department?->name }}</span></td>
                                        <td>{{ $leaveRequest->leaveType->name }}</td>
                                        <td class="whitespace-nowrap">{{ format_date($leaveRequest->start_date) }} – {{ format_date($leaveRequest->end_date) }}</td>
                                        <td>{{ format_days($leaveRequest->days) }}</td>
                                        <td>
                                            <x-status :value="$leaveRequest->status" />
                                            @if ($leaveRequest->cancellation_requested_at && $leaveRequest->status->value === 'approved')
                                                <x-badge color="orange" title="{{ $leaveRequest->cancellation_reason }}">{{ __('Cancellation requested') }}</x-badge>
                                            @endif
                                        </td>
                                        <td class="text-right whitespace-nowrap">
                                            @if ($leaveRequest->application)
                                                <a href="{{ route('applications.show', $leaveRequest->application) }}" class="btn btn-ghost btn-sm">{{ __('Open') }}</a>
                                            @endif
                                            @if ($leaveRequest->status->value === 'approved' && auth()->user()->can('manage', $leaveRequest))
                                                <x-modal :title="__('Cancel approved leave')" :trigger="__('Cancel')" trigger-class="btn btn-ghost btn-sm text-red-600" class="inline-block text-left">
                                                    @if ($leaveRequest->cancellation_reason)
                                                        <p class="mb-3 rounded-xl bg-orange-50 p-3 text-sm text-orange-800 dark:bg-orange-500/10 dark:text-orange-200">{{ __('Employee reason:') }} {{ $leaveRequest->cancellation_reason }}</p>
                                                    @endif
                                                    <x-ajax-form :action="route('leave.requests.cancel', $leaveRequest)" class="space-y-4" :reload="true">
                                                        <x-textarea name="reason" :label="__('Reason')" required :id="'cancel_reason_'.$leaveRequest->id" />
                                                        <div class="flex justify-end"><x-submit variant="danger">{{ __('Cancel leave & restore balance') }}</x-submit></div>
                                                    </x-ajax-form>
                                                </x-modal>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table></div>
                        {{ $requests->links() }}
                    @endif
                @endfragment
            </div>
        </div>
    </div>
    </div>
</x-layouts.app>
