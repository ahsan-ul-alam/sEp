<x-ajax-form :action="$action" :method="$method" class="space-y-4" :reload="true">
    <x-input name="name" :label="__('Name')" :value="$component->name" required />
    <x-input name="code" :label="__('Code')" :value="$component->code" required />
    <x-select name="type" :label="__('Type')" :options="\App\Enums\ComponentType::options()" :value="$component->type?->value" required />
    <x-select name="calculation_type" :label="__('Default calculation')" :options="\App\Enums\CalculationType::options()" :value="$component->calculation_type?->value" required />
    <x-checkbox name="is_recurring" :label="__('Recurring every month')" :checked="$component->is_recurring" :help="__('Unchecked = one-time, applied only in the month selected on the employee structure.')" />
    <x-checkbox name="is_prorated" :label="__('Prorate for partial months')" :checked="$component->is_prorated" />
    <x-checkbox name="is_active" :label="__('Active')" :checked="$component->is_active" />
    <div class="flex justify-end"><x-submit>{{ __('Save') }}</x-submit></div>
</x-ajax-form>
