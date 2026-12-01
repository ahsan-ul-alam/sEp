<x-ajax-form :action="$action" :method="$method" class="space-y-4" :reload="$method !== 'POST'">
    <x-input name="name" :label="__('Name')" :value="$office->name" required />
    <x-input name="code" :label="__('Code')" :value="$office->code" required />
    <x-textarea name="address" :label="__('Address')" :value="$office->address" rows="2" />
    <x-input name="phone" :label="__('Phone')" :value="$office->phone" />
    <x-checkbox name="is_active" :label="__('Active')" :checked="$office->is_active" :help="__('Inactive offices block attendance for their employees.')" />
    <div class="flex justify-end"><x-submit>{{ __('Save') }}</x-submit></div>
</x-ajax-form>
