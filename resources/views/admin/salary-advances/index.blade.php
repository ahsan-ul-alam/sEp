<x-layouts.app :title="__('Advances & Loans')">
    <x-page-header :title="__('Salary Advances & Loans')" :subtitle="__('Recovered automatically through payroll installments once payroll is approved.')">
        <x-modal :title="__('Record advance or loan')" :trigger="__('New advance')" trigger-class="btn btn-primary">
            <x-ajax-form :action="route('salary-advances.store')" class="space-y-4" :reload="true">
                <x-select name="employee_id" :label="__('Employee')" :options="$employees" :placeholder="__('Select…')" required />
                <x-select name="type" :label="__('Type')" :options="['advance' => __('Salary advance'), 'loan' => __('Loan')]" required />
                <div class="grid grid-cols-2 gap-3">
                    <x-input name="amount" type="number" step="0.01" min="0" :label="__('Amount')" required />
                    <x-input name="installments" type="number" min="1" max="120" :label="__('Installments')" value="1" required />
                </div>
                <x-input name="recovery_start_period" type="month" :label="__('Recovery starts')" :value="now()->addMonthNoOverflow()->format('Y-m')" required />
                <x-textarea name="remarks" :label="__('Remarks / approval reference')" required />
                <div class="flex justify-end"><x-submit>{{ __('Save') }}</x-submit></div>
            </x-ajax-form>
        </x-modal>
    </x-page-header>
    <div x-data="bulkSelect('{{ route('bulk.handle', 'salary-advances') }}')" x-on:table-loaded="clear()">
    <x-bulk.bar resource="salary-advances" />
    <div class="card">
        @if ($advances->isEmpty())
            <x-empty :title="__('No advances or loans')" icon="banknotes" />
        @else
            <div class="table-wrap"><table class="table">
                <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Employee') }}</th><th>{{ __('Type') }}</th><th>{{ __('Amount') }}</th><th>{{ __('Installment') }}</th><th>{{ __('Recovered') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($advances as $advance)
                        <tr>
                            <td><x-bulk.check :id="$advance->id" /></td><td>{{ $advance->employee->full_name }}<span class="block text-xs muted">{{ __('From :p', ['p' => $advance->recovery_start_period]) }} @if ($advance->disbursed_on) · {{ __('Disbursed :d', ['d' => format_date($advance->disbursed_on)]) }}@endif</span></td>
                            <td>{{ $advance->type === 'loan' ? __('Loan') : __('Advance') }}</td>
                            <td class="tabular-nums">{{ money($advance->amount) }}</td>
                            <td class="tabular-nums">{{ money($advance->installment_amount) }}</td>
                            <td class="tabular-nums">{{ money($advance->recovered_amount) }}<span class="block text-xs muted">{{ __('Outstanding') }} {{ money($advance->outstanding()) }}</span></td>
                            <td><x-badge :color="['active' => 'blue', 'settled' => 'green', 'cancelled' => 'gray'][$advance->status] ?? 'gray'">{{ __(ucfirst($advance->status)) }}</x-badge></td>
                            <td class="text-right whitespace-nowrap">
                                @if (! $advance->disbursed_on && $advance->status === 'active')
                                    <x-modal :title="__('Record disbursement')" :trigger="__('Disbursed')" trigger-class="btn btn-ghost btn-sm" class="inline-block text-left">
                                        <x-ajax-form :action="route('salary-advances.disburse', $advance)" class="space-y-4" :reload="true">
                                            <x-input name="disbursed_on" type="date" :label="__('Disbursed on')" :value="now()->toDateString()" required :id="'disb_'.$advance->id" />
                                            <div class="flex justify-end"><x-submit>{{ __('Save') }}</x-submit></div>
                                        </x-ajax-form>
                                    </x-modal>
                                @endif
                                @if ($advance->recovered_amount === 0 && $advance->status === 'active')
                                    <x-ajax-form :action="route('salary-advances.cancel', $advance)" :confirm="__('Cancel this advance?')" :danger="true" :reload="true" class="inline">
                                        <x-submit variant="ghost" class="btn-sm text-red-600">{{ __('Cancel') }}</x-submit>
                                    </x-ajax-form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            {{ $advances->links() }}
        @endif
    </div>
    </div>
</x-layouts.app>
