<x-layouts.app :title="__('Overview')">
    <x-page-header :title="__('Overview')" :subtitle="format_date($today).' · '.__('Figures reflect the departments you can access.')" />

    <div class="mb-6 grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-4">
        <x-stat :label="__('Total employees')" :value="$stats['total']" icon="users" :hint="__(':n active', ['n' => $stats['active']])" :href="auth()->user()->can('employees.view') ? route('employees.index') : null" />
        <x-stat :label="__('Present today')" :value="$stats['present']" icon="check" tone="green" :hint="__(':n not signed in yet', ['n' => $stats['not_signed_in']])" :href="auth()->user()->can('attendance.view') ? route('attendance.index') : null" />
        <x-stat :label="__('Absent today')" :value="$stats['absent']" icon="x" tone="red" :hint="__('Recorded after cutoff')" />
        <x-stat :label="__('Late arrivals')" :value="$stats['late']" icon="clock" tone="amber" />
        <x-stat :label="__('On leave')" :value="$stats['on_leave']" icon="calendar" tone="blue" />
        <x-stat :label="__('Signed in now')" :value="$stats['signed_in']" icon="wifi" tone="purple" />
        <x-stat :label="__('Pending approvals')" :value="$stats['pending_applications']" icon="inbox" tone="amber" :href="route('applications.index')" />
        <x-stat :label="__('Pending corrections')" :value="$stats['pending_corrections']" icon="clipboard" tone="blue" />
        @if ($payroll)
            <x-stat :label="__('Monthly payroll (net)')" :value="money($payroll['monthly'])" icon="banknotes" tone="green" :hint="$payroll['latest_label']" :href="route('payroll.index')" />
            <x-stat :label="__('Unpaid salary')" :value="money($payroll['unpaid'])" icon="banknotes" tone="red" />
        @endif
    </div>

    <div class="mb-6 grid gap-6 lg:grid-cols-3">
        <x-card :title="__('Daily attendance trend')" :subtitle="__('Employees present, last 14 days')" class="lg:col-span-2">
            <x-chart.columns :labels="array_keys($trend)" :values="array_values($trend)" :caption="__('Employees present per day over the last 14 days')" />
        </x-card>
        <x-card :title="__('This month')" :subtitle="__('Attendance records by status')">
            <x-chart.bars :items="$monthOverview" :format="fn ($v) => number_format($v)" />
        </x-card>
    </div>

    <div class="mb-6 grid gap-6 lg:grid-cols-3">
        <x-card :title="__('Department-wise attendance')" :subtitle="__('% of active employees signed in today')">
            <x-chart.bars :items="$departmentAttendance" :max="100" :format="fn ($v) => $v.'%'" />
        </x-card>
        <x-card :title="__('Leave distribution')" :subtitle="__('Approved leave days this year')">
            <x-chart.bars :items="$leaveDistribution" />
        </x-card>
        @if ($payroll)
            <x-card :title="__('Monthly payroll trend')" :subtitle="__('Net payroll, last 6 periods (:c)', ['c' => setting('company.currency')])">
                <x-chart.columns :labels="array_map(fn ($l) => \Illuminate\Support\Str::limit($l, 3, ''), array_keys($payroll['trend']))" :values="array_values($payroll['trend'])" :format="fn ($v) => number_format($v)" :caption="__('Net payroll per period')" />
            </x-card>
        @else
            <x-card :title="__('Upcoming holidays')">
                @include('admin._holidays')
            </x-card>
        @endif
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card :title="__('Pending your approval')">
            @forelse ($pendingApprovals as $application)
                <a href="{{ route('applications.show', $application) }}" class="flex items-center justify-between gap-2 border-b border-slate-100 py-2 text-sm last:border-0 hover:opacity-80 dark:border-slate-800">
                    <span class="min-w-0"><span class="block truncate font-medium">{{ $application->employee->full_name }}</span><span class="text-xs muted">{{ $application->type->name }} · {{ $application->tracking_number }}</span></span>
                    <x-status :value="$application->status" />
                </a>
            @empty
                <x-empty :title="__('Nothing waiting for you')" icon="check" class="py-6" />
            @endforelse
        </x-card>

        <x-card :title="__('Today’s attendance feed')">
            @forelse ($feed as $record)
                <div class="flex items-center justify-between border-b border-slate-100 py-2 text-sm last:border-0 dark:border-slate-800">
                    <span>{{ $record->employee->full_name }}</span>
                    <span class="text-xs muted">{{ format_time($record->sign_in_at) }}@if ($record->sign_out_at) – {{ format_time($record->sign_out_at) }}@endif @if ($record->is_late)<x-badge color="amber">{{ __('Late') }}</x-badge>@endif</span>
                </div>
            @empty
                <x-empty :title="__('No sign-ins yet today')" icon="clock" class="py-6" />
            @endforelse
        </x-card>

        <x-card :title="__('Recent applications')">
            @forelse ($recentApplications as $application)
                <div class="flex items-center justify-between gap-2 border-b border-slate-100 py-2 text-sm last:border-0 dark:border-slate-800">
                    <span class="min-w-0"><span class="block truncate">{{ $application->subject }}</span><span class="text-xs muted">{{ $application->employee->full_name }}</span></span>
                    <x-status :value="$application->status" />
                </div>
            @empty
                <x-empty :title="__('No open applications')" icon="inbox" class="py-6" />
            @endforelse
        </x-card>

        @if ($payroll)
            <x-card :title="__('Upcoming holidays')">@include('admin._holidays')</x-card>
        @endif

        <x-card :title="__('Recent employees')">
            @forelse ($recentEmployees as $employee)
                <div class="flex items-center justify-between border-b border-slate-100 py-2 text-sm last:border-0 dark:border-slate-800">
                    <span>{{ $employee->full_name }}<span class="block text-xs muted">{{ $employee->department?->name }}</span></span>
                    <span class="text-xs muted">{{ format_date($employee->joining_date) }}</span>
                </div>
            @empty
                <x-empty :title="__('No employees yet')" icon="users" class="py-6" />
            @endforelse
        </x-card>

        @can('audit.view')
            <x-card :title="__('Recent administrative activity')">
                @forelse ($activities as $log)
                    <div class="border-b border-slate-100 py-2 text-xs last:border-0 dark:border-slate-800">
                        <p class="font-mono">{{ $log->action }}</p>
                        <p class="muted">{{ $log->user?->name ?? __('System') }} · {{ $log->created_at->diffForHumans() }}</p>
                    </div>
                @empty
                    <x-empty :title="__('No activity')" icon="shield" class="py-6" />
                @endforelse
            </x-card>
        @endcan
    </div>
</x-layouts.app>
