<x-layouts.app :title="__('Salary Components')">
    @php
        $form = fn ($salaryComponent, $action, $method) => view('admin.salary-components._form', compact('salaryComponent', 'action', 'method'));
    @endphp
    <x-page-header :title="__('Salary Components')" :subtitle="__('Earning and deduction types. Amounts and percentages are set per employee in their salary structure. No tax rates are assumed.')">
        <x-modal :title="__('New component')" :trigger="__('Add Component')" trigger-class="btn btn-primary">
            {{ $form(new \App\Models\SalaryComponent(['is_recurring' => true, 'is_prorated' => true, 'is_active' => true]), route('salary-components.store'), 'POST') }}
        </x-modal>
    </x-page-header>
    <div x-data="bulkSelect('{{ route('bulk.handle', 'salary-components') }}')" x-on:table-loaded="clear()">
    <x-bulk.bar resource="salary-components" />
    <div class="card">
        <div class="table-wrap"><table class="table">
            <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Component') }}</th><th>{{ __('Type') }}</th><th>{{ __('Calculation') }}</th><th>{{ __('Behaviour') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($components as $salaryComponent)
                    <tr>
                        <td><x-bulk.check :id="$salaryComponent->id" /></td><td><span class="font-medium">{{ $salaryComponent->name }}</span><span class="block font-mono text-xs muted">{{ $salaryComponent->code }}</span></td>
                        <td><x-badge :color="$salaryComponent->type->value === 'earning' ? 'green' : 'red'">{{ $salaryComponent->type->label() }}</x-badge></td>
                        <td>{{ $salaryComponent->calculation_type->label() }}</td>
                        <td class="space-x-1 text-xs">
                            <x-badge>{{ $salaryComponent->is_recurring ? __('Recurring') : __('One-time') }}</x-badge>
                            @if ($salaryComponent->is_prorated)<x-badge color="blue">{{ __('Prorated') }}</x-badge>@endif
                        </td>
                        <td>@if ($salaryComponent->is_active)<x-badge color="green">{{ __('Active') }}</x-badge>@else<x-badge>{{ __('Inactive') }}</x-badge>@endif</td>
                        <td class="text-right">
                            <x-modal :title="__('Edit component')" :trigger="__('Edit')" trigger-class="btn btn-ghost btn-sm" class="inline-block text-left">
                                {{ $form($salaryComponent, route('salary-components.update', $salaryComponent), 'PUT') }}
                            </x-modal>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    </div>
    </div>
</x-layouts.app>
