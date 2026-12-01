<x-ajax-form :action="$action" :method="$method" class="space-y-4" :reload="true">
    <x-input name="name" :label="__('Name')" :value="$salaryComponent->name" required />
    <x-input name="code" :label="__('Code')" :value="$salaryComponent->code" required />
    <x-select name="type" :label="__('Type')" :options="\App\Enums\ComponentType::options()" :value="$salaryComponent->type?->value" required />
    <x-select name="calculation_type" :label="__('Default calculation')" :options="\App\Enums\CalculationType::options()" :value="$salaryComponent->calculation_type?->value" required />
    <x-checkbox name="is_recurring" :label="__('Recurring every month')" :checked="$salaryComponent->is_recurring" :help="__('Unchecked = one-time, applied only in the month selected on the employee structure.')" />
    <x-checkbox name="is_prorated" :label="__('Prorate for partial months')" :checked="$salaryComponent->is_prorated" />
    <x-checkbox name="is_active" :label="__('Active')" :checked="$salaryComponent->is_active" />
    <div class="flex justify-end"><x-submit>{{ __('Save') }}</x-submit></div>
</x-ajax-form>
