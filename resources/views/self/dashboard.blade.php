<x-layouts.app :title="__('Dashboard')">
    <div class="mb-7 flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-4">
            @if ($employee->photo_path)
                <img src="{{ route('employees.photo', $employee) }}" alt="" class="hex size-16 object-cover">
            @else
                <span class="hex grid size-16 place-items-center bg-brand-400 font-display text-xl font-extrabold text-ink-950">{{ $employee->initials() }}</span>
            @endif
            <div class="min-w-0">
                <p class="eyebrow">{{ $greeting }}</p>
                <h1 class="truncate font-display text-[1.75rem] leading-tight font-extrabold tracking-tight text-ink-900 sm:text-[2rem] dark:text-white">{{ \Illuminate\Support\Str::before($employee->full_name, ' ') ?: $employee->full_name }} <span class="inline-block origin-bottom-right animate-[wave_2.2s_ease-in-out_1]">👋</span></h1>
                <p class="truncate text-sm muted">{{ $employee->designation?->name }} @if ($employee->department) · {{ $employee->department->name }} @endif · <span class="font-mono text-xs">{{ $employee->employee_code }}</span></p>
            </div>
        </div>
        <div class="no-print flex flex-wrap gap-2">
            <a href="{{ route('my.leave.index') }}" class="btn btn-secondary"><x-icon name="calendar" class="size-4" />{{ __('Apply leave') }}</a>
            <a href="{{ route('my.applications.create') }}" class="btn btn-dark"><x-icon name="plus" class="size-4" />{{ __('New request') }}</a>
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
                            <div class="mt-1 h-1.5 rounded-full bg-ink-100 dark:bg-ink-800"><div class="h-1.5 rounded-full bg-brand-500" style="width: {{ max(0, min(100, $available / $total * 100)) }}%"></div></div>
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
                        <a href="{{ route('my.applications.show', $application) }}" class="flex items-center justify-between gap-2 border-b border-ink-100 py-2 text-sm last:border-0 hover:opacity-80 dark:border-ink-800">
                            <span class="min-w-0"><span class="block truncate font-medium">{{ $application->subject }}</span><span class="text-xs muted">{{ $application->tracking_number }}</span></span>
                            <x-status :value="$application->status" />
                        </a>
                    @empty
                        <x-empty :title="__('No applications')" icon="document" class="py-4" />
                    @endforelse
                </x-card>

                <x-card :title="__('Recent notifications')">
                    @forelse ($notifications as $notification)
                        <div class="border-b border-ink-100 py-2 text-sm last:border-0 dark:border-ink-800">
                            <p class="font-medium @if (! $notification->read_at) text-brand-700 dark:text-brand-300 @endif">{{ $notification->data['title'] ?? '' }}</p>
                            <p class="text-xs muted">{{ $notification->data['message'] ?? '' }} · {{ $notification->created_at->diffForHumans() }}</p>
                        </div>
                    @empty
                        <x-empty :title="__('No notifications')" icon="bell" class="py-4" />
                    @endforelse
                </x-card>

                <x-card :title="__('Upcoming holidays')">
                    @forelse ($holidays as $holiday)
                        <div class="flex justify-between border-b border-ink-100 py-2 text-sm last:border-0 dark:border-ink-800">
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
                        <a href="{{ route('notices.feed.show', $notice) }}" class="block border-b border-ink-100 py-2 text-sm last:border-0 hover:opacity-80 dark:border-ink-800">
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
