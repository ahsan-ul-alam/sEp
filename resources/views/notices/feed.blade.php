<x-layouts.app :title="__('Notices')">
    <x-page-header :title="__('Notices & Announcements')" :subtitle="__('Company announcements that apply to you.')" />

    <div class="space-y-4">
        @forelse ($notices as $notice)
            <a href="{{ route('notices.feed.show', $notice) }}" class="card card-body block transition hover:border-brand-200 dark:hover:border-brand-500/30">
                <div class="flex flex-wrap items-center gap-2">
                    <x-status :value="$notice->type" />
                    @if ($notice->priority->value !== 'normal')<x-status :value="$notice->priority" />@endif
                    <span class="text-xs muted">{{ format_datetime($notice->publish_at ?? $notice->created_at) }}</span>
                </div>
                <h2 class="mt-2 text-base font-semibold text-slate-900 dark:text-white">{{ $notice->title }}</h2>
                <p class="mt-1 line-clamp-2 text-sm muted">{{ $notice->body }}</p>
            </a>
        @empty
            <div class="card"><x-empty :title="__('No notices right now')" icon="megaphone" /></div>
        @endforelse
        @if ($notices->hasPages())<div class="card">{{ $notices->links() }}</div>@endif
    </div>
</x-layouts.app>
