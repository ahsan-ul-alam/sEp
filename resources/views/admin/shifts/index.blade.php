<x-layouts.app :title="__('Shifts')">
    <x-page-header :title="__('Shifts & Schedules')" :subtitle="__('Resolution order: temporary employee assignment → employee assignment → department assignment → default shift.')">
        <x-modal :title="__('New shift')" :trigger="__('Add Shift')" trigger-class="btn btn-primary" max-width="max-w-2xl">
            @include('admin.shifts._form', ['shift' => new \App\Models\Shift(['grace_minutes' => 15, 'expected_minutes' => 540, 'break_minutes' => 60, 'min_work_minutes' => 420, 'half_day_minutes' => 240, 'overtime_threshold_minutes' => 30, 'weekly_off_days' => setting('office.weekly_holidays', [5, 6]), 'is_active' => true, 'start_time' => setting('office.opening_time'), 'end_time' => setting('office.closing_time')]), 'action' => route('shifts.store'), 'method' => 'POST'])
        </x-modal>
    </x-page-header>

    <div x-data="bulkSelect('{{ route('bulk.handle', 'shifts') }}')">
    <x-bulk.bar resource="shifts" />
    @if ($shifts->isNotEmpty())
        <label class="mb-3 flex items-center gap-2 text-xs font-semibold muted uppercase"><x-bulk.all /> {{ __('Select all') }}</label>
    @endif
    <div class="mb-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($shifts as $shift)
            <div class="card card-body">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex items-start gap-3">
                    <span class="pt-1"><x-bulk.check :id="$shift->id" :label="$shift->name" /></span>
                    <div>
                        <p class="font-semibold">{{ $shift->name }}</p>
                        <p class="text-sm tabular-nums">{{ $shift->start_time }} – {{ $shift->end_time }} @if ($shift->is_overnight)<x-badge color="purple">{{ __('Overnight') }}</x-badge>@endif</p>
                    </div>
                    </div>
                    <div class="flex flex-col items-end gap-1">
                        @if ($shift->is_default)<x-badge color="blue">{{ __('Default') }}</x-badge>@endif
                        @unless ($shift->is_active)<x-badge>{{ __('Inactive') }}</x-badge>@endunless
                    </div>
                </div>
                <dl class="mt-3 grid grid-cols-2 gap-1 text-xs">
                    <dt class="muted">{{ __('Grace') }}</dt><dd>{{ $shift->grace_minutes }} {{ __('min') }}</dd>
                    <dt class="muted">{{ __('Expected') }}</dt><dd>{{ format_minutes($shift->expected_minutes) }}</dd>
                    <dt class="muted">{{ __('Break') }}</dt><dd>{{ $shift->break_minutes }} {{ __('min') }}</dd>
                    <dt class="muted">{{ __('Full day min.') }}</dt><dd>{{ format_minutes($shift->min_work_minutes) }}</dd>
                    <dt class="muted">{{ __('Half-day min.') }}</dt><dd>{{ format_minutes($shift->half_day_minutes) }}</dd>
                    <dt class="muted">{{ __('OT after') }}</dt><dd>+{{ $shift->overtime_threshold_minutes }} {{ __('min') }}</dd>
                    <dt class="muted">{{ __('Weekly off') }}</dt><dd>{{ $shift->weeklyOffLabel() }}</dd>
                </dl>
                <div class="mt-4">
                    <x-modal :title="__('Edit shift')" :trigger="__('Edit')" trigger-class="btn btn-secondary btn-sm" max-width="max-w-2xl">
                        @include('admin.shifts._form', ['action' => route('shifts.update', $shift), 'method' => 'PUT'])
                    </x-modal>
                </div>
            </div>
        @empty
            <div class="card md:col-span-3"><x-empty :title="__('No shifts')" icon="clock" /></div>
        @endforelse
    </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card :title="__('Department shift assignments')" :padding="false" class="lg:col-span-2">
            @if ($assignments->isEmpty())
                <x-empty :title="__('No active department assignments')" :message="__('Departments use the default shift.')" icon="building" />
            @else
                <div class="table-wrap"><table class="table">
                    <thead><tr><th>{{ __('Department') }}</th><th>{{ __('Shift') }}</th><th>{{ __('Period') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($assignments as $assignment)
                            <tr>
                                <td>{{ $assignment->department->name }}</td>
                                <td>{{ $assignment->shift->name }} @if ($assignment->is_temporary)<x-badge color="amber">{{ __('Temporary') }}</x-badge>@endif</td>
                                <td class="text-xs">{{ format_date($assignment->effective_from) }} – {{ $assignment->effective_to ? format_date($assignment->effective_to) : __('ongoing') }}</td>
                                <td class="text-right">
                                    <x-ajax-form :action="route('shifts.assignments.end', $assignment)" method="DELETE" :confirm="__('End this assignment as of yesterday? History is kept.')" :reload="true">
                                        <x-submit variant="ghost" class="btn-sm">{{ __('End') }}</x-submit>
                                    </x-ajax-form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </x-card>
        <x-card :title="__('Assign shift to department')">
            <x-ajax-form :action="route('shifts.assign')" class="space-y-4" :reload="true">
                <x-select name="department_id" :label="__('Department')" :options="$departments" required />
                <x-select name="shift_id" :label="__('Shift')" :options="$shifts->where('is_active', true)->pluck('name', 'id')" required />
                <x-input name="effective_from" type="date" :label="__('Effective from')" :value="now()->toDateString()" required />
                <x-input name="effective_to" type="date" :label="__('Until (optional)')" />
                <x-checkbox name="is_temporary" :label="__('Temporary assignment')" />
                <x-input name="reason" :label="__('Reason')" />
                <div class="flex justify-end"><x-submit>{{ __('Assign') }}</x-submit></div>
            </x-ajax-form>
        </x-card>
    </div>
</x-layouts.app>
