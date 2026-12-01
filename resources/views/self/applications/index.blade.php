<x-layouts.app :title="__('My Applications')">
    <x-page-header :title="__('My Applications')" :subtitle="__('Track every request you have submitted.')">
        <a href="{{ route('my.applications.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />{{ __('New Application') }}</a>
    </x-page-header>

    <div x-data="ajaxTable">
        <form action="{{ route('my.applications.index') }}" method="GET" class="mb-4 flex flex-wrap gap-2" x-on:change="filter($event)" x-on:submit.prevent="filter($event)">
            <label class="sr-only" for="f-status">{{ __('Status') }}</label>
            <select id="f-status" name="status" class="input w-auto">
                <option value="">{{ __('All statuses') }}</option>
                @foreach (\App\Enums\ApplicationStatus::options() as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <label class="sr-only" for="f-type">{{ __('Type') }}</label>
            <select id="f-type" name="type" class="input w-auto">
                <option value="">{{ __('All types') }}</option>
                @foreach ($types as $id => $name)
                    <option value="{{ $id }}" @selected((int) request('type') === $id)>{{ $name }}</option>
                @endforeach
            </select>
        </form>

        <div class="card relative overflow-hidden">
            <x-table-loading />
            <div data-table>
                @fragment('table')
                    @if ($applications->isEmpty())
                        <x-empty :title="__('No applications found')" :message="__('Submit a new application to get started.')" icon="document" />
                    @else
                        <div class="table-wrap">
                            <table class="table">
                                <thead><tr><th>{{ __('Tracking #') }}</th><th>{{ __('Subject') }}</th><th class="hidden md:table-cell">{{ __('Type') }}</th><th>{{ __('Status') }}</th><th class="hidden sm:table-cell">{{ __('Submitted') }}</th></tr></thead>
                                <tbody>
                                    @foreach ($applications as $application)
                                        <tr>
                                            <td class="whitespace-nowrap"><a class="link" href="{{ route('my.applications.show', $application) }}">{{ $application->tracking_number }}</a></td>
                                            <td class="max-w-xs truncate">{{ $application->subject }}</td>
                                            <td class="hidden md:table-cell">{{ $application->type->name }}</td>
                                            <td><x-status :value="$application->status" /></td>
                                            <td class="hidden whitespace-nowrap sm:table-cell">{{ format_date($application->submitted_at) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        {{ $applications->links() }}
                    @endif
                @endfragment
            </div>
        </div>
    </div>
</x-layouts.app>
