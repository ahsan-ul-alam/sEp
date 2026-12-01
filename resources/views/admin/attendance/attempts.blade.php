<x-layouts.app :title="__('Attendance attempts')">
    <x-page-header :title="__('Attendance attempt log')" :subtitle="__('Allowed and denied sign-in/out attempts with the server-detected IP. Retained for :d days.', ['d' => setting('attendance.attempt_retention_days', 180)])" :back="route('attendance.index')">
        <form method="GET">
            <label for="result" class="sr-only">{{ __('Result') }}</label>
            <select id="result" name="result" class="input w-auto" onchange="this.form.submit()">
                <option value="">{{ __('All results') }}</option>
                <option value="allowed" @selected(request('result') === 'allowed')>{{ __('Allowed') }}</option>
                <option value="denied" @selected(request('result') === 'denied')>{{ __('Denied') }}</option>
            </select>
        </form>
    </x-page-header>
    <div class="card">
        @if ($attempts->isEmpty())
            <x-empty :title="__('No attempts recorded')" icon="shield" />
        @else
            <div class="table-wrap"><table class="table">
                <thead><tr><th>{{ __('Time') }}</th><th>{{ __('Employee') }}</th><th>{{ __('Action') }}</th><th>{{ __('Result') }}</th><th>{{ __('Reason') }}</th><th>{{ __('IP') }}</th></tr></thead>
                <tbody>
                    @foreach ($attempts as $attempt)
                        <tr>
                            <td class="whitespace-nowrap text-xs">{{ format_datetime($attempt->created_at, true) }}</td>
                            <td>{{ $attempt->employee?->full_name ?? '—' }}</td>
                            <td>{{ \Illuminate\Support\Str::headline($attempt->action) }}</td>
                            <td><x-badge :color="$attempt->result === 'allowed' ? 'green' : 'red'">{{ __(ucfirst($attempt->result)) }}</x-badge></td>
                            <td class="text-xs">{{ \Illuminate\Support\Str::headline($attempt->reason) }}</td>
                            <td class="font-mono text-xs">{{ $attempt->ip_address ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            {{ $attempts->links() }}
        @endif
    </div>
</x-layouts.app>
