<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $payroll->payslip_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; }
        h1 { font-size: 16px; margin: 0; }
        .muted { color: #64748b; }
        table { width: 100%; border-collapse: collapse; }
        .header td { vertical-align: top; }
        .box { border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; }
        .section { margin-top: 14px; }
        .items td { padding: 4px 0; border-bottom: 1px solid #f1f5f9; }
        .right { text-align: right; }
        .totals td { padding: 6px; background: #f8fafc; }
        .att td { text-align: center; border: 1px solid #e2e8f0; padding: 5px; }
        .caption { font-size: 9px; text-transform: uppercase; letter-spacing: .05em; color: #64748b; font-weight: bold; }
    </style>
</head>
<body>
@php $s = $payroll->snapshot; @endphp
<table class="header">
    <tr>
        <td style="width: 60%">
            @if ($logo)<img src="{{ $logo }}" style="height: 40px; margin-bottom: 6px;"><br>@endif
            <h1>{{ setting('company.name') }}</h1>
            <div class="muted">{!! nl2br(e(setting('company.address'))) !!}</div>
            <div class="muted">{{ setting('company.phone') }} {{ setting('company.email') }}</div>
        </td>
        <td class="right">
            <div class="caption">{{ __('Payslip') }}</div>
            <div style="font-size: 14px; font-weight: bold;">{{ $payroll->period->label() }}</div>
            <div class="muted">{{ $payroll->payslip_number }}</div>
        </td>
    </tr>
</table>

<div class="section box">
    <table>
        <tr><td><span class="muted">{{ __('Employee') }}:</span> {{ $s['employee']['name'] }}</td><td><span class="muted">{{ __('Employee ID') }}:</span> {{ $s['employee']['code'] }}</td></tr>
        <tr><td><span class="muted">{{ __('Department') }}:</span> {{ $s['employee']['department'] ?? '—' }}</td><td><span class="muted">{{ __('Designation') }}:</span> {{ $s['employee']['designation'] ?? '—' }}</td></tr>
    </table>
</div>

<div class="section">
    <div class="caption">{{ __('Attendance summary') }}</div>
    <table class="att">
        <tr>
            <td>{{ __('Working days') }}<br><b>{{ format_days($payroll->working_days) }}</b></td>
            <td>{{ __('Present') }}<br><b>{{ format_days($payroll->present_days) }}</b></td>
            <td>{{ __('Paid leave') }}<br><b>{{ format_days($payroll->paid_leave_days) }}</b></td>
            <td>{{ __('Unpaid leave') }}<br><b>{{ format_days($payroll->unpaid_leave_days) }}</b></td>
            <td>{{ __('Absent') }}<br><b>{{ format_days($payroll->absent_days) }}</b></td>
            <td>{{ __('Late') }}<br><b>{{ $payroll->late_count }}</b></td>
        </tr>
    </table>
</div>

<table class="section">
    <tr>
        @foreach ([__('Earnings') => $payroll->earnings(), __('Deductions') => $payroll->deductions()] as $heading => $rows)
            <td style="width: 50%; vertical-align: top; padding-right: 10px;">
                <div class="caption">{{ $heading }}</div>
                <table class="items">
                    @forelse ($rows as $item)
                        <tr><td>{{ $item->name }}</td><td class="right">{{ money($item->amount) }}</td></tr>
                    @empty
                        <tr><td class="muted">—</td><td></td></tr>
                    @endforelse
                </table>
            </td>
        @endforeach
    </tr>
</table>

<table class="section totals">
    <tr>
        <td>{{ __('Gross salary') }}<br><b>{{ money($payroll->gross_salary) }}</b></td>
        <td>{{ __('Total deductions') }}<br><b>{{ money($payroll->total_deductions) }}</b></td>
        <td>{{ __('Net salary') }}<br><b style="font-size: 13px;">{{ money($payroll->net_salary) }}</b></td>
    </tr>
</table>

<p class="section">
    <span class="muted">{{ __('Payment status') }}:</span> {{ $payroll->payment_status->label() }}
    @if ($payroll->payments->isNotEmpty())
        &nbsp;·&nbsp;<span class="muted">{{ __('Paid on') }}:</span> {{ $payroll->payments->map(fn ($p) => format_date($p->paid_on))->implode(', ') }}
    @endif
</p>

@if (setting('payroll.show_signature', true))
    <table style="margin-top: 50px;"><tr><td></td><td style="width: 200px; border-top: 1px solid #94a3b8; text-align: center; padding-top: 4px;" class="muted">{{ setting('payroll.signature_label', __('Authorized Signature')) }}</td></tr></table>
@endif
<p class="muted" style="margin-top: 20px; font-size: 9px;">{{ __('This payslip is generated from the approved payroll record.') }}</p>
</body>
</html>
