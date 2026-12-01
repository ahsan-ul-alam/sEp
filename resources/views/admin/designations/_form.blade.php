<x-ajax-form :action="$action" :method="$method" class="space-y-4" :reload="true">
    <x-input name="name" :label="__('Name')" :value="$designation->name" required />
    <x-select name="department_id" :label="__('Department')" :options="$departments" :value="$designation->department_id" :placeholder="__('Any department')" />
    <x-input name="grade" type="number" min="0" max="100" :label="__('Grade (optional)')" :value="$designation->grade" />
    <x-checkbox name="is_active" :label="__('Active')" :checked="$designation->is_active" />
    <div class="flex justify-end"><x-submit>{{ __('Save') }}</x-submit></div>
</x-ajax-form>
