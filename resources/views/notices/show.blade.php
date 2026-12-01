<x-layouts.app :title="$notice->title">
    <x-page-header :title="$notice->title" :back="route('notices.feed')" />
    <x-card class="max-w-3xl">
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <x-status :value="$notice->type" />
            <x-status :value="$notice->priority" />
            <span class="text-xs muted">{{ format_datetime($notice->publish_at ?? $notice->created_at) }}</span>
            @if ($notice->expires_at)<span class="text-xs muted">· {{ __('Expires :d', ['d' => format_datetime($notice->expires_at)]) }}</span>@endif
        </div>
        <div class="text-sm leading-relaxed whitespace-pre-line">{{ $notice->body }}</div>
        @if ($notice->attachment_path)
            <a href="{{ route('notices.feed.attachment', $notice) }}" class="btn btn-secondary mt-6"><x-icon name="download" class="size-4" />{{ $notice->attachment_name }}</a>
        @endif
    </x-card>
</x-layouts.app>
