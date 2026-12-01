<x-layouts.app :title="$application->tracking_number">
    <x-page-header :title="$application->tracking_number" :subtitle="$application->type->name.' — '.$application->employee->full_name" :back="route('applications.index')">
        @if ($application->status->value === 'submitted')
            @can('applications.review')
                <x-ajax-form :action="route('applications.review', $application)" :reload="true">
                    <x-submit variant="secondary">{{ __('Mark under review') }}</x-submit>
                </x-ajax-form>
            @endcan
        @endif
        @if ($canComplete && ! $application->type->handler->requiresExecution())
            <x-ajax-form :action="route('applications.complete', $application)" :confirm="__('Mark this application as completed?')" :reload="true">
                <x-submit variant="success">{{ __('Mark completed') }}</x-submit>
            </x-ajax-form>
        @endif
        @if ($application->status->value === 'approved' && $application->type->handler->requiresExecution())
            <a href="{{ route('employees.show', $application->employee) }}" class="btn btn-primary">{{ __('Execute on employee profile') }}</a>
        @endif
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            @include('applications._details', ['attachmentRoute' => 'applications.attachment', 'leaveAttachmentUrl' => $application->leaveRequest?->attachment_path ? route('leave.requests.attachment', $application->leaveRequest) : null])

            @if ($canAct)
                <x-card :title="__('Your decision')" :subtitle="__('Approval of promotions or increments never changes payroll automatically.')">
                    <div x-data="{ mode: 'approve' }" class="space-y-4">
                        <div class="flex flex-wrap gap-2" role="radiogroup">
                            <button type="button" class="btn btn-sm" :class="mode === 'approve' ? 'btn-success' : 'btn-secondary'" x-on:click="mode = 'approve'">{{ __('Approve') }}</button>
                            <button type="button" class="btn btn-sm" :class="mode === 'return' ? 'btn-primary' : 'btn-secondary'" x-on:click="mode = 'return'">{{ __('Return for revision') }}</button>
                            <button type="button" class="btn btn-sm" :class="mode === 'reject' ? 'btn-danger' : 'btn-secondary'" x-on:click="mode = 'reject'">{{ __('Reject') }}</button>
                        </div>
                        <div x-show="mode === 'approve'">
                            <x-ajax-form :action="route('applications.approve', $application)" :confirm="__('Approve this application?')" :reload="true" class="space-y-3">
                                <x-textarea name="remarks" :label="__('Remarks (optional)')" rows="2" id="approve_remarks" />
                                <x-submit variant="success">{{ __('Approve') }}</x-submit>
                            </x-ajax-form>
                        </div>
                        <div x-show="mode === 'return'" x-cloak>
                            <x-ajax-form :action="route('applications.return', $application)" :reload="true" class="space-y-3">
                                <x-textarea name="remarks" :label="__('What needs to change? (required)')" rows="2" required id="return_remarks" />
                                <x-submit>{{ __('Return to employee') }}</x-submit>
                            </x-ajax-form>
                        </div>
                        <div x-show="mode === 'reject'" x-cloak>
                            <x-ajax-form :action="route('applications.reject', $application)" :confirm="__('Reject this application? This is final.')" :danger="true" :reload="true" class="space-y-3">
                                <x-textarea name="remarks" :label="__('Reason for rejection (required)')" rows="2" required id="reject_remarks" />
                                <x-submit variant="danger">{{ __('Reject') }}</x-submit>
                            </x-ajax-form>
                        </div>
                    </div>
                </x-card>
            @elseif ($application->status->isOpen())
                <x-card>
                    <p class="text-sm muted">{{ __('Awaiting action from:') }} {{ $approvers->pluck('name')->implode(', ') ?: __('no eligible approver — check application type configuration') }}</p>
                </x-card>
            @endif
        </div>
        <div class="space-y-6">
            @include('applications._timeline', ['commentRoute' => auth()->user()->can('applications.review') ? route('applications.comment', $application) : null])
        </div>
    </div>
</x-layouts.app>
