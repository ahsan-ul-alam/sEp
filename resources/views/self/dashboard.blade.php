<x-layouts.app :title="__('Dashboard')">
    <div class="mb-6 flex items-center gap-4">
        @if ($employee->photo_path)
            <img src="{{ route('employees.photo', $employee) }}" alt="" class="size-14 rounded-2xl object-cover">
        @else
            <span class="grid size-14 place-items-center rounded-2xl bg-brand-100 text-lg font-semibold text-brand-700">{{ $employee->initials() }}</span>
        @endif
        <div class="min-w-0">
            <h1 class="truncate text-xl font-semibold text-slate-900 sm:text-2xl dark:text-white">{{ $greeting }}, {{ \Illuminate\Support\Str::before($employee->full_name, ' ') ?: $employee->full_name }}</h1>
            <p class="truncate text-sm muted">{{ $employee->designation?->name }} @if ($employee->department) · {{ $employee->department->name }} @endif · {{ $employee->employee_code }}</p>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-1">
            @include('self.attendance._card', ['state' => $state])
        </div>

        <div class="space-y-6 lg:col-span-2">
            <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
                <x-stat :label="__('Present this month')" :value="$monthly['present']" icon="check" tone="green" />
                <x-stat :label="__('Late arrivals')" :value="$monthly['late']" icon="clock" tone="amber" />
                <x-stat :label="__('Absent')" :value="$monthly['absent']" icon="x" tone="red" />
                <x-stat :label="__('Hours worked')" :value="format_minutes($monthly['worked'])" icon="chart" tone="blue" />
            </div>

            <div class="grid gap-6 md:grid-cols-2">
                <x-card :title="__('Leave balance')">
                    <x-slot:actions><a href="{{ route('my.leave.index') }}" class="text-xs link">{{ __('Apply') }}</a></x-slot:actions>
                    @forelse ($balances as $row)
                        @php $total = max(0.5, $row['balance']->total()); $available = $row['balance']->available(); @endphp
                        <div class="mb-3 last:mb-0">
                            <div class="flex justify-between text-sm"><span>{{ $row['type']->name }}</span><span class="font-semibold">{{ format_days($available) }} / {{ format_days($row['balance']->total()) }}</span></div>
                            <div class="mt-1 h-1.5 rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-1.5 rounded-full bg-brand-500" style="width: {{ max(0, min(100, $available / $total * 100)) }}%"></div></div>
                        </div>
                    @empty
                        <x-empty :title="__('No leave balances')" icon="calendar" class="py-4" />
                    @endforelse
                </x-card>

                <x-card :title="__('Latest payslip')">
                    @if ($payslip)
                        <p class="text-sm muted">{{ $payslip->period->label() }}</p>
                        <p class="mt-1 text-2xl font-semibold">{{ money($payslip->net_salary) }}</p>
                        <div class="mt-2"><x-status :value="$payslip->payment_status" /></div>
                        <div class="mt-4 flex gap-2">
                            <a href="{{ route('my.payslips.show', $payslip) }}" class="btn btn-secondary btn-sm">{{ __('View') }}</a>
                            <a href="{{ route('my.payslips.pdf', $payslip) }}" class="btn btn-secondary btn-sm"><x-icon name="download" class="size-4" />{{ __('PDF') }}</a>
                        </div>
                    @else
                        <x-empty :title="__('No published payslips yet')" icon="banknotes" class="py-4" />
                    @endif
                </x-card>

                <x-card :title="__('My applications')">
                    <x-slot:actions><a href="{{ route('my.applications.create') }}" class="text-xs link">{{ __('New') }}</a></x-slot:actions>
                    @forelse ($applications as $application)
                        <a href="{{ route('my.applications.show', $application) }}" class="flex items-center justify-between gap-2 border-b border-slate-100 py-2 text-sm last:border-0 hover:opacity-80 dark:border-slate-800">
                            <span class="min-w-0"><span class="block truncate font-medium">{{ $application->subject }}</span><span class="text-xs muted">{{ $application->tracking_number }}</span></span>
                            <x-status :value="$application->status" />
                        </a>
                    @empty
                        <x-empty :title="__('No applications')" icon="document" class="py-4" />
                    @endforelse
                </x-card>

                <x-card :title="__('Recent notifications')">
                    @forelse ($notifications as $notification)
                        <div class="border-b border-slate-100 py-2 text-sm last:border-0 dark:border-slate-800">
                            <p class="font-medium @if (! $notification->read_at) text-brand-700 dark:text-brand-100 @endif">{{ $notification->data['title'] ?? '' }}</p>
                            <p class="text-xs muted">{{ $notification->data['message'] ?? '' }} · {{ $notification->created_at->diffForHumans() }}</p>
                        </div>
                    @empty
                        <x-empty :title="__('No notifications')" icon="bell" class="py-4" />
                    @endforelse
                </x-card>

                <x-card :title="__('Upcoming holidays')">
                    @forelse ($holidays as $holiday)
                        <div class="flex justify-between border-b border-slate-100 py-2 text-sm last:border-0 dark:border-slate-800">
                            <span>{{ $holiday->name }}</span>
                            <span class="muted">{{ format_date($holiday->start_date) }}@if ($holiday->durationDays() > 1) – {{ format_date($holiday->end_date) }}@endif</span>
                        </div>
                    @empty
                        <x-empty :title="__('No upcoming holidays')" icon="calendar" class="py-4" />
                    @endforelse
                </x-card>

                <x-card :title="__('Announcements')">
                    <x-slot:actions><a href="{{ route('notices.feed') }}" class="text-xs link">{{ __('All') }}</a></x-slot:actions>
                    @forelse ($notices as $notice)
                        <a href="{{ route('notices.feed.show', $notice) }}" class="block border-b border-slate-100 py-2 text-sm last:border-0 hover:opacity-80 dark:border-slate-800">
                            <span class="flex items-center gap-2 font-medium">{{ $notice->title }} @if ($notice->priority->value !== 'normal')<x-status :value="$notice->priority" />@endif</span>
                            <span class="text-xs muted">{{ format_date($notice->publish_at ?? $notice->created_at) }}</span>
                        </a>
                    @empty
                        <x-empty :title="__('No announcements')" icon="megaphone" class="py-4" />
                    @endforelse
                </x-card>
            </div>
        </div>
    </div>
</x-layouts.app>
