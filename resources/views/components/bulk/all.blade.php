<input type="checkbox" class="size-4 rounded border-slate-300 text-brand-600" aria-label="{{ __('Select all on this page') }}"
    x-on:change="toggleAll($event)" x-effect="$el.checked = allChecked()">
