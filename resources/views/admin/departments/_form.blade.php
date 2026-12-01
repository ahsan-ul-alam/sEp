<x-ajax-form :action="$action" :method="$method" class="space-y-4" :reload="true">
    <x-input name="name" :label="__('Name')" :value="$department->name" required />
    <x-input name="code" :label="__('Code')" :value="$department->code" required :help="__('Letters, numbers, dashes and underscores.')" />
    <x-textarea name="description" :label="__('Description')" :value="$department->description" rows="2" />
    <x-select name="managers[]" :label="__('Department managers')" :options="$users" :value="$department->exists ? $department->managers->pluck('id')->all() : []" multiple size="5" :help="__('Hold Ctrl/Cmd to select multiple. Assign the Department Manager role in Users as well.')" />
    <x-checkbox name="is_active" :label="__('Active')" :checked="$department->is_active" />
    <div class="flex justify-end"><x-submit>{{ __('Save') }}</x-submit></div>
</x-ajax-form>
