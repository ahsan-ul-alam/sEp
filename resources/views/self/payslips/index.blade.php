<x-layouts.app :title="__('My Payslips')">
    <x-page-header :title="__('My Payslips')" :subtitle="__('Only approved and published payslips are shown.')" />

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <label class="sr-only" for="year">{{ __('Year') }}</label>
        <select id="year" name="year" class="input w-auto" onchange="this.form.submit()">
            <option value="">{{ __('All years') }}</option>
            @for ($y = now()->year; $y >= now()->year - 6; $y--)
                <option value="{{ $y }}" @selected((int) request('year') === $y)>{{ $y }}</option>
            @endfor
        </select>
        <label class="sr-only" for="month">{{ __('Month') }}</label>
        <select id="month" name="month" class="input w-auto" onchange="this.form.submit()">
            <option value="">{{ __('All months') }}</option>
            @for ($m = 1; $m <= 12; $m++)
                <option value="{{ $m }}" @selected((int) request('month') === $m)>{{ \Carbon\Carbon::create(null, $m, 1)->translatedFormat('F') }}</option>
            @endfor
        </select>
    </form>

    @if ($payslips->isEmpty())
        <div class="card"><x-empty :title="__('No payslips found')" :message="__('Payslips appear here once payroll is approved and published.')" icon="banknotes" /></div>
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($payslips as $payslip)
                <div class="card card-body">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="text-sm font-semibold">{{ $payslip->period->label() }}</p>
                            <p class="text-xs muted">{{ $payslip->payslip_number }}</p>
                        </div>
                        <x-status :value="$payslip->payment_status" />
                    </div>
                    <p class="mt-4 text-xs muted">{{ __('Net salary') }}</p>
                    <p class="text-2xl font-semibold">{{ money($payslip->net_salary) }}</p>
                    <div class="mt-4 flex gap-2">
                        <a href="{{ route('my.payslips.show', $payslip) }}" class="btn btn-secondary btn-sm"><x-icon name="eye" class="size-4" />{{ __('View') }}</a>
                        <a href="{{ route('my.payslips.pdf', $payslip) }}" class="btn btn-secondary btn-sm"><x-icon name="download" class="size-4" />{{ __('PDF') }}</a>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="mt-4 card">{{ $payslips->links() }}</div>
    @endif
</x-layouts.app>
