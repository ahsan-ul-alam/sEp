<x-layouts.app :title="__('Designations')">
    @php
        $form = function ($designation, $action, $method) use ($departments) {
            return view('admin.designations._form', compact('designation', 'action', 'method', 'departments'));
        };
    @endphp
    <x-page-header :title="__('Designations')">
        <x-modal :title="__('New designation')" :trigger="__('Add Designation')" trigger-class="btn btn-primary">
            {{ $form(new \App\Models\Designation(['is_active' => true]), route('designations.store'), 'POST') }}
        </x-modal>
    </x-page-header>

    <div x-data="bulkSelect('{{ route('bulk.handle', 'designations') }}')" x-on:table-loaded="clear()">
    <x-bulk.bar resource="designations" />
    <div class="card">
        @if ($designations->isEmpty())
            <x-empty :title="__('No designations yet')" icon="briefcase" />
        @else
            <div class="table-wrap"><table class="table">
                <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Designation') }}</th><th>{{ __('Department') }}</th><th>{{ __('Grade') }}</th><th>{{ __('Employees') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($designations as $designation)
                        <tr>
                            <td><x-bulk.check :id="$designation->id" /></td><td class="font-medium">{{ $designation->name }} @unless ($designation->is_active)<x-badge>{{ __('Inactive') }}</x-badge>@endunless</td>
                            <td>{{ $designation->department?->name ?? __('Any') }}</td>
                            <td>{{ $designation->grade ?? '—' }}</td>
                            <td>{{ $designation->employees_count }}</td>
                            <td class="text-right whitespace-nowrap">
                                <x-modal :title="__('Edit designation')" :trigger="__('Edit')" trigger-class="btn btn-ghost btn-sm" class="inline-block text-left">
                                    {{ $form($designation, route('designations.update', $designation), 'PUT') }}
                                </x-modal>
                                @if ($designation->employees_count === 0 || auth()->user()->isSuperAdmin())
                                    <x-ajax-form :action="route('designations.destroy', $designation)" method="DELETE" :confirm="__('Delete this designation?')" :danger="true" :reload="true" class="inline">
                                        <x-submit variant="ghost" class="btn-sm text-red-600">{{ __('Delete') }}</x-submit>
                                    </x-ajax-form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </div>
    </div>
</x-layouts.app>
