{{--
    Sticky bulk action bar. Place inside an element with x-data="bulkSelect('{{ route('bulk.handle', $resource) }}')".
    Pass either a registry resource key or an explicit $actions array (label/danger/confirm/inputs).
--}}
@props(['resource' => null, 'actions' => null])
@php
    $actions ??= $resource ? app(\App\Support\BulkActions::class)->actionsFor($resource, auth()->user()) : [];
@endphp
@if (count($actions))
    <div x-show="selected.length > 0" x-cloak x-transition
        class="no-print glass sticky top-16 z-10 mb-4 rounded-2xl border border-brand-200 p-3 shadow-lg dark:border-brand-500/30"
        role="region" aria-label="{{ __('Bulk actions') }}">
        <div class="flex flex-wrap items-end gap-3">
            <p class="pb-2 text-sm font-semibold text-slate-900 dark:text-white"><span x-text="selected.length"></span> {{ __('selected') }}</p>
            <div>
                <label class="label" for="bulk-action-{{ $resource }}">{{ __('Action') }}</label>
                <select id="bulk-action-{{ $resource }}" class="input py-1.5" x-model="action" x-ref="actionSelect">
                    <option value="">{{ __('Choose an action…') }}</option>
                    @foreach ($actions as $key => $action)
                        <option value="{{ $key }}" data-danger="{{ $action['danger'] ? 'true' : 'false' }}" data-confirm="{{ $action['confirm'] }}">{{ $action['label'] }}</option>
                    @endforeach
                </select>
            </div>
            @foreach ($actions as $key => $action)
                @foreach ($action['inputs'] as $input)
                    <div x-show="action === '{{ $key }}'" x-cloak>
                        <label class="label" for="bulk-{{ $key }}-{{ $input['name'] }}">{{ $input['label'] }}</label>
                        @if ($input['type'] === 'select')
                            <select id="bulk-{{ $key }}-{{ $input['name'] }}" name="{{ $input['name'] }}" class="input py-1.5" data-bulk-input="{{ $key }}" data-label="{{ $input['label'] }}" @if ($input['required']) required @endif>
                                <option value="">{{ __('Select…') }}</option>
                                @foreach ($input['options'] as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        @else
                            <input id="bulk-{{ $key }}-{{ $input['name'] }}" name="{{ $input['name'] }}" class="input py-1.5"
                                type="{{ $input['type'] === 'number' ? 'number' : ($input['type'] === 'date' ? 'date' : 'text') }}"
                                @if ($input['type'] === 'number') step="0.5" @endif
                                @if ($input['type'] === 'date') value="{{ now()->toDateString() }}" @endif
                                data-bulk-input="{{ $key }}" data-label="{{ $input['label'] }}" @if ($input['required']) required @endif>
                        @endif
                    </div>
                @endforeach
            @endforeach
            <div class="ml-auto flex gap-2">
                <button type="button" class="btn btn-ghost btn-sm" x-on:click="clear()">{{ __('Clear') }}</button>
                <button type="button" class="btn btn-sm" :class="$refs.actionSelect?.selectedOptions[0]?.dataset.danger === 'true' ? 'btn-danger' : 'btn-primary'"
                    x-on:click="apply()" :disabled="busy || !action" :aria-busy="busy">{{ __('Apply') }}</button>
            </div>
        </div>
        <template x-if="skipped.length">
            <div class="mt-3 max-h-40 overflow-y-auto rounded-xl bg-amber-50 p-3 text-xs text-amber-900 dark:bg-amber-500/10 dark:text-amber-200" role="alert">
                <p class="mb-1 font-semibold">{{ __('Skipped items') }} (<span x-text="skipped.length"></span>) — <button type="button" class="underline" x-on:click="window.location.reload()">{{ __('reload to see changes') }}</button></p>
                <template x-for="item in skipped" :key="item.id"><p><span class="font-medium" x-text="item.label"></span>: <span x-text="item.reason"></span></p></template>
            </div>
        </template>
    </div>
@endif
