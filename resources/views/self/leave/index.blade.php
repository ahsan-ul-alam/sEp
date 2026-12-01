<x-layouts.app :title="__('My Leave')">
    <x-page-header :title="__('My Leave')" :subtitle="__('Balances for :year, applications and history.', ['year' => $year])">
        <x-modal :title="__('Apply for Leave')" :trigger="__('Apply for Leave')" trigger-class="btn btn-primary">
            <x-ajax-form :action="route('my.leave.store')" :files="true" :reload="true">
              <div class="space-y-4" x-data="{ days: null, async calc(f) {
                    if (!f.start_date.value || !f.end_date.value) { return; }
                    const { ok, data } = await window.http('{{ route('my.leave.preview') }}', { method: 'POST', body: { start_date: f.start_date.value, end_date: f.end_date.value, day_part: f.day_part.value } });
                    this.days = ok ? data.days : null;
                } }" x-on:change="calc($el.closest('form'))">
                <x-select name="leave_type_id" :label="__('Leave type')" :options="$types->pluck('name', 'id')" :placeholder="__('Select…')" required />
                <div class="grid grid-cols-2 gap-3">
                    <x-input name="start_date" type="date" :label="__('Start date')" required />
                    <x-input name="end_date" type="date" :label="__('End date')" required />
                </div>
                <x-select name="day_part" :label="__('Duration')" :options="$dayParts" value="full" required :help="__('Half day is only available for single-day leave.')" />
                <p class="rounded-xl bg-brand-50 px-3 py-2 text-sm text-brand-700 dark:bg-brand-500/10 dark:text-brand-300" x-show="days !== null" x-cloak>
                    {{ __('Chargeable working days:') }} <strong x-text="days"></strong>
                </p>
                <x-textarea name="reason" :label="__('Reason')" required />
                <x-input name="emergency_contact" :label="__('Emergency contact (optional)')" />
                <x-input name="attachment" type="file" :label="__('Attachment (optional)')" :help="__('PDF, image or Word document, max :size MB.', ['size' => intdiv(config('hr.uploads.max_kb'), 1024)])" />
                <div class="flex justify-end"><x-submit>{{ __('Submit application') }}</x-submit></div>
              </div>
            </x-ajax-form>
        </x-modal>
    </x-page-header>

    <div class="mb-6 grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-4">
        @foreach ($balances as $row)
            <div class="card card-body">
                <p class="text-xs font-medium muted">{{ $row['type']->name }} @unless ($row['type']->is_paid)<x-badge>{{ __('Unpaid') }}</x-badge>@endunless</p>
                <p class="mt-1 text-2xl font-semibold">{{ format_days($row['balance']->available()) }}<span class="text-sm font-normal muted"> / {{ format_days($row['balance']->total()) }}</span></p>
                <p class="text-xs muted">{{ __('Used :u · Pending :p', ['u' => format_days($row['balance']->used), 'p' => format_days($row['pending'])]) }}</p>
            </div>
        @endforeach
    </div>

    <x-card :title="__('Leave history')" :padding="false">
        <x-slot:actions>
            <form method="GET" class="flex gap-2">
                <label for="status" class="sr-only">{{ __('Status') }}</label>
                <select id="status" name="status" class="input py-1.5" onchange="this.form.submit()">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach (\App\Enums\LeaveRequestStatus::options() as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </form>
        </x-slot:actions>
        @if ($requests->isEmpty())
            <x-empty :title="__('No leave applications')" :message="__('Apply for leave using the button above.')" icon="calendar" />
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>{{ __('Type') }}</th><th>{{ __('Dates') }}</th><th>{{ __('Days') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($requests as $leaveRequest)
                            <tr>
                                <td>{{ $leaveRequest->leaveType->name }}<span class="block text-xs muted">{{ $leaveRequest->application?->tracking_number }}</span></td>
                                <td class="whitespace-nowrap">{{ format_date($leaveRequest->start_date) }} – {{ format_date($leaveRequest->end_date) }} @if ($leaveRequest->day_part->isHalf())<x-badge>{{ $leaveRequest->day_part->label() }}</x-badge>@endif</td>
                                <td>{{ format_days($leaveRequest->days) }}</td>
                                <td>
                                    <x-status :value="$leaveRequest->status" />
                                    @if ($leaveRequest->cancellation_requested_at && $leaveRequest->status->value === 'approved')
                                        <x-badge color="orange">{{ __('Cancellation requested') }}</x-badge>
                                    @endif
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    @if ($leaveRequest->application)
                                        <a href="{{ route('my.applications.show', $leaveRequest->application) }}" class="btn btn-ghost btn-sm">{{ __('Details') }}</a>
                                    @endif
                                    @if ($leaveRequest->status->value === 'approved' && ! $leaveRequest->cancellation_requested_at && $leaveRequest->start_date->isFuture())
                                        <x-modal :title="__('Request cancellation')" :trigger="__('Cancel')" trigger-class="btn btn-ghost btn-sm text-red-600">
                                            <x-ajax-form :action="route('my.leave.cancellation', $leaveRequest)" class="space-y-4 text-left" :reload="true">
                                                <x-textarea name="reason" :label="__('Reason for cancellation')" required />
                                                <div class="flex justify-end"><x-submit variant="danger">{{ __('Send request') }}</x-submit></div>
                                            </x-ajax-form>
                                        </x-modal>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $requests->links() }}
        @endif
    </x-card>
</x-layouts.app>
