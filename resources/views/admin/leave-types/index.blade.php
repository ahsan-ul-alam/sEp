<x-layouts.app :title="__('Leave Types')">
    @php
        $form = fn ($leaveType, $action, $method) => view('admin.leave-types._form', ['leaveType' => $leaveType, 'action' => $action, 'method' => $method, 'employmentTypes' => $employmentTypes]);
    @endphp
    <x-page-header :title="__('Leave Types')" :subtitle="__('Entitlements, carry-forward, documents, notice and approval policy per leave type.')">
        <x-modal :title="__('New leave type')" :trigger="__('Add Leave Type')" trigger-class="btn btn-primary" max-width="max-w-2xl">
            {{ $form(new \App\Models\LeaveType(['is_paid' => true, 'allow_half_day' => true, 'requires_manager_approval' => true, 'is_active' => true]), route('leave-types.store'), 'POST') }}
        </x-modal>
    </x-page-header>
    <div x-data="bulkSelect('{{ route('bulk.handle', 'leave-types') }}')" x-on:table-loaded="clear()">
    <x-bulk.bar resource="leave-types" />
    <div class="card">
        <div class="table-wrap"><table class="table">
            <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Leave type') }}</th><th>{{ __('Entitlement') }}</th><th>{{ __('Policy') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($types as $leaveType)
                    <tr>
                        <td><x-bulk.check :id="$leaveType->id" /></td><td><span class="font-medium">{{ $leaveType->name }}</span><span class="block text-xs muted">{{ $leaveType->code }}</span></td>
                        <td>{{ format_days($leaveType->annual_entitlement) }} {{ __('days/yr') }}</td>
                        <td class="space-x-1 text-xs">
                            <x-badge :color="$leaveType->is_paid ? 'green' : 'gray'">{{ $leaveType->is_paid ? __('Paid') : __('Unpaid') }}</x-badge>
                            @if ($leaveType->carry_forward_enabled)<x-badge color="blue">{{ __('Carry ≤ :d', ['d' => format_days($leaveType->max_carry_forward)]) }}</x-badge>@endif
                            @if ($leaveType->requires_document)<x-badge>{{ __('Document') }}</x-badge>@endif
                            @if ($leaveType->min_notice_days)<x-badge>{{ __(':d days notice', ['d' => $leaveType->min_notice_days]) }}</x-badge>@endif
                            @if ($leaveType->allow_negative_balance)<x-badge color="amber">{{ __('Negative allowed') }}</x-badge>@endif
                        </td>
                        <td>@if ($leaveType->is_active)<x-badge color="green">{{ __('Active') }}</x-badge>@else<x-badge>{{ __('Inactive') }}</x-badge>@endif</td>
                        <td class="text-right">
                            <x-modal :title="__('Edit leave type')" :trigger="__('Edit')" trigger-class="btn btn-ghost btn-sm" class="inline-block text-left" max-width="max-w-2xl">
                                {{ $form($leaveType, route('leave-types.update', $leaveType), 'PUT') }}
                            </x-modal>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    </div>
    </div>
</x-layouts.app>
