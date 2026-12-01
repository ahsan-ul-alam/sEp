@props(['id', 'label' => null])
<input type="checkbox" value="{{ $id }}" data-bulk-id x-model="selected" class="size-4 rounded border-slate-300 text-brand-600"
    aria-label="{{ $label ? __('Select :item', ['item' => $label]) : __('Select row') }}">
