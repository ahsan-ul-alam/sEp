<x-ajax-form :action="$action" :method="$method" class="space-y-4" :reload="true">
    <x-input name="name" :label="__('Holiday name')" :value="$holiday->name" required />
    <div class="grid grid-cols-2 gap-3">
        <x-input name="start_date" type="date" :label="__('Start date')" :value="$holiday->start_date?->toDateString()" required />
        <x-input name="end_date" type="date" :label="__('End date')" :value="$holiday->end_date?->toDateString()" required />
    </div>
    <x-select name="type" :label="__('Type')" :options="$types" :value="$holiday->type?->value" required />
    <x-select name="office_id" :label="__('Applicable office')" :options="$offices" :value="$holiday->office_id" :placeholder="__('All offices')" />
    <x-textarea name="description" :label="__('Description')" :value="$holiday->description" rows="2" />
    <div class="flex justify-end"><x-submit>{{ __('Save') }}</x-submit></div>
</x-ajax-form>
