<x-layouts.app :title="__('Notifications')">
    <x-page-header :title="__('Notifications')" :subtitle="__('Your notification history.')">
        <a href="{{ route('notifications.index', ['filter' => request('filter') === 'unread' ? null : 'unread']) }}" class="btn btn-secondary">{{ request('filter') === 'unread' ? __('Show all') : __('Unread only') }}</a>
        <x-ajax-form :action="route('notifications.read-all')" :reload="true">
            <x-submit variant="primary">{{ __('Mark all as read') }}</x-submit>
        </x-ajax-form>
    </x-page-header>

    <div x-data="bulkSelect('{{ route('notifications.bulk') }}')">
        <x-bulk.bar resource="notifications" :actions="[
            'mark_read' => ['label' => __('Mark as read'), 'danger' => false, 'confirm' => null, 'inputs' => []],
            'delete' => ['label' => __('Delete'), 'danger' => true, 'confirm' => __('Delete the selected notifications?'), 'inputs' => []],
        ]" />

        <div class="card">
            @if ($notifications->isNotEmpty())
                <label class="flex items-center gap-3 border-b border-slate-100 px-5 py-2.5 text-xs font-semibold muted uppercase dark:border-slate-800">
                    <x-bulk.all /> {{ __('Select all on this page') }}
                </label>
            @endif
            @forelse ($notifications as $notification)
                <div class="flex items-start gap-3 border-b border-slate-100 px-5 py-4 last:border-0 dark:border-slate-800">
                    <span class="mt-0.5"><x-bulk.check :id="$notification->id" :label="$notification->data['title'] ?? ''" /></span>
                    <span @class(['mt-1.5 size-2 shrink-0 rounded-full', 'bg-brand-500' => ! $notification->read_at, 'bg-slate-200 dark:bg-slate-700' => $notification->read_at])></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium">{{ $notification->data['title'] ?? '' }}</p>
                        <p class="text-sm muted">{{ $notification->data['message'] ?? '' }}</p>
                        <p class="mt-1 text-xs text-slate-400">{{ format_datetime($notification->created_at) }}</p>
                    </div>
                    <div class="flex shrink-0 gap-2">
                        @if (! empty($notification->data['url']))
                            <a href="{{ $notification->data['url'] }}" class="btn btn-ghost btn-sm">{{ __('Open') }}</a>
                        @endif
                        @unless ($notification->read_at)
                            <x-ajax-form :action="route('notifications.read', $notification->id)" :reload="true">
                                <x-submit variant="ghost" class="btn-sm">{{ __('Mark read') }}</x-submit>
                            </x-ajax-form>
                        @endunless
                    </div>
                </div>
            @empty
                <x-empty :title="__('No notifications')" icon="bell" />
            @endforelse
            {{ $notifications->links() }}
        </div>
    </div>
</x-layouts.app>
