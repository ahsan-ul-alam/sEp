<x-layouts.app :title="__('New Application')">
    <x-page-header :title="__('New Application')" :subtitle="__('Choose an application type and fill in the details.')" :back="route('my.applications.index')" />

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card :title="__('Application type')" class="lg:col-span-1">
            <ul class="space-y-1">
                @foreach ($types as $type)
                    <li>
                        <a href="{{ route('my.applications.create', ['type' => $type->id]) }}" @class(['menu-link', 'bg-brand-50 text-ink-900 ring-1 ring-brand-300/60 dark:bg-brand-500/10 dark:text-white' => $selected?->id === $type->id])>
                            <x-icon :name="$type->is_confidential ? 'shield' : 'document'" class="size-4" />
                            <span class="truncate">{{ $type->name }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </x-card>

        <div class="lg:col-span-2">
            @if ($selected)
                <x-card :title="$selected->name" :subtitle="$selected->description">
                    @if ($selected->is_confidential)
                        <p class="mb-4 rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">{{ __('This application is confidential. Only authorized HR staff can view it; your department manager cannot.') }}</p>
                    @endif
                    <x-ajax-form :action="route('my.applications.store')" :files="true" class="space-y-4">
                        <input type="hidden" name="application_type_id" value="{{ $selected->id }}">
                        <x-input name="subject" :label="__('Subject')" required maxlength="255" />
                        <x-textarea name="description" :label="__('Description')" rows="4" />
                        @foreach ($selected->fields as $field)
                            @php $name = 'fields['.$field->key.']'; @endphp
                            @switch($field->type->value)
                                @case('textarea')
                                    <x-textarea :name="$name" :label="$field->label" :required="$field->is_required" />
                                    @break
                                @case('select')
                                    <x-select :name="$name" :label="$field->label" :options="collect($field->options)->mapWithKeys(fn ($o) => [str_replace(',', '', $o) => $o])" :placeholder="__('Select…')" :required="$field->is_required" />
                                    @break
                                @case('file')
                                    <x-input :name="$name" type="file" :label="$field->label" :required="$field->is_required" />
                                    @break
                                @case('number')
                                    <x-input :name="$name" type="number" step="0.01" min="0" :label="$field->label" :required="$field->is_required" />
                                    @break
                                @default
                                    <x-input :name="$name" :type="$field->type->value === 'date' ? 'date' : 'text'" :label="$field->label" :required="$field->is_required" />
                            @endswitch
                        @endforeach
                        <x-input name="attachments[]" type="file" multiple :label="$selected->requires_attachment ? __('Supporting attachments (required)') : __('Supporting attachments (optional)')" :help="__('Up to 5 files. PDF, image or Word, max :size MB each.', ['size' => intdiv(config('hr.uploads.max_kb'), 1024)])" />
                        <div class="flex justify-end"><x-submit>{{ __('Submit application') }}</x-submit></div>
                    </x-ajax-form>
                </x-card>
            @else
                <div class="card"><x-empty :title="__('Select an application type')" :message="__('Pick a type from the list to see the form.')" icon="clipboard" /></div>
            @endif
        </div>
    </div>
</x-layouts.app>
