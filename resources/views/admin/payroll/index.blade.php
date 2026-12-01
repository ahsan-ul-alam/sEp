<x-layouts.app :title="__('Payroll')">
    <x-page-header :title="__('Payroll')" :subtitle="__('Draft → Calculated → Under Review → Approved → Paid → Closed')">
        @can('payroll.prepare')
            <x-modal :title="__('New payroll period')" :trigger="__('New Period')" trigger-class="btn btn-primary">
                <x-ajax-form :action="route('payroll.store')" class="space-y-4">
                    <x-input name="month" type="month" :label="__('Salary month')" :value="now()->subMonthNoOverflow()->format('Y-m')" required />
                    <div class="flex justify-end"><x-submit>{{ __('Create') }}</x-submit></div>
                </x-ajax-form>
            </x-modal>
        @endcan
    </x-page-header>

    <div x-data="bulkSelect('{{ route('bulk.handle', 'payroll-periods') }}')" x-on:table-loaded="clear()">
    <x-bulk.bar resource="payroll-periods" />
    <div class="card">
        @if ($periods->isEmpty())
            <x-empty :title="__('No payroll periods yet')" :message="__('Create a period, then calculate payroll for eligible employees.')" icon="banknotes" />
        @else
            <div class="table-wrap"><table class="table">
                <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Period') }}</th><th>{{ __('Status') }}</th><th>{{ __('Employees') }}</th><th class="text-right">{{ __('Gross') }}</th><th class="text-right">{{ __('Net') }}</th><th class="text-right">{{ __('Unpaid') }}</th><th class="hidden md:table-cell">{{ __('Payslips') }}</th></tr></thead>
                <tbody>
                    @foreach ($periods as $period)
                        @php $s = $summaries[$period->id]; @endphp
                        <tr>
                            <td><x-bulk.check :id="$period->id" /></td><td><a class="link" href="{{ route('payroll.show', $period) }}">{{ $period->label() }}</a></td>
                            <td><x-status :value="$period->status" /></td>
                            <td>{{ $s['employees'] }}</td>
                            <td class="text-right tabular-nums">{{ money($s['gross']) }}</td>
                            <td class="text-right tabular-nums">{{ money($s['net']) }}</td>
                            <td class="text-right tabular-nums">{{ money($s['unpaid']) }}</td>
                            <td class="hidden md:table-cell">@if ($period->published_at)<x-badge color="green">{{ __('Published') }}</x-badge>@else<x-badge>{{ __('Not published') }}</x-badge>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            {{ $periods->links() }}
        @endif
    </div>
    </div>
</x-layouts.app>
