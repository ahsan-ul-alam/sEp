<x-ajax-form :action="$action" :method="$method" class="space-y-4" :reload="true">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-input name="name" :label="__('Name')" :value="$leaveType->name" required />
        <x-input name="code" :label="__('Code')" :value="$leaveType->code" required />
        <x-input name="annual_entitlement" type="number" step="0.5" min="0" :label="__('Annual entitlement (days)')" :value="$leaveType->annual_entitlement" required />
        <x-input name="max_carry_forward" type="number" step="0.5" min="0" :label="__('Max carry forward (days)')" :value="$leaveType->max_carry_forward" />
        <x-input name="min_notice_days" type="number" min="0" :label="__('Minimum notice (days)')" :value="$leaveType->min_notice_days" />
        <x-input name="document_required_after_days" type="number" step="0.5" min="0" :label="__('Document required when longer than (days)')" :value="$leaveType->document_required_after_days" />
        <x-select name="applicable_employment_types[]" :label="__('Applicable employment types')" :options="$employmentTypes" :value="$leaveType->applicable_employment_types ?? []" multiple size="5" :help="__('None selected = all types.')" />
        <x-select name="applicable_gender" :label="__('Applicable gender')" :options="['male' => __('Male'), 'female' => __('Female'), 'other' => __('Other')]" :value="$leaveType->applicable_gender" :placeholder="__('All')" />
    </div>
    <div class="grid gap-3 sm:grid-cols-2">
        <x-checkbox name="is_paid" :label="__('Paid leave')" :checked="$leaveType->is_paid" />
        <x-checkbox name="carry_forward_enabled" :label="__('Carry forward unused days')" :checked="$leaveType->carry_forward_enabled" />
        <x-checkbox name="requires_document" :label="__('Supporting document required')" :checked="$leaveType->requires_document" />
        <x-checkbox name="allow_half_day" :label="__('Allow half-day')" :checked="$leaveType->allow_half_day" />
        <x-checkbox name="allow_negative_balance" :label="__('Allow negative balance')" :checked="$leaveType->allow_negative_balance" />
        <x-checkbox name="requires_manager_approval" :label="__('Department manager approval step')" :checked="$leaveType->requires_manager_approval" />
        <x-checkbox name="is_active" :label="__('Active')" :checked="$leaveType->is_active" />
    </div>
    <div class="flex justify-end"><x-submit>{{ __('Save') }}</x-submit></div>
</x-ajax-form>
