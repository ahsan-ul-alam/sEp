{{-- Shared application detail: $application, $attachmentRoute (route name), $attachmentParams (callable) --}}
<x-card :title="$application->subject" :subtitle="$application->type->name.' · '.$application->tracking_number">
    <x-slot:actions><x-status :value="$application->status" /></x-slot:actions>
    <dl class="divide-y divide-slate-100 dark:divide-slate-800">
        <div class="dl-row"><dt>{{ __('Employee') }}</dt><dd>{{ $application->employee->full_name }} <span class="muted">({{ $application->employee->employee_code }})</span></dd></div>
        <div class="dl-row"><dt>{{ __('Submitted') }}</dt><dd>{{ format_datetime($application->submitted_at) }}</dd></div>
        @if ($application->decided_at)
            <div class="dl-row"><dt>{{ __('Decided') }}</dt><dd>{{ format_datetime($application->decided_at) }}</dd></div>
        @endif
        @if ($application->is_confidential)
            <div class="dl-row"><dt>{{ __('Visibility') }}</dt><dd><x-badge color="red">{{ __('Confidential') }}</x-badge></dd></div>
        @endif
        @if ($application->leaveRequest)
            @php $lr = $application->leaveRequest; @endphp
            <div class="dl-row"><dt>{{ __('Leave type') }}</dt><dd>{{ $lr->leaveType->name }} @unless ($lr->leaveType->is_paid)<x-badge>{{ __('Unpaid') }}</x-badge>@endunless</dd></div>
            <div class="dl-row"><dt>{{ __('Dates') }}</dt><dd>{{ format_date($lr->start_date) }} – {{ format_date($lr->end_date) }} ({{ $lr->day_part->label() }})</dd></div>
            <div class="dl-row"><dt>{{ __('Chargeable days') }}</dt><dd>{{ format_days($lr->days) }}</dd></div>
            @if ($lr->emergency_contact)<div class="dl-row"><dt>{{ __('Emergency contact') }}</dt><dd>{{ $lr->emergency_contact }}</dd></div>@endif
            @if ($lr->attachment_path)
                <div class="dl-row"><dt>{{ __('Attachment') }}</dt><dd><a class="link" href="{{ $leaveAttachmentUrl ?? route('my.leave.attachment', $lr) }}">{{ $lr->attachment_name }}</a></dd></div>
            @endif
        @endif
        @if ($application->attendanceCorrection)
            @php $ac = $application->attendanceCorrection; @endphp
            <div class="dl-row"><dt>{{ __('Correction') }}</dt><dd>{{ $ac->type->label() }} — {{ format_date($ac->work_date) }}</dd></div>
            <div class="dl-row"><dt>{{ __('Requested times') }}</dt><dd>{{ __('In') }}: {{ format_time($ac->requested_sign_in_at) }} · {{ __('Out') }}: {{ format_time($ac->requested_sign_out_at) }}</dd></div>
            @if ($ac->original_values)
                <div class="dl-row"><dt>{{ __('Original record') }}</dt><dd class="text-xs">{{ __('In') }}: {{ $ac->original_values['sign_in_at'] ? format_time(\Carbon\CarbonImmutable::parse($ac->original_values['sign_in_at'])) : '—' }} · {{ __('Out') }}: {{ $ac->original_values['sign_out_at'] ? format_time(\Carbon\CarbonImmutable::parse($ac->original_values['sign_out_at'])) : '—' }} · {{ \Illuminate\Support\Str::headline($ac->original_values['status']) }}</dd></div>
            @endif
        @endif
        @foreach ($application->fieldValues as $value)
            <div class="dl-row">
                <dt>{{ $value->field->label }}</dt>
                <dd>
                    @if ($value->field->type->value === 'file')
                        @php $file = $application->attachments->firstWhere('id', (int) $value->value); @endphp
                        @if ($file)<a class="link" href="{{ route($attachmentRoute, [$application, $file]) }}">{{ $file->original_name }}</a>@else — @endif
                    @elseif ($value->field->type->value === 'date' && $value->value)
                        {{ format_date($value->value) }}
                    @else
                        {{ $value->value ?? '—' }}
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
    @if ($application->description)
        <div class="mt-4 rounded-xl bg-slate-50 p-4 text-sm whitespace-pre-line dark:bg-slate-800/50">{{ $application->description }}</div>
    @endif
    @php $general = $application->attachments->whereNull('application_type_field_id'); @endphp
    @if ($general->isNotEmpty())
        <div class="mt-4">
            <p class="mb-2 text-xs font-semibold muted uppercase">{{ __('Attachments') }}</p>
            <ul class="space-y-1 text-sm">
                @foreach ($general as $file)
                    <li><a class="link inline-flex items-center gap-1" href="{{ route($attachmentRoute, [$application, $file]) }}"><x-icon name="download" class="size-4" />{{ $file->original_name }}</a> <span class="text-xs muted">({{ number_format($file->size / 1024, 0) }} KB)</span></li>
                @endforeach
            </ul>
        </div>
    @endif
</x-card>
