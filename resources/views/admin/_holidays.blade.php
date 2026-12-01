@forelse ($holidays as $holiday)
    <div class="flex justify-between border-b border-slate-100 py-2 text-sm last:border-0 dark:border-slate-800">
        <span>{{ $holiday->name }}</span>
        <span class="text-xs muted">{{ format_date($holiday->start_date) }}@if ($holiday->durationDays() > 1) – {{ format_date($holiday->end_date) }}@endif</span>
    </div>
@empty
    <x-empty :title="__('No upcoming holidays')" icon="calendar" class="py-6" />
@endforelse
