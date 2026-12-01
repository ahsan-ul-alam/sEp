<x-layouts.app :title="__('Attendance — :name', ['name' => $employee->full_name])">
    <x-page-header :title="$employee->full_name" :subtitle="__('Attendance for :month', ['month' => $month->translatedFormat('F Y')]).' · '.$employee->employee_code" :back="route('attendance.index')">
        <form method="GET" class="flex items-center gap-2">
            <label for="month" class="sr-only">{{ __('Month') }}</label>
            <input id="month" type="month" name="month" value="{{ $month->format('Y-m') }}" class="input" onchange="this.form.submit()">
        </form>
        @can('attendance.correct')
            @if (auth()->user()->employee?->id !== $employee->id)
                <x-modal :title="__('Manual attendance adjustment')" :trigger="__('Adjust attendance')" trigger-class="btn btn-primary">
                    <x-ajax-form :action="route('attendance.adjust', $employee)" class="space-y-4" :reload="true">
                        <x-input name="work_date" type="date" :label="__('Work date')" :max="now()->toDateString()" required />
                        <x-select name="type" :label="__('Reason category')" :options="$correctionTypes" required />
                        <div class="grid grid-cols-2 gap-3">
                            <x-input name="sign_in_time" type="time" :label="__('Sign-in time')" />
                            <x-input name="sign_out_time" type="time" :label="__('Sign-out time')" />
                        </div>
                        <x-textarea name="reason" :label="__('Mandatory reason')" required />
                        <p class="text-xs muted">{{ __('The original values are kept in the correction record and the audit log.') }}</p>
                        <div class="flex justify-end"><x-submit>{{ __('Apply adjustment') }}</x-submit></div>
                    </x-ajax-form>
                </x-modal>
            @endif
        @endcan
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2" x-data="bulkSelect('{{ route('bulk.handle', 'attendances') }}')">
        <x-bulk.bar resource="attendances" />
        <x-card :padding="false">
            @if ($records->isEmpty())
                <x-empty :title="__('No records this month')" icon="clock" />
            @else
                <div class="table-wrap"><table class="table">
                    <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Date') }}</th><th>{{ __('Status') }}</th><th>{{ __('In') }}</th><th>{{ __('Out') }}</th><th>{{ __('Worked') }}</th><th class="hidden md:table-cell">{{ __('Details') }}</th></tr></thead>
                    <tbody>
                        @foreach ($records as $record)
                            <tr>
                                <td><x-bulk.check :id="$record->id" /></td>
                                <td class="whitespace-nowrap">{{ format_date($record->work_date) }}<span class="block text-xs muted">{{ $record->shift_snapshot['name'] ?? '' }}</span></td>
                                <td><x-status :value="$record->status" /></td>
                                <td class="tabular-nums">{{ format_time($record->sign_in_at) }}</td>
                                <td class="tabular-nums">{{ format_time($record->sign_out_at) }}</td>
                                <td class="tabular-nums">{{ $record->worked_minutes ? format_minutes($record->worked_minutes) : '—' }}</td>
                                <td class="hidden space-x-1 text-xs md:table-cell">
                                    @if ($record->is_late)<x-badge color="amber">{{ __('Late :m m', ['m' => $record->late_minutes]) }}</x-badge>@endif
                                    @if ($record->is_early_departure)<x-badge color="orange">{{ __('Early :m m', ['m' => $record->early_departure_minutes]) }}</x-badge>@endif
                                    @if ($record->overtime_minutes)<x-badge color="purple">{{ __('OT eligible :m m', ['m' => $record->overtime_minutes]) }}</x-badge>@endif
                                    @if ($record->approved_overtime_minutes)<x-badge color="green">{{ __('OT approved :m m', ['m' => $record->approved_overtime_minutes]) }}</x-badge>@endif
                                    @if ($record->is_corrected)<x-badge color="blue">{{ __('Corrected') }}</x-badge>@endif
                                    @if ($record->signInNetwork)<span class="muted">{{ $record->signInNetwork->name }}</span>@elseif ($record->sign_in_method)<span class="muted">{{ $record->sign_in_method->label() }}</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </x-card>
        </div>

        <x-card :title="__('Correction history')">
            @forelse ($corrections as $correction)
                <div class="border-b border-slate-100 py-2.5 text-sm last:border-0 dark:border-slate-800">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-medium">{{ format_date($correction->work_date) }} — {{ $correction->type->label() }}</span>
                        <x-status :value="$correction->status" />
                    </div>
                    <p class="text-xs muted">
                        {{ $correction->application ? $correction->application->tracking_number : __('Manual adjustment') }}
                        @if ($correction->decider) · {{ $correction->decider->name }}@endif
                    </p>
                    <p class="mt-1 text-xs">{{ \Illuminate\Support\Str::limit($correction->reason, 120) }}</p>
                    @if ($correction->original_values)
                        <p class="mt-1 text-[11px] muted">{{ __('Original') }}: {{ $correction->original_values['sign_in_at'] ? format_time(\Carbon\CarbonImmutable::parse($correction->original_values['sign_in_at'])) : '—' }} / {{ $correction->original_values['sign_out_at'] ? format_time(\Carbon\CarbonImmutable::parse($correction->original_values['sign_out_at'])) : '—' }}</p>
                    @endif
                </div>
            @empty
                <p class="text-sm muted">{{ __('No corrections.') }}</p>
            @endforelse
        </x-card>
    </div>
</x-layouts.app>
