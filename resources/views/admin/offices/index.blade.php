<x-layouts.app :title="__('Offices & Networks')">
    <x-page-header :title="__('Offices & Networks')" :subtitle="__('Attendance is only accepted from the authorized public networks of each employee’s office.')">
        @can('offices.manage')
            <x-modal :title="__('New office / branch')" :trigger="__('Add Office')" trigger-class="btn btn-primary">
                @include('admin.offices._form', ['office' => new \App\Models\Office(['is_active' => true]), 'action' => route('offices.store'), 'method' => 'POST'])
            </x-modal>
        @endcan
    </x-page-header>

    <div x-data="bulkSelect('{{ route('bulk.handle', 'offices') }}')">
    <x-bulk.bar resource="offices" />
    @can('offices.manage')
        @if ($offices->isNotEmpty())
            <label class="mb-3 flex items-center gap-2 text-xs font-semibold muted uppercase"><x-bulk.all /> {{ __('Select all') }}</label>
        @endif
    @endcan
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($offices as $office)
            <div class="relative">
            @can('offices.manage')
                <span class="absolute right-4 bottom-4 z-[1]"><x-bulk.check :id="$office->id" :label="$office->name" /></span>
            @endcan
            <a href="{{ route('offices.show', $office) }}" class="card card-body block h-full transition hover:border-brand-200 dark:hover:border-brand-500/30">
                <div class="flex items-start justify-between">
                    <div>
                        <p class="font-semibold">{{ $office->name }}</p>
                        <p class="text-xs muted">{{ $office->code }}</p>
                    </div>
                    @if ($office->is_active)<x-badge color="green">{{ __('Active') }}</x-badge>@else<x-badge>{{ __('Inactive') }}</x-badge>@endif
                </div>
                <div class="mt-4 flex gap-4 text-sm">
                    <span>{{ trans_choice(':count employee|:count employees', $office->employees_count) }}</span>
                    <span @class(['font-medium', 'text-red-600' => $office->active_networks_count === 0])>{{ trans_choice(':count active network|:count active networks', $office->active_networks_count) }}</span>
                </div>
                @if ($office->active_networks_count === 0)
                    <p class="mt-2 text-xs text-red-600">{{ __('Attendance is blocked until a network is configured.') }}</p>
                @endif
            </a>
            </div>
        @empty
            <div class="card md:col-span-2 xl:col-span-3"><x-empty :title="__('No offices yet')" :message="__('Create an office, then add its authorized public IP addresses.')" icon="building" /></div>
        @endforelse
    </div>
    </div>
</x-layouts.app>
