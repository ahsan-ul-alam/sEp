<div class="no-print mb-6 flex gap-1 overflow-x-auto border-b border-slate-200 dark:border-slate-800">
    @foreach (array_filter([
        'leave.requests.index' => __('Requests'),
        'leave.calendar' => __('Calendar'),
        'leave.balances.index' => auth()->user()->can('leave.manage') ? __('Balances') : null,
    ]) as $route => $label)
        <a href="{{ route($route) }}" @class(['-mb-px border-b-2 px-4 py-2.5 text-sm font-medium whitespace-nowrap', 'border-brand-600 text-brand-700 dark:text-brand-100' => request()->routeIs($route), 'border-transparent muted' => ! request()->routeIs($route)])>{{ $label }}</a>
    @endforeach
</div>
