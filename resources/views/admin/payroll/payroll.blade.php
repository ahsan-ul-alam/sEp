<x-layouts.app :title="$payroll->payslip_number">
    @php $editable = $period->status->isEditable(); $s = $payroll->snapshot; @endphp
    <x-page-header :title="$payroll->employee->full_name" :subtitle="$payroll->payslip_number.' · '.$period->label()" :back="route('payroll.show', $period)">
        <a href="{{ route('payroll.payslip', [$period, $payroll]) }}" class="btn btn-secondary"><x-icon name="download" class="size-4" />{{ __('Payslip PDF') }}</a>
        @if ($editable)
            @can('payroll.prepare')
                <x-ajax-form :action="route('payroll.recalculate', [$period, $payroll])" :confirm="__('Recalculate this payroll from current data? Manual adjustments are kept.')" :reload="true">
                    <x-submit variant="secondary">{{ __('Recalculate') }}</x-submit>
                </x-ajax-form>
            @endcan
        @endif
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-card :title="__('Calculation')" :subtitle="__('Structure effective :d · basic :b · :m proration (:e of :t days employed)', ['d' => format_date($s['structure']['effective_from'] ?? null), 'b' => money($s['structure']['basic_salary'] ?? 0), 'm' => \Illuminate\Support\Str::headline($s['attendance']['proration_method'] ?? ''), 'e' => $s['attendance']['employed_days'] ?? '—', 't' => $s['attendance']['basis_days'] ?? '—'])">
                <div class="grid gap-6 md:grid-cols-2">
                    @foreach ([__('Earnings') => $payroll->earnings(), __('Deductions') => $payroll->deductions()] as $heading => $rows)
                        <div>
                            <p class="mb-2 text-xs font-semibold muted uppercase">{{ $heading }}</p>
                            @forelse ($rows as $item)
                                <div class="flex items-start justify-between gap-2 border-b border-slate-100 py-2 text-sm dark:border-slate-800">
                                    <div class="min-w-0">
                                        <p>{{ $item->name }} @if ($item->source === 'adjustment')<x-badge color="amber">{{ __('Adjustment') }}</x-badge>@endif</p>
                                        @if ($item->reason)<p class="text-xs muted">{{ $item->reason }} — {{ $item->creator?->name }}</p>@endif
                                        @if (isset($item->meta['basis']))<p class="text-xs muted">{{ $item->meta['basis'] }}</p>@endif
                                        @if (isset($item->meta['days']))<p class="text-xs muted">{{ __(':d day(s)', ['d' => format_days($item->meta['days'])]) }}</p>@endif
                                        @if (isset($item->meta['minutes']))<p class="text-xs muted">{{ format_minutes($item->meta['minutes']) }} @ {{ $item->meta['rate_percent'] }}%</p>@endif
                                    </div>
                                    <div class="flex items-center gap-1">
                                        <span class="tabular-nums">{{ money($item->amount) }}</span>
                                        @if ($editable && $item->source === 'adjustment')
                                            @can('payroll.prepare')
                                                <x-ajax-form :action="route('payroll.adjustments.destroy', [$period, $payroll, $item])" method="DELETE" :confirm="__('Remove this adjustment?')" :danger="true" :reload="true">
                                                    <x-submit variant="ghost" class="btn-sm text-red-600" :aria-label="__('Remove')"><x-icon name="trash" class="size-4" /></x-submit>
                                                </x-ajax-form>
                                            @endcan
                                        @endif
                                    </div>
                                </div>
                            @empty
                                <p class="text-sm muted">—</p>
                            @endforelse
                        </div>
                    @endforeach
                </div>
                <div class="mt-6 grid gap-3 rounded-2xl bg-slate-50 p-4 text-sm sm:grid-cols-3 dark:bg-slate-800/60">
                    <p>{{ __('Gross') }}<span class="block text-lg font-semibold">{{ money($payroll->gross_salary) }}</span></p>
                    <p>{{ __('Deductions') }}<span class="block text-lg font-semibold">{{ money($payroll->total_deductions) }}</span></p>
                    <p>{{ __('Net') }}<span @class(['block text-lg font-semibold', 'text-red-600' => $payroll->net_salary < 0])>{{ money($payroll->net_salary) }}</span></p>
                </div>
            </x-card>

            @if ($editable)
                @can('payroll.prepare')
                    <x-card :title="__('Add adjustment')" :subtitle="__('Bonuses, corrections or other authorized amounts. A reason is mandatory and audited.')">
                        <x-ajax-form :action="route('payroll.adjustments.store', [$period, $payroll])" class="grid gap-4 sm:grid-cols-3" :reload="true">
                            <x-select name="type" :label="__('Type')" :options="\App\Enums\ComponentType::options()" required />
                            <x-input name="name" :label="__('Label')" required />
                            <x-input name="amount" type="number" step="0.01" min="0" :label="__('Amount')" required />
                            <x-textarea name="reason" :label="__('Reason')" required rows="2" class="sm:col-span-3" />
                            <div class="flex justify-end sm:col-span-3"><x-submit>{{ __('Add adjustment') }}</x-submit></div>
                        </x-ajax-form>
                    </x-card>
                @endcan
            @endif
        </div>

        <div class="space-y-6">
            <x-card :title="__('Attendance summary')">
                <dl class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ([__('Working days') => $payroll->working_days, __('Present') => $payroll->present_days, __('Absent') => $payroll->absent_days, __('Paid leave') => $payroll->paid_leave_days, __('Unpaid leave') => $payroll->unpaid_leave_days, __('Holidays / off') => $payroll->holiday_days, __('Payable days') => $payroll->payable_days, __('Late count') => $payroll->late_count] as $label => $value)
                        <div class="dl-row"><dt>{{ $label }}</dt><dd>{{ format_days($value) }}</dd></div>
                    @endforeach
                    <div class="dl-row"><dt>{{ __('Approved overtime') }}</dt><dd>{{ format_minutes($payroll->approved_overtime_minutes) }}</dd></div>
                </dl>
            </x-card>

            <x-card :title="__('Payments')">
                <p class="mb-3 text-sm">{{ __('Paid') }} <strong>{{ money($payroll->paid_amount) }}</strong> {{ __('of') }} {{ money($payroll->net_salary) }} · <x-status :value="$payroll->payment_status" /></p>
                @foreach ($payroll->payments as $payment)
                    <div class="border-b border-slate-100 py-2 text-xs last:border-0 dark:border-slate-800">
                        <p class="font-medium">{{ money($payment->amount) }} · {{ $payment->method->label() }} · {{ format_date($payment->paid_on) }}</p>
                        <p class="muted">{{ $payment->transaction_reference ?? '—' }} · {{ $payment->recorder?->name }}</p>
                        @if ($payment->document_path)<a class="link" href="{{ route('payroll.payments.document', $payment) }}">{{ __('Document') }}</a>@endif
                    </div>
                @endforeach
                @if ($period->status->acceptsPayments() && $payroll->outstanding() > 0)
                    @can('payroll.pay')
                        <x-ajax-form :action="route('payroll.payments.store', [$period, $payroll])" :files="true" class="mt-4 space-y-3" :reload="true">
                            <x-input name="amount" type="number" step="0.01" min="0.01" :label="__('Amount')" :value="\App\Support\Money::toDecimal($payroll->outstanding())" required />
                            <x-input name="paid_on" type="date" :label="__('Payment date')" :value="now()->toDateString()" required />
                            <x-select name="method" :label="__('Method')" :options="$methods" required />
                            <x-input name="transaction_reference" :label="__('Transaction reference')" :help="__('Required for bank and mobile payments. Duplicates are rejected.')" />
                            <x-textarea name="remarks" :label="__('Remarks')" rows="2" />
                            <x-input name="document" type="file" :label="__('Supporting document (optional)')" />
                            <x-submit class="w-full">{{ __('Record payment') }}</x-submit>
                        </x-ajax-form>
                    @endcan
                @elseif (! $period->status->acceptsPayments())
                    <p class="text-xs muted">{{ __('Payments can be recorded after approval.') }}</p>
                @endif
            </x-card>
        </div>
    </div>
</x-layouts.app>
