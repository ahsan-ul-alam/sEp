<x-layouts.app :title="__('Holidays')">
    @php
        $form = fn ($holiday, $action, $method) => view('admin.holidays._form', ['holiday' => $holiday, 'action' => $action, 'method' => $method, 'offices' => $offices, 'types' => $types]);
    @endphp
    <x-page-header :title="__('Holiday Calendar')" :subtitle="__('Holidays are excluded from working days, leave calculations and absence reconciliation.')">
        <form method="GET" class="flex items-center gap-2">
            <label for="year" class="sr-only">{{ __('Year') }}</label>
            <select id="year" name="year" class="input w-auto" onchange="this.form.submit()">
                @for ($y = now()->year + 1; $y >= now()->year - 3; $y--)
                    <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
                @endfor
            </select>
        </form>
        <x-modal :title="__('New holiday')" :trigger="__('Add Holiday')" trigger-class="btn btn-primary">
            {{ $form(new \App\Models\Holiday, route('holidays.store'), 'POST') }}
        </x-modal>
    </x-page-header>

    <div x-data="bulkSelect('{{ route('bulk.handle', 'holidays') }}')" x-on:table-loaded="clear()">
    <x-bulk.bar resource="holidays" />
    <div class="card">
        @if ($holidays->isEmpty())
            <x-empty :title="__('No holidays for :year', ['year' => $year])" icon="calendar" />
        @else
            <div class="table-wrap"><table class="table">
                <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Holiday') }}</th><th>{{ __('Dates') }}</th><th>{{ __('Type') }}</th><th>{{ __('Applies to') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($holidays as $holiday)
                        <tr>
                            <td><x-bulk.check :id="$holiday->id" /></td><td><span class="font-medium">{{ $holiday->name }}</span>@if ($holiday->description)<span class="block text-xs muted">{{ $holiday->description }}</span>@endif</td>
                            <td class="whitespace-nowrap">{{ format_date($holiday->start_date) }}@if ($holiday->durationDays() > 1) – {{ format_date($holiday->end_date) }} <span class="text-xs muted">({{ $holiday->durationDays() }}d)</span>@endif</td>
                            <td><x-status :value="$holiday->type" /></td>
                            <td>{{ $holiday->office?->name ?? __('All offices') }}</td>
                            <td class="text-right whitespace-nowrap">
                                <x-modal :title="__('Edit holiday')" :trigger="__('Edit')" trigger-class="btn btn-ghost btn-sm" class="inline-block text-left">
                                    {{ $form($holiday, route('holidays.update', $holiday), 'PUT') }}
                                </x-modal>
                                <x-ajax-form :action="route('holidays.destroy', $holiday)" method="DELETE" :confirm="__('Remove this holiday?')" :danger="true" :reload="true" class="inline">
                                    <x-submit variant="ghost" class="btn-sm text-red-600">{{ __('Delete') }}</x-submit>
                                </x-ajax-form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </div>
    </div>
</x-layouts.app>
