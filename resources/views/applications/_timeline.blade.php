{{-- Approval stages + status history + comments for $application --}}
<x-card :title="__('Approval stages')">
    <ol class="space-y-3">
        @foreach ($application->approvals->where('cycle', $application->cycle) as $approval)
            <li class="flex items-start gap-3 text-sm">
                <span @class([
                    'mt-0.5 grid size-6 shrink-0 place-items-center rounded-full text-xs font-bold',
                    'bg-emerald-100 text-emerald-700' => $approval->status->value === 'approved',
                    'bg-red-100 text-red-700' => $approval->status->value === 'rejected',
                    'bg-orange-100 text-orange-700' => $approval->status->value === 'returned',
                    'bg-slate-100 text-slate-500' => in_array($approval->status->value, ['skipped', 'superseded']),
                    'bg-amber-100 text-amber-700' => $approval->status->value === 'pending',
                ])>{{ $approval->step }}</span>
                <div class="min-w-0">
                    <p class="font-medium">{{ $approval->label() }} <span class="text-xs font-normal muted">— {{ $approval->status->label() }}</span></p>
                    @if ($approval->actor)
                        <p class="text-xs muted">{{ $approval->actor->name }} · {{ format_datetime($approval->acted_at) }}</p>
                    @endif
                    @if ($approval->remarks)
                        <p class="mt-1 text-xs">{{ $approval->remarks }}</p>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
    @if ($application->cycle > 1)
        <p class="mt-3 text-xs muted">{{ __('Approval cycle :n (resubmitted).', ['n' => $application->cycle]) }}</p>
    @endif
</x-card>

<x-card :title="__('Timeline')">
    <ol class="relative space-y-4 border-l border-slate-200 pl-5 dark:border-slate-700">
        @foreach ($application->statusHistories as $history)
            <li class="relative text-sm">
                <span class="absolute top-1 -left-[25px] size-2.5 rounded-full bg-brand-500 ring-4 ring-white dark:ring-slate-900"></span>
                <p class="font-medium">{{ \Illuminate\Support\Str::headline($history->event) }} → {{ $history->to_status->label() }}</p>
                <p class="text-xs muted">{{ $history->user?->name ?? __('System') }} · {{ format_datetime($history->created_at) }}</p>
                @if ($history->remarks)<p class="mt-1 text-xs">{{ $history->remarks }}</p>@endif
            </li>
        @endforeach
    </ol>
</x-card>

<x-card :title="__('Comments')">
    @forelse ($application->comments as $comment)
        <div class="border-b border-slate-100 py-3 text-sm first:pt-0 last:border-0 dark:border-slate-800">
            <p class="text-xs muted"><span class="font-medium text-slate-700 dark:text-slate-200">{{ $comment->user?->name ?? __('Deleted user') }}</span> · {{ format_datetime($comment->created_at) }}</p>
            <p class="mt-1 whitespace-pre-line">{{ $comment->body }}</p>
        </div>
    @empty
        <p class="text-sm muted">{{ __('No comments yet.') }}</p>
    @endforelse
    @isset($commentRoute)
        <x-ajax-form :action="$commentRoute" class="mt-4 space-y-2" :reload="true">
            <x-textarea name="body" :label="__('Add a comment')" rows="2" required />
            <div class="flex justify-end"><x-submit variant="secondary">{{ __('Post comment') }}</x-submit></div>
        </x-ajax-form>
    @endisset
</x-card>
