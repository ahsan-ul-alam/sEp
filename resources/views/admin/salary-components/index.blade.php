<x-layouts.app :title="__('Salary Components')">
    @php
        $form = fn ($component, $action, $method) => view('admin.salary-components._form', compact('component', 'action', 'method'));
    @endphp
    <x-page-header :title="__('Salary Components')" :subtitle="__('Earning and deduction types. Amounts and percentages are set per employee in their salary structure. No tax rates are assumed.')">
        <x-modal :title="__('New component')" :trigger="__('Add Component')" trigger-class="btn btn-primary">
            {{ $form(new \App\Models\SalaryComponent(['is_recurring' => true, 'is_prorated' => true, 'is_active' => true]), route('salary-components.store'), 'POST') }}
        </x-modal>
    </x-page-header>
    <div class="card">
        <div class="table-wrap"><table class="table">
            <thead><tr><th>{{ __('Component') }}</th><th>{{ __('Type') }}</th><th>{{ __('Calculation') }}</th><th>{{ __('Behaviour') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($components as $component)
                    <tr>
                        <td><span class="font-medium">{{ $component->name }}</span><span class="block font-mono text-xs muted">{{ $component->code }}</span></td>
                        <td><x-badge :color="$component->type->value === 'earning' ? 'green' : 'red'">{{ $component->type->label() }}</x-badge></td>
                        <td>{{ $component->calculation_type->label() }}</td>
                        <td class="space-x-1 text-xs">
                            <x-badge>{{ $component->is_recurring ? __('Recurring') : __('One-time') }}</x-badge>
                            @if ($component->is_prorated)<x-badge color="blue">{{ __('Prorated') }}</x-badge>@endif
                        </td>
                        <td>@if ($component->is_active)<x-badge color="green">{{ __('Active') }}</x-badge>@else<x-badge>{{ __('Inactive') }}</x-badge>@endif</td>
                        <td class="text-right">
                            <x-modal :title="__('Edit component')" :trigger="__('Edit')" trigger-class="btn btn-ghost btn-sm" class="inline-block text-left">
                                {{ $form($component, route('salary-components.update', $component), 'PUT') }}
                            </x-modal>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    </div>
</x-layouts.app>
