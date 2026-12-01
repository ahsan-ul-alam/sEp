<x-layouts.app :title="__('Manage Notices')">
    <x-page-header :title="__('Notices & Announcements')" :subtitle="__('Publish targeted announcements. Employees are notified when a notice goes live.')">
        <a href="{{ route('notices.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />{{ __('New notice') }}</a>
    </x-page-header>
    <div x-data="bulkSelect('{{ route('bulk.handle', 'notices') }}')" x-on:table-loaded="clear()">
    <x-bulk.bar resource="notices" />
    <div class="card">
        @if ($notices->isEmpty())
            <x-empty :title="__('No notices yet')" icon="megaphone" />
        @else
            <div class="table-wrap"><table class="table">
                <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Title') }}</th><th>{{ __('Type') }}</th><th>{{ __('Audience') }}</th><th>{{ __('Status') }}</th><th class="hidden md:table-cell">{{ __('Publish / expiry') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($notices as $notice)
                        <tr>
                            <td><x-bulk.check :id="$notice->id" /></td><td><span class="font-medium">{{ $notice->title }}</span><span class="block text-xs muted">{{ $notice->creator?->name }}</span></td>
                            <td><x-status :value="$notice->type" /> @if ($notice->priority->value !== 'normal')<x-status :value="$notice->priority" />@endif</td>
                            <td class="text-xs">{{ $notice->target_all ? __('Everyone') : __(':d departments, :e employees', ['d' => $notice->departments_count, 'e' => $notice->employees_count]) }}</td>
                            <td><x-status :value="$notice->status" /></td>
                            <td class="hidden text-xs md:table-cell">{{ format_datetime($notice->publish_at) }}<span class="block muted">{{ $notice->expires_at ? format_datetime($notice->expires_at) : __('No expiry') }}</span></td>
                            <td class="text-right whitespace-nowrap">
                                <a href="{{ route('notices.edit', $notice) }}" class="btn btn-ghost btn-sm">{{ __('Edit') }}</a>
                                <x-ajax-form :action="route('notices.destroy', $notice)" method="DELETE" :confirm="__('Delete this notice?')" :danger="true" :reload="true" class="inline">
                                    <x-submit variant="ghost" class="btn-sm text-red-600">{{ __('Delete') }}</x-submit>
                                </x-ajax-form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            {{ $notices->links() }}
        @endif
    </div>
    </div>
</x-layouts.app>
