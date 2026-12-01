<x-layouts.app :title="__('Audit Logs')">
    <x-page-header :title="__('Audit Logs')" :subtitle="__('Immutable record of sensitive actions. Passwords and secrets are never logged.')" />
    <div x-data="ajaxTable">
        <form action="{{ route('audit.index') }}" method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-4" x-on:submit.prevent="filter($event)" x-on:change="filter($event)">
            <input type="search" name="action" value="{{ request('action') }}" placeholder="{{ __('Action (e.g. payroll)') }}" class="input" aria-label="{{ __('Action') }}" x-on:input="debounced($event)" x-on:change.stop>
            <select name="user" class="input" aria-label="{{ __('User') }}">
                <option value="">{{ __('All users') }}</option>
                @foreach ($users as $id => $name)<option value="{{ $id }}" @selected((int) request('user') === $id)>{{ $name }}</option>@endforeach
            </select>
            <input type="date" name="from" value="{{ request('from') }}" class="input" aria-label="{{ __('From') }}">
            <input type="date" name="to" value="{{ request('to') }}" class="input" aria-label="{{ __('To') }}">
        </form>
        <div class="card relative overflow-hidden">
            <x-table-loading />
            <div data-table>
                @fragment('table')
                    @if ($logs->isEmpty())
                        <x-empty :title="__('No audit entries')" icon="shield" />
                    @else
                        <div class="table-wrap"><table class="table">
                            <thead><tr><th>{{ __('Time') }}</th><th>{{ __('User') }}</th><th>{{ __('Action') }}</th><th>{{ __('Resource') }}</th><th>{{ __('Changes') }}</th><th class="hidden lg:table-cell">{{ __('IP') }}</th></tr></thead>
                            <tbody>
                                @foreach ($logs as $log)
                                    <tr class="align-top">
                                        <td class="whitespace-nowrap text-xs">{{ format_datetime($log->created_at, true) }}</td>
                                        <td class="text-xs">{{ $log->user?->name ?? __('System') }}</td>
                                        <td class="font-mono text-xs">{{ $log->action }}</td>
                                        <td class="text-xs">{{ $log->resourceName() }} @if ($log->auditable_id)#{{ $log->auditable_id }}@endif</td>
                                        <td class="max-w-md text-xs" x-data="{ open: false }">
                                            @if ($log->old_values || $log->new_values)
                                                <button type="button" class="link" x-on:click="open = !open">{{ __('Details') }}</button>
                                                <div x-show="open" x-cloak class="mt-1 space-y-0.5 break-all">
                                                    @foreach (array_unique(array_merge(array_keys($log->old_values ?? []), array_keys($log->new_values ?? []))) as $key)
                                                        <p><span class="muted">{{ $key }}:</span> {{ is_scalar($log->old_values[$key] ?? null) ? ($log->old_values[$key] ?? '∅') : json_encode($log->old_values[$key] ?? null) }} → <strong>{{ is_scalar($log->new_values[$key] ?? null) ? ($log->new_values[$key] ?? '∅') : json_encode($log->new_values[$key] ?? null) }}</strong></p>
                                                    @endforeach
                                                </div>
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="hidden font-mono text-xs lg:table-cell">{{ $log->ip_address ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table></div>
                        {{ $logs->links() }}
                    @endif
                @endfragment
            </div>
        </div>
    </div>
</x-layouts.app>
