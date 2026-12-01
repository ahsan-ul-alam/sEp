<x-layouts.app :title="__('Application Types')">
    <x-page-header :title="__('Application Types')" :subtitle="__('Configure approval flows and structured fields for employee requests.')">
        <a href="{{ route('application-types.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />{{ __('New type') }}</a>
    </x-page-header>
    <div x-data="bulkSelect('{{ route('bulk.handle', 'application-types') }}')" x-on:table-loaded="clear()">
    <x-bulk.bar resource="application-types" />
    <div class="card">
        <div class="table-wrap"><table class="table">
            <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Type') }}</th><th>{{ __('Approval flow') }}</th><th>{{ __('Fields') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($types as $type)
                    <tr>
                        <td><x-bulk.check :id="$type->id" /></td><td>
                            <span class="font-medium">{{ $type->name }}</span>
                            <span class="mt-0.5 flex flex-wrap gap-1">
                                @if ($type->is_system)<x-badge color="blue">{{ __('System') }}</x-badge>@endif
                                @if ($type->is_confidential)<x-badge color="red">{{ __('Confidential') }}</x-badge>@endif
                                @if ($type->requires_attachment)<x-badge>{{ __('Attachment required') }}</x-badge>@endif
                            </span>
                        </td>
                        <td class="text-xs">{{ collect($type->approvalFlow())->pluck('label')->implode(' → ') }}</td>
                        <td>{{ $type->fields_count }}</td>
                        <td>@if ($type->is_active)<x-badge color="green">{{ __('Active') }}</x-badge>@else<x-badge>{{ __('Inactive') }}</x-badge>@endif</td>
                        <td class="text-right"><a href="{{ route('application-types.edit', $type) }}" class="btn btn-ghost btn-sm">{{ __('Configure') }}</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    </div>
    </div>
</x-layouts.app>
