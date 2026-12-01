@php
    $editing = $type->exists;
    $fieldRows = $editing ? $type->fields->map(fn ($f) => ['id' => $f->id, 'label' => $f->label, 'type' => $f->type->value, 'options' => implode(', ', $f->options ?? []), 'is_required' => $f->is_required])->values() : collect();
@endphp
<x-layouts.app :title="$editing ? $type->name : __('New application type')">
    <x-page-header :title="$editing ? $type->name : __('New application type')" :back="route('application-types.index')" />

    <x-ajax-form :action="$editing ? route('application-types.update', $type) : route('application-types.store')" :method="$editing ? 'PUT' : 'POST'" :reset="false" class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-1">
            <x-card :title="__('General')">
                <div class="space-y-4">
                    <x-input name="name" :label="__('Name')" :value="$type->name" required />
                    <x-textarea name="description" :label="__('Description')" :value="$type->description" rows="3" />
                    <x-checkbox name="requires_attachment" :label="__('Attachment required')" :checked="$type->requires_attachment" />
                    <x-checkbox name="is_confidential" :label="__('Confidential (restricted visibility)')" :checked="$type->is_confidential" :help="__('Only users with the confidential permission can view or act.')" />
                    <x-checkbox name="is_active" :label="__('Active')" :checked="$type->is_active" />
                </div>
            </x-card>
            <x-card :title="__('Approval workflow')">
                <div class="space-y-4">
                    <x-checkbox name="requires_manager_approval" :label="__('Step 1: department manager approval')" :checked="$type->requires_manager_approval" :help="__('Skipped automatically when the department has no manager.')" />
                    <x-select name="approver_role_id" :label="__('Approver role')" :options="$roles" :value="$type->approver_role_id" :placeholder="__('Any authorized approver')" />
                    <x-select name="final_approver_role_id" :label="__('Final approver role (multi-step)')" :options="$roles" :value="$type->final_approver_role_id" :placeholder="__('None')" />
                    @if ($editing && $type->is_system)
                        <p class="text-xs muted">{{ __('Handler: :h. Approval triggers its business effect (e.g. leave balance, attendance correction).', ['h' => $type->handler->label()]) }}</p>
                    @endif
                </div>
            </x-card>
        </div>

        <div class="lg:col-span-2">
            <x-card :title="__('Structured fields')" :subtitle="$editing && $type->is_system ? __('Fields of system types are fixed because approval handlers depend on them.') : __('Text, textarea, number, date, dropdown or file attachment.')">
                <div x-data="{ rows: @js($fieldRows), add() { this.rows.push({ id: null, label: '', type: 'text', options: '', is_required: false }) } }" class="space-y-3">
                    <template x-for="(row, index) in rows" :key="index">
                        <div class="grid gap-3 rounded-2xl border border-slate-200 p-3 sm:grid-cols-12 dark:border-slate-700">
                            <input type="hidden" :name="`fields[${index}][id]`" :value="row.id">
                            <div class="sm:col-span-4">
                                <label class="label" :for="`fl${index}`">{{ __('Label') }}</label>
                                <input class="input" :id="`fl${index}`" :name="`fields[${index}][label]`" x-model="row.label" required @disabled($editing && $type->is_system)>
                            </div>
                            <div class="sm:col-span-3">
                                <label class="label" :for="`ft${index}`">{{ __('Type') }}</label>
                                <select class="input" :id="`ft${index}`" :name="`fields[${index}][type]`" x-model="row.type" @disabled($editing && $type->is_system)>
                                    @foreach (\App\Enums\CustomFieldType::options() as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                                </select>
                            </div>
                            <div class="sm:col-span-3" x-show="row.type === 'select'">
                                <label class="label" :for="`fo${index}`">{{ __('Options (comma separated)') }}</label>
                                <input class="input" :id="`fo${index}`" :name="`fields[${index}][options]`" x-model="row.options" @disabled($editing && $type->is_system)>
                            </div>
                            <div class="flex items-end gap-2 sm:col-span-2" :class="row.type !== 'select' && 'sm:col-start-11'">
                                <label class="flex items-center gap-1.5 pb-2 text-sm"><input type="hidden" :name="`fields[${index}][is_required]`" value="0"><input type="checkbox" value="1" :name="`fields[${index}][is_required]`" x-model="row.is_required" class="size-4 rounded" @disabled($editing && $type->is_system)> {{ __('Req.') }}</label>
                                @unless ($editing && $type->is_system)
                                    <button type="button" class="btn btn-ghost btn-sm text-red-600" x-on:click="rows.splice(index, 1)" aria-label="{{ __('Remove field') }}"><x-icon name="trash" class="size-4" /></button>
                                @endunless
                            </div>
                        </div>
                    </template>
                    <p x-show="rows.length === 0" class="text-sm muted">{{ __('No structured fields. Employees will provide a subject, description and optional attachments.') }}</p>
                    @unless ($editing && $type->is_system)
                        <button type="button" class="btn btn-secondary btn-sm" x-on:click="add()"><x-icon name="plus" class="size-4" />{{ __('Add field') }}</button>
                    @endunless
                    <p class="field-error" x-show="error('fields')" x-text="error('fields')"></p>
                </div>
            </x-card>
            <div class="mt-6 flex justify-end"><x-submit>{{ __('Save application type') }}</x-submit></div>
        </div>
    </x-ajax-form>
</x-layouts.app>
