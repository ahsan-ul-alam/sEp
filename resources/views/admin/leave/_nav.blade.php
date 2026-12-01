<div class="no-print mb-6 flex gap-1 overflow-x-auto border-b border-ink-200 dark:border-ink-800">
    @foreach (array_filter([
        'leave.requests.index' => __('Requests'),
        'leave.calendar' => __('Calendar'),
        'leave.balances.index' => auth()->user()->can('leave.manage') ? __('Balances') : null,
    ]) as $route => $label)
        <a href="{{ route($route) }}" @class(['tab', 'tab-active' => request()->routeIs($route)])>{{ $label }}</a>
    @endforeach
</div>
