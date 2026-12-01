<x-layouts.app :title="__('My Attendance')">
    <x-page-header :title="__('My Attendance')" :subtitle="__('Your attendance history, corrections and today’s status.')">
        <x-modal :title="__('Request Attendance Correction')" :trigger="__('Request Correction')" trigger-class="btn btn-primary">
            <x-ajax-form :action="route('my.attendance.corrections.store')" class="space-y-4" :reload="true">
                <x-input name="work_date" type="date" :label="__('Work date')" :max="now()->toDateString()" required />
                <x-select name="type" :label="__('Correction type')" :options="$correctionTypes" required />
                <div class="grid grid-cols-2 gap-3">
                    <x-input name="sign_in_time" type="time" :label="__('Sign-in time')" />
                    <x-input name="sign_out_time" type="time" :label="__('Sign-out time')" />
                </div>
                <x-textarea name="reason" :label="__('Reason')" required />
                <p class="text-xs muted">{{ __('Times are in office local time. Original records are preserved; HR reviews every request.') }}</p>
                <div class="flex justify-end"><x-submit>{{ __('Submit request') }}</x-submit></div>
            </x-ajax-form>
        </x-modal>
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-5">
        <div class="lg:col-span-2 space-y-6">
            @include('self.attendance._card', ['state' => $state])

            <x-card :title="__('Recent correction requests')">
                @forelse ($corrections as $correction)
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 py-2.5 text-sm last:border-0 dark:border-slate-800">
                        <div>
                            <p class="font-medium">{{ $correction->type->label() }}</p>
                            <p class="text-xs muted">{{ format_date($correction->work_date) }} · {{ $correction->application?->tracking_number ?? __('Manual adjustment') }}</p>
                        </div>
                        <x-status :value="$correction->status" />
                    </div>
                @empty
                    <x-empty :title="__('No correction requests')" icon="clipboard" class="py-6" />
                @endforelse
            </x-card>
        </div>

        <div class="lg:col-span-3">
            <x-card :padding="false">
                <x-slot:actions>
                    <form method="GET" class="flex items-center gap-2">
                        <label for="month" class="sr-only">{{ __('Month') }}</label>
                        <input id="month" type="month" name="month" value="{{ $month->format('Y-m') }}" class="input py-1.5" onchange="this.form.submit()">
                    </form>
                </x-slot:actions>
                <x-slot:title>{{ $month->translatedFormat('F Y') }}</x-slot:title>
                <div class="grid grid-cols-2 gap-3 border-b border-slate-100 p-5 sm:grid-cols-4 dark:border-slate-800">
                    @foreach (['present' => __('Present'), 'late' => __('Late'), 'absent' => __('Absent'), 'on_leave' => __('On leave')] as $key => $label)
                        <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/60">
                            <p class="text-xs muted">{{ $label }}</p>
                            <p class="text-lg font-semibold">{{ $summary[$key] ?? 0 }}</p>
                        </div>
                    @endforeach
                </div>
                @if ($records->isEmpty())
                    <x-empty :title="__('No attendance records for this month')" icon="clock" />
                @else
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Status') }}</th><th>{{ __('In') }}</th><th>{{ __('Out') }}</th><th>{{ __('Worked') }}</th><th class="hidden sm:table-cell">{{ __('Flags') }}</th></tr></thead>
                            <tbody>
                                @foreach ($records as $record)
                                    <tr>
                                        <td class="whitespace-nowrap">{{ format_date($record->work_date) }}<span class="block text-xs muted">{{ $record->work_date->translatedFormat('l') }}</span></td>
                                        <td><x-status :value="$record->status" /></td>
                                        <td class="tabular-nums">{{ format_time($record->sign_in_at) }}</td>
                                        <td class="tabular-nums">{{ format_time($record->sign_out_at) }}</td>
                                        <td class="tabular-nums">{{ $record->worked_minutes ? format_minutes($record->worked_minutes) : '—' }}</td>
                                        <td class="hidden space-x-1 sm:table-cell">
                                            @if ($record->is_late)<x-badge color="amber">{{ __('Late :m m', ['m' => $record->late_minutes]) }}</x-badge>@endif
                                            @if ($record->is_early_departure)<x-badge color="orange">{{ __('Early') }}</x-badge>@endif
                                            @if ($record->is_corrected)<x-badge color="blue">{{ __('Corrected') }}</x-badge>@endif
                                            @if ($record->approved_overtime_minutes)<x-badge color="purple">{{ __('OT :m m', ['m' => $record->approved_overtime_minutes]) }}</x-badge>@endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="border-t border-slate-100 px-5 py-3 text-xs muted dark:border-slate-800">{{ __('Total worked this month: :t', ['t' => format_minutes($totalWorked)]) }}</p>
                @endif
            </x-card>
        </div>
    </div>
</x-layouts.app>
