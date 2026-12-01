<x-layouts.app :title="__('Leave calendar')">
    <x-page-header :title="__('Leave Management')" :subtitle="__('Approved and pending leave for :month', ['month' => $month->translatedFormat('F Y')])">
        <form method="GET">
            <label for="month" class="sr-only">{{ __('Month') }}</label>
            <input id="month" type="month" name="month" value="{{ $month->format('Y-m') }}" class="input" onchange="this.form.submit()">
        </form>
    </x-page-header>
    @include('admin.leave._nav')

    <div class="card overflow-hidden">
        <div class="grid grid-cols-7 border-b border-slate-200 text-center text-xs font-semibold muted dark:border-slate-800">
            @foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $day)<div class="py-2">{{ __($day) }}</div>@endforeach
        </div>
        <div class="grid grid-cols-7">
            @for ($i = 0; $i < $month->dayOfWeek; $i++)<div class="min-h-24 border-r border-b border-slate-100 bg-slate-50/50 dark:border-slate-800 dark:bg-slate-900/40"></div>@endfor
            @foreach ($days as $date => $items)
                <div class="min-h-24 border-r border-b border-slate-100 p-1.5 dark:border-slate-800">
                    <p @class(['text-xs font-semibold', 'text-brand-600' => $date === now()->toDateString()])>{{ (int) substr($date, 8) }}</p>
                    <div class="mt-1 space-y-0.5">
                        @foreach ($items->take(3) as $leave)
                            <p @class(['truncate rounded px-1 text-[10px]', 'bg-blue-100 text-blue-800 dark:bg-blue-500/20 dark:text-blue-200' => $leave->status->value === 'approved', 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-200' => $leave->status->value === 'pending']) title="{{ $leave->employee->full_name }} — {{ $leave->leaveType->name }}">{{ $leave->employee->full_name }}</p>
                        @endforeach
                        @if ($items->count() > 3)<p class="text-[10px] muted">+{{ $items->count() - 3 }}</p>@endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    <p class="mt-3 flex gap-4 text-xs muted"><span><span class="inline-block size-2 rounded bg-blue-400"></span> {{ __('Approved') }}</span><span><span class="inline-block size-2 rounded bg-amber-400"></span> {{ __('Pending') }}</span></p>
</x-layouts.app>
