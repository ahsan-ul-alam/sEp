<x-layouts.app :title="__('Applications')">
    <x-page-header :title="__('Applications')" :subtitle="__('Review and act on employee applications. You cannot act on your own applications.')">
        <div class="flex rounded-xl border border-slate-200 p-0.5 dark:border-slate-700">
            <a href="{{ route('applications.index', ['view' => 'pending']) }}" @class(['btn btn-sm', 'btn-primary' => request('view', 'pending') === 'pending', 'btn-ghost' => request('view', 'pending') !== 'pending'])>{{ __('Open') }}</a>
            <a href="{{ route('applications.index', ['view' => 'all']) }}" @class(['btn btn-sm', 'btn-primary' => request('view') === 'all', 'btn-ghost' => request('view') !== 'all'])>{{ __('All') }}</a>
        </div>
    </x-page-header>

    <div x-data="bulkSelect('{{ route('bulk.handle', 'applications') }}')" x-on:table-loaded="clear()">
    <x-bulk.bar resource="applications" />
    <div x-data="ajaxTable">
        <form action="{{ route('applications.index') }}" method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-3" x-on:submit.prevent="filter($event)" x-on:change="filter($event)">
            <input type="hidden" name="view" value="{{ request('view', 'pending') }}">
            <div>
                <label for="search" class="sr-only">{{ __('Search') }}</label>
                <input id="search" type="search" name="search" value="{{ request('search') }}" placeholder="{{ __('Tracking #, subject or employee') }}" class="input" x-on:input="debounced($event)" x-on:change.stop>
            </div>
            <div>
                <label for="f-type" class="sr-only">{{ __('Type') }}</label>
                <select id="f-type" name="type" class="input">
                    <option value="">{{ __('All types') }}</option>
                    @foreach ($types as $id => $name)<option value="{{ $id }}" @selected((int) request('type') === $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="f-status" class="sr-only">{{ __('Status') }}</label>
                <select id="f-status" name="status" class="input">
                    <option value="">{{ __('Any status') }}</option>
                    @foreach (\App\Enums\ApplicationStatus::options() as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach
                </select>
            </div>
        </form>

        <div class="card relative overflow-hidden">
            <x-table-loading />
            <div data-table>
                @fragment('table')
                    @if ($applications->isEmpty())
                        <x-empty :title="__('No applications')" :message="__('Nothing needs your attention right now.')" icon="inbox" />
                    @else
                        <div class="table-wrap"><table class="table">
                            <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Tracking #') }}</th><th>{{ __('Employee') }}</th><th class="hidden md:table-cell">{{ __('Type') }}</th><th>{{ __('Status') }}</th><th class="hidden lg:table-cell">{{ __('Current step') }}</th><th class="hidden sm:table-cell">{{ __('Submitted') }}</th></tr></thead>
                            <tbody>
                                @foreach ($applications as $application)
                                    @php $pending = $application->pendingApproval(); @endphp
                                    <tr>
                                        <td><x-bulk.check :id="$application->id" /></td><td class="whitespace-nowrap">
                                            <a class="link" href="{{ route('applications.show', $application) }}">{{ $application->tracking_number }}</a>
                                            @if (in_array($application->id, $actionable, true))<x-badge color="amber">{{ __('Your action') }}</x-badge>@endif
                                            @if ($application->is_confidential)<x-badge color="red">{{ __('Confidential') }}</x-badge>@endif
                                        </td>
                                        <td>{{ $application->employee->full_name }}<span class="block text-xs muted">{{ $application->employee->department?->name }}</span></td>
                                        <td class="hidden md:table-cell">{{ $application->type->name }}</td>
                                        <td><x-status :value="$application->status" /></td>
                                        <td class="hidden text-xs lg:table-cell">{{ $pending?->label() ?? '—' }}</td>
                                        <td class="hidden whitespace-nowrap text-xs sm:table-cell">{{ format_datetime($application->submitted_at) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table></div>
                        {{ $applications->links() }}
                    @endif
                @endfragment
            </div>
        </div>
    </div>
    </div>
</x-layouts.app>
