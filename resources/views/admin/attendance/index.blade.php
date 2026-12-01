<x-layouts.app :title="__('Attendance')">
    <x-page-header :title="__('Attendance')" :subtitle="__('Daily attendance for :date', ['date' => format_date($date)])">
        <a href="{{ route('attendance.exceptions') }}" class="btn btn-secondary">{{ __('Remote / field exceptions') }}</a>
        <a href="{{ route('attendance.attempts') }}" class="btn btn-secondary">{{ __('Attempt log') }}</a>
    </x-page-header>

    <div class="mb-6 grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
        <x-stat :label="__('Present')" :value="($counts['present'] ?? 0) + ($counts['late'] ?? 0)" icon="check" tone="green" />
        <x-stat :label="__('Late')" :value="$counts['late'] ?? 0" icon="clock" tone="amber" />
        <x-stat :label="__('Absent')" :value="$counts['absent'] ?? 0" icon="x" tone="red" />
        <x-stat :label="__('On leave')" :value="$counts['on_leave'] ?? 0" icon="calendar" tone="blue" />
        <x-stat :label="__('Signed in now')" :value="$signedIn" icon="wifi" tone="purple" />
        <x-stat :label="__('Incomplete')" :value="$counts['incomplete'] ?? 0" icon="clipboard" tone="amber" />
    </div>

    <div x-data="ajaxTable">
        <form action="{{ route('attendance.index') }}" method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5" x-on:submit.prevent="filter($event)" x-on:change="filter($event)">
            <div>
                <label for="date" class="sr-only">{{ __('Date') }}</label>
                <input id="date" type="date" name="date" value="{{ $date->toDateString() }}" class="input">
            </div>
            <div>
                <label for="search" class="sr-only">{{ __('Search') }}</label>
                <input id="search" type="search" name="search" value="{{ request('search') }}" placeholder="{{ __('Search employee') }}" class="input" x-on:input="debounced($event)" x-on:change.stop>
            </div>
            @foreach (['department' => [$departments, __('All departments')], 'office' => [$offices, __('All offices')], 'status' => [$statuses, __('All statuses')]] as $key => [$options, $placeholder])
                <div>
                    <label for="f-{{ $key }}" class="sr-only">{{ $placeholder }}</label>
                    <select id="f-{{ $key }}" name="{{ $key }}" class="input">
                        <option value="">{{ $placeholder }}</option>
                        @foreach ($options as $value => $label)
                            <option value="{{ $value }}" @selected((string) request($key) === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
        </form>

        <div class="card relative overflow-hidden">
            <x-table-loading />
            <div data-table>
                @fragment('table')
                    @if ($employees->isEmpty())
                        <x-empty :title="__('No employees match the filters')" icon="users" />
                    @else
                        <div class="table-wrap"><table class="table">
                            <thead><tr><th>{{ __('Employee') }}</th><th>{{ __('Status') }}</th><th>{{ __('In') }}</th><th>{{ __('Out') }}</th><th>{{ __('Worked') }}</th><th class="hidden lg:table-cell">{{ __('Network') }}</th></tr></thead>
                            <tbody>
                                @foreach ($employees as $employee)
                                    @php $record = $employee->attendances->first(); @endphp
                                    <tr>
                                        <td><a class="link" href="{{ route('attendance.employee', $employee) }}">{{ $employee->full_name }}</a><span class="block text-xs muted">{{ $employee->employee_code }} · {{ $employee->department?->name }}</span></td>
                                        <td>
                                            @if ($record)
                                                <x-status :value="$record->status" />
                                                @if ($record->is_late)<x-badge color="amber">{{ $record->late_minutes }}m</x-badge>@endif
                                                @if ($record->is_corrected)<x-badge color="blue">{{ __('Corrected') }}</x-badge>@endif
                                            @else
                                                <x-badge>{{ __('Not recorded') }}</x-badge>
                                            @endif
                                        </td>
                                        <td class="tabular-nums">{{ format_time($record?->sign_in_at) }}</td>
                                        <td class="tabular-nums">{{ format_time($record?->sign_out_at) }}</td>
                                        <td class="tabular-nums">{{ $record?->worked_minutes ? format_minutes($record->worked_minutes) : '—' }}</td>
                                        <td class="hidden text-xs lg:table-cell">{{ $record?->sign_in_method?->label() ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table></div>
                        {{ $employees->links() }}
                    @endif
                @endfragment
            </div>
        </div>
    </div>
</x-layouts.app>
