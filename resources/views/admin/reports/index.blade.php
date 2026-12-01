<x-layouts.app :title="__('Reports')">
    <x-page-header :title="__('Reports')" :subtitle="__('All reports use live data and respect your department access. Export to CSV (opens in Excel) or PDF, or print.')" />
    <div class="space-y-8">
        @foreach (['attendance' => __('Attendance'), 'hr' => __('HR'), 'payroll' => __('Payroll')] as $group => $label)
            @if (isset($groups[$group]))
                <section>
                    <h2 class="mb-3 text-sm font-semibold tracking-wide muted uppercase">{{ $label }}</h2>
                    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($groups[$group] as $report)
                            <a href="{{ route('reports.show', $report->key) }}" class="card card-body block transition hover:border-brand-200 dark:hover:border-brand-500/30">
                                <p class="font-semibold">{{ $report->title }}</p>
                                <p class="mt-1 text-sm muted">{{ $report->description }}</p>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach
    </div>
</x-layouts.app>
