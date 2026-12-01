@php $editing = $notice->exists; $tz = setting('company.timezone'); @endphp
<x-layouts.app :title="$editing ? __('Edit notice') : __('New notice')">
    <x-page-header :title="$editing ? __('Edit notice') : __('New notice')" :back="route('notices.index')" />
    <x-ajax-form :action="$editing ? route('notices.update', $notice) : route('notices.store')" :method="$editing ? 'PUT' : 'POST'" :files="true" :reset="false" class="grid gap-6 lg:grid-cols-3">
        <x-card class="lg:col-span-2">
            <div class="space-y-4">
                <x-input name="title" :label="__('Title')" :value="$notice->title" required />
                <x-textarea name="body" :label="__('Description')" :value="$notice->body" rows="10" required />
                <x-input name="attachment" type="file" :label="__('Attachment (optional)')" :help="$notice->attachment_name ? __('Current: :f (uploading replaces it)', ['f' => $notice->attachment_name]) : null" />
            </div>
        </x-card>
        <div class="space-y-6">
            <x-card :title="__('Publishing')">
                <div class="space-y-4">
                    <x-select name="status" :label="__('Status')" :options="['draft' => __('Draft'), 'published' => __('Published')]" :value="$notice->status->value === 'expired' ? 'published' : $notice->status->value" required />
                    <x-select name="type" :label="__('Type')" :options="\App\Enums\NoticeType::options()" :value="$notice->type->value" required />
                    <x-select name="priority" :label="__('Priority')" :options="\App\Enums\NoticePriority::options()" :value="$notice->priority->value" required />
                    <x-input name="publish_at" type="datetime-local" :label="__('Publish at')" :value="$notice->publish_at?->setTimezone($tz)->format('Y-m-d\TH:i')" :help="__('Leave empty to publish immediately.')" />
                    <x-input name="expires_at" type="datetime-local" :label="__('Expires at')" :value="$notice->expires_at?->setTimezone($tz)->format('Y-m-d\TH:i')" />
                </div>
            </x-card>
            <x-card :title="__('Audience')">
                <div class="space-y-4" x-data="{ all: @js((bool) $notice->target_all) }">
                    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="target_all" value="0"><input type="checkbox" name="target_all" value="1" x-model="all" class="size-4 rounded"> {{ __('All employees') }}</label>
                    <div x-show="!all" class="space-y-4">
                        <x-select name="departments[]" :label="__('Target departments')" :options="$departments" :value="$editing ? $notice->departments->pluck('id')->all() : []" multiple size="5" />
                        <x-select name="employees[]" :label="__('Target employees')" :options="$employees" :value="$editing ? $notice->employees->pluck('id')->all() : []" multiple size="6" />
                    </div>
                </div>
            </x-card>
            <x-submit class="w-full">{{ __('Save notice') }}</x-submit>
        </div>
    </x-ajax-form>
</x-layouts.app>
