{{-- On-screen payslip rendered strictly from the payroll snapshot. --}}
@php $s = $payroll->snapshot; $att = $s['attendance'] ?? []; @endphp
<div class="card mx-auto max-w-4xl p-6 sm:p-8">
    <div class="flex flex-col justify-between gap-4 border-b border-slate-200 pb-6 sm:flex-row dark:border-slate-800">
        <div class="flex items-center gap-3">
            @if (setting('company.logo_path'))
                <img src="{{ asset('storage/'.setting('company.logo_path')) }}" alt="" class="h-12 w-auto">
            @endif
            <div>
                <p class="text-lg font-semibold">{{ setting('company.name') }}</p>
                <p class="text-xs muted whitespace-pre-line">{{ setting('company.address') }}</p>
            </div>
        </div>
        <div class="text-left sm:text-right">
            <p class="text-sm font-semibold uppercase tracking-wide">{{ __('Payslip') }}</p>
            <p class="text-sm">{{ $payroll->period->label() }}</p>
            <p class="text-xs muted">{{ $payroll->payslip_number }}</p>
        </div>
    </div>

    <div class="grid gap-x-8 gap-y-1 border-b border-slate-200 py-5 text-sm sm:grid-cols-2 dark:border-slate-800">
        <p><span class="muted">{{ __('Employee') }}:</span> {{ $s['employee']['name'] }}</p>
        <p><span class="muted">{{ __('Employee ID') }}:</span> {{ $s['employee']['code'] }}</p>
        <p><span class="muted">{{ __('Department') }}:</span> {{ $s['employee']['department'] ?? '—' }}</p>
        <p><span class="muted">{{ __('Designation') }}:</span> {{ $s['employee']['designation'] ?? '—' }}</p>
    </div>

    <div class="grid grid-cols-2 gap-3 border-b border-slate-200 py-5 text-center text-sm sm:grid-cols-6 dark:border-slate-800">
        @foreach ([
            __('Working days') => $payroll->working_days,
            __('Present') => $payroll->present_days,
            __('Paid leave') => $payroll->paid_leave_days,
            __('Unpaid leave') => $payroll->unpaid_leave_days,
            __('Absent') => $payroll->absent_days,
            __('Late') => $payroll->late_count,
        ] as $label => $value)
            <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-800/60"><p class="text-xs muted">{{ $label }}</p><p class="font-semibold">{{ format_days($value) }}</p></div>
        @endforeach
    </div>

    <div class="grid gap-6 py-5 md:grid-cols-2">
        @foreach ([__('Earnings') => $payroll->earnings(), __('Deductions') => $payroll->deductions()] as $heading => $rows)
            <div>
                <p class="mb-2 text-xs font-semibold uppercase muted">{{ $heading }}</p>
                <table class="w-full text-sm">
                    @forelse ($rows as $item)
                        <tr class="border-b border-slate-100 dark:border-slate-800">
                            <td class="py-1.5">{{ $item->name }}@if ($item->reason)<span class="block text-xs muted">{{ $item->reason }}</span>@endif</td>
                            <td class="py-1.5 text-right tabular-nums">{{ money($item->amount) }}</td>
                        </tr>
                    @empty
                        <tr><td class="py-1.5 muted">—</td><td></td></tr>
                    @endforelse
                </table>
            </div>
        @endforeach
    </div>

    <div class="grid gap-3 rounded-2xl bg-slate-50 p-4 text-sm sm:grid-cols-3 dark:bg-slate-800/60">
        <p>{{ __('Gross salary') }}<span class="block text-lg font-semibold tabular-nums">{{ money($payroll->gross_salary) }}</span></p>
        <p>{{ __('Total deductions') }}<span class="block text-lg font-semibold tabular-nums">{{ money($payroll->total_deductions) }}</span></p>
        <p>{{ __('Net salary') }}<span class="block text-lg font-semibold text-brand-700 tabular-nums dark:text-brand-100">{{ money($payroll->net_salary) }}</span></p>
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-3 text-sm">
        <span class="muted">{{ __('Payment status') }}:</span> <x-status :value="$payroll->payment_status" />
        @if ($payroll->payments->isNotEmpty())
            <span class="muted">{{ __('Paid on') }} {{ $payroll->payments->map(fn ($p) => format_date($p->paid_on))->implode(', ') }}</span>
        @endif
    </div>

    @if (setting('payroll.show_signature', true))
        <div class="mt-12 flex justify-end">
            <div class="w-56 border-t border-slate-400 pt-1 text-center text-xs muted">{{ setting('payroll.signature_label', __('Authorized Signature')) }}</div>
        </div>
    @endif
</div>
