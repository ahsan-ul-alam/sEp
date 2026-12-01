<x-layouts.app :title="__('Payroll — :p', ['p' => $period->label()])">
    @php $status = $period->status->value; @endphp
    <x-page-header :title="__('Payroll — :p', ['p' => $period->label()])" :subtitle="format_date($period->start_date).' – '.format_date($period->end_date)" :back="route('payroll.index')">
        <x-status :value="$period->status" />
        <a href="{{ route('payroll.export', $period) }}" class="btn btn-secondary"><x-icon name="download" class="size-4" />{{ __('CSV') }}</a>
        @if (in_array($status, ['draft', 'calculated', 'under_review']))
            @can('payroll.prepare')
                <x-modal :title="__('Calculate payroll')" :trigger="$status === 'draft' ? __('Calculate') : __('Recalculate')" trigger-class="btn btn-primary">
                    <x-ajax-form :action="route('payroll.generate', $period)" class="space-y-4" :reload="true">
                        <p class="text-sm muted">{{ __('Calculates (or recalculates) payroll for all eligible employees using the current salary structures, attendance and rules. Manual adjustments are preserved.') }}</p>
                        <x-select name="departments[]" :label="__('Limit to departments (optional)')" :options="$departments" multiple size="6" />
                        <div class="flex justify-end"><x-submit>{{ __('Run calculation') }}</x-submit></div>
                    </x-ajax-form>
                </x-modal>
            @endcan
        @endif
        @if ($status === 'calculated')
            @can('payroll.prepare')
                <x-ajax-form :action="route('payroll.submit', $period)" :confirm="__('Submit this payroll for review?')" :reload="true"><x-submit variant="secondary">{{ __('Submit for review') }}</x-submit></x-ajax-form>
            @endcan
        @endif
        @if ($status === 'under_review')
            @can('payroll.approve')
                <x-ajax-form :action="route('payroll.approve', $period)" :confirm="__('Approve payroll? Figures will be locked and advance recoveries recorded.')" :reload="true"><x-submit variant="success">{{ __('Approve') }}</x-submit></x-ajax-form>
            @endcan
        @endif
        @if ($status === 'approved' && ! $period->published_at)
            @can('payroll.approve')
                <x-modal :title="__('Reverse approval')" :trigger="__('Reopen')" trigger-class="btn btn-secondary">
                    <x-ajax-form :action="route('payroll.reopen', $period)" class="space-y-4" :reload="true">
                        <p class="text-sm muted">{{ __('Only possible before payments are recorded or payslips are published.') }}</p>
                        <x-textarea name="reason" :label="__('Reason')" required />
                        <div class="flex justify-end"><x-submit variant="danger">{{ __('Reverse approval') }}</x-submit></div>
                    </x-ajax-form>
                </x-modal>
            @endcan
        @endif
        @if (in_array($status, ['approved', 'paid', 'closed']))
            @can('payroll.publish')
                <x-ajax-form :action="route('payroll.publish', $period)" :confirm="__('Publish payslips to employees? They will be notified.')" :reload="true"><x-submit>{{ $period->published_at ? __('Publish new payslips') : __('Publish payslips') }}</x-submit></x-ajax-form>
            @endcan
        @endif
        @if ($status === 'paid')
            @can('payroll.approve')
                <x-ajax-form :action="route('payroll.close', $period)" :confirm="__('Close this payroll period?')" :reload="true"><x-submit variant="secondary">{{ __('Close period') }}</x-submit></x-ajax-form>
            @endcan
        @endif
    </x-page-header>

    @if ($generateResult && count($generateResult['skipped']))
        <div class="mb-6 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
            <p class="font-semibold">{{ __('Skipped employees') }}</p>
            <ul class="mt-1 list-disc pl-5">@foreach ($generateResult['skipped'] as $line)<li>{{ $line }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="mb-6 grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
        <x-stat :label="__('Employees')" :value="$summary['employees']" icon="users" />
        <x-stat :label="__('Total gross')" :value="money($summary['gross'])" icon="banknotes" tone="blue" />
        <x-stat :label="__('Total deductions')" :value="money($summary['deductions'])" icon="banknotes" tone="red" />
        <x-stat :label="__('Total net')" :value="money($summary['net'])" icon="banknotes" tone="green" />
        <x-stat :label="__('Total paid')" :value="money($summary['paid'])" icon="check" tone="purple" />
        <x-stat :label="__('Total unpaid')" :value="money($summary['unpaid'])" icon="clock" tone="amber" />
    </div>

    <p class="mb-4 text-xs muted">
        @if ($period->preparer){{ __('Prepared by :n', ['n' => $period->preparer->name]) }}@endif
        @if ($period->calculated_at) · {{ __('calculated :d', ['d' => format_datetime($period->calculated_at)]) }}@endif
        @if ($period->approver) · {{ __('approved by :n on :d', ['n' => $period->approver->name, 'd' => format_datetime($period->approved_at)]) }}@endif
        @if ($period->rules_snapshot) · {{ __('proration: :m', ['m' => \Illuminate\Support\Str::headline($period->rules_snapshot['proration_method'] ?? '')]) }}@endif
    </p>

    <div x-data="bulkSelect('{{ route('bulk.handle', 'payrolls') }}')" x-on:table-loaded="clear()">
    <x-bulk.bar resource="payrolls" />
    <div x-data="ajaxTable">
        <form action="{{ route('payroll.show', $period) }}" method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-3" x-on:submit.prevent="filter($event)" x-on:change="filter($event)">
            <input type="search" name="search" value="{{ request('search') }}" placeholder="{{ __('Search employee') }}" class="input" aria-label="{{ __('Search') }}" x-on:input="debounced($event)" x-on:change.stop>
            <select name="department" class="input" aria-label="{{ __('Department') }}">
                <option value="">{{ __('All departments') }}</option>
                @foreach ($departments as $id => $name)<option value="{{ $id }}" @selected((int) request('department') === $id)>{{ $name }}</option>@endforeach
            </select>
            <select name="payment_status" class="input" aria-label="{{ __('Payment status') }}">
                <option value="">{{ __('Any payment status') }}</option>
                @foreach (\App\Enums\PaymentStatus::options() as $v => $l)<option value="{{ $v }}" @selected(request('payment_status') === $v)>{{ $l }}</option>@endforeach
            </select>
        </form>
        <div class="card relative overflow-hidden">
            <x-table-loading />
            <div data-table>
                @fragment('table')
                    @if ($payrolls->isEmpty())
                        <x-empty :title="__('No payroll records')" :message="__('Run the calculation to generate payroll.')" icon="banknotes" />
                    @else
                        <div class="table-wrap"><table class="table">
                            <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Employee') }}</th><th class="hidden md:table-cell">{{ __('Days (P/A/UL)') }}</th><th class="text-right">{{ __('Gross') }}</th><th class="text-right">{{ __('Deductions') }}</th><th class="text-right">{{ __('Net') }}</th><th>{{ __('Payment') }}</th></tr></thead>
                            <tbody>
                                @foreach ($payrolls as $p)
                                    <tr>
                                        <td><x-bulk.check :id="$p->id" /></td><td><a class="link" href="{{ route('payroll.payroll', [$period, $p]) }}">{{ $p->employee->full_name }}</a><span class="block text-xs muted">{{ $p->employee->employee_code }} · {{ $p->employee->department?->name }}</span></td>
                                        <td class="hidden text-xs md:table-cell">{{ format_days($p->present_days) }} / {{ format_days($p->absent_days) }} / {{ format_days($p->unpaid_leave_days) }}</td>
                                        <td class="text-right tabular-nums">{{ money($p->gross_salary) }}</td>
                                        <td class="text-right tabular-nums">{{ money($p->total_deductions) }}</td>
                                        <td @class(['text-right font-semibold tabular-nums', 'text-red-600' => $p->net_salary < 0])>{{ money($p->net_salary) }}</td>
                                        <td><x-status :value="$p->payment_status" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table></div>
                        {{ $payrolls->links() }}
                    @endif
                @endfragment
            </div>
        </div>
    </div>
    </div>
</x-layouts.app>
