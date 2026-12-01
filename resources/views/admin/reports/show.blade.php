<x-layouts.app :title="$report->title">
    <x-page-header :title="$report->title" :subtitle="$report->description" :back="route('reports.index')">
        <button type="button" class="btn btn-secondary" onclick="window.print()"><x-icon name="printer" class="size-4" />{{ __('Print') }}</button>
        <a href="{{ route('reports.export', [$report->key, 'csv'] + $filters) }}" class="btn btn-secondary"><x-icon name="download" class="size-4" />{{ __('CSV / Excel') }}</a>
        <a href="{{ route('reports.export', [$report->key, 'pdf'] + $filters) }}" class="btn btn-primary"><x-icon name="download" class="size-4" />{{ __('PDF') }}</a>
    </x-page-header>

    <form method="GET" class="no-print card card-body mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($report->filters as $filter)
            @switch($filter)
                @case('date')
                    <x-input name="date" type="date" :label="__('Date')" :value="$filters['date'] ?? now()->toDateString()" />
                    @break
                @case('date_from')
                    <x-input name="date_from" type="date" :label="__('From')" :value="$filters['date_from'] ?? now()->startOfMonth()->toDateString()" />
                    @break
                @case('date_to')
                    <x-input name="date_to" type="date" :label="__('To')" :value="$filters['date_to'] ?? now()->toDateString()" />
                    @break
                @case('month')
                    <x-input name="month" type="month" :label="__('Month')" :value="$filters['month'] ?? (str_contains($report->key, 'payroll') || str_contains($report->key, 'earnings') ? now()->subMonthNoOverflow()->format('Y-m') : now()->format('Y-m'))" />
                    @break
                @case('year')
                    <x-input name="year" type="number" :label="__('Year')" :value="$filters['year'] ?? now()->year" />
                    @break
                @case('employee')
                    <x-select name="employee" :label="__('Employee')" :options="$options['employees']" :value="$filters['employee'] ?? null" :placeholder="__('Select employee…')" />
                    @break
                @case('department')
                    <x-select name="department" :label="__('Department')" :options="$options['departments']" :value="$filters['department'] ?? null" :placeholder="__('All')" />
                    @break
                @case('office')
                    <x-select name="office" :label="__('Office')" :options="$options['offices']" :value="$filters['office'] ?? null" :placeholder="__('All')" />
                    @break
                @default
                    <x-select :name="$filter" :label="__('Status')" :options="$options['statuses'][$filter] ?? []" :value="$filters[$filter] ?? null" :placeholder="__('All')" />
            @endswitch
        @endforeach
        <div class="flex items-end"><button type="submit" class="btn btn-primary w-full">{{ __('Apply filters') }}</button></div>
    </form>

    <div class="card">
        <div class="hidden px-5 pt-5 print:block">
            <p class="text-lg font-semibold">{{ setting('company.name') }} — {{ $report->title }}</p>
            <p class="text-xs muted">{{ collect($filters)->map(fn ($v, $k) => \Illuminate\Support\Str::headline($k).': '.$v)->implode(' · ') }} · {{ __('Generated :d', ['d' => format_datetime(now())]) }}</p>
        </div>
        @if ($rows->isEmpty())
            <x-empty :title="__('No data for the selected filters')" icon="chart" />
        @else
            <div class="table-wrap"><table class="table">
                <thead><tr>@foreach ($report->columns as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>@foreach ($row as $cell)<td class="whitespace-nowrap">{{ $cell }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table></div>
            <p class="border-t border-slate-100 px-5 py-3 text-xs muted dark:border-slate-800">
                {{ trans_choice(':count row|:count rows', $total) }}@if ($total > $rows->count()) — {{ __('showing the first :n; export for the full data set.', ['n' => $rows->count()]) }}@endif
            </p>
        @endif
    </div>
</x-layouts.app>
