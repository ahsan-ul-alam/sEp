<x-layouts.app :title="$application->tracking_number">
    <x-page-header :title="$application->tracking_number" :subtitle="$application->type->name" :back="route('my.applications.index')">
        @if (setting('applications.allow_employee_cancel', true) && ($application->status->isOpen() || $application->status->value === 'returned_for_revision'))
            <x-ajax-form :action="route('my.applications.cancel', $application)" :confirm="__('Cancel this application? This cannot be undone.')" :danger="true" :reload="true">
                <x-submit variant="secondary">{{ __('Cancel application') }}</x-submit>
            </x-ajax-form>
        @endif
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            @include('applications._details', ['attachmentRoute' => 'my.applications.attachment'])

            @if ($application->status->value === 'returned_for_revision')
                <x-card :title="__('Revise and resubmit')">
                    <x-ajax-form :action="route('my.applications.resubmit', $application)" class="space-y-4" :reload="true">
                        <x-input name="subject" :label="__('Subject')" :value="$application->subject" required />
                        <x-textarea name="description" :label="__('Description')" :value="$application->description" rows="4" />
                        <div class="flex justify-end"><x-submit>{{ __('Resubmit') }}</x-submit></div>
                    </x-ajax-form>
                </x-card>
            @endif
        </div>
        <div class="space-y-6">
            @include('applications._timeline', ['commentRoute' => $application->status->value !== 'cancelled' ? route('my.applications.comment', $application) : null])
        </div>
    </div>
</x-layouts.app>
