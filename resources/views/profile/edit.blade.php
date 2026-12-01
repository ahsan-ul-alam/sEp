<x-layouts.app :title="__('My Profile')">
    <x-page-header :title="__('My Profile')" :subtitle="__('Employment details are managed by HR. You can update your contact information.')" />

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card class="lg:col-span-1">
            <div class="flex flex-col items-center text-center">
                @if ($employee?->photo_path)
                    <img src="{{ route('employees.photo', $employee) }}" alt="" class="size-24 rounded-3xl object-cover">
                @else
                    <span class="grid size-24 place-items-center rounded-3xl bg-brand-100 text-2xl font-semibold text-brand-700">{{ $user->initials() }}</span>
                @endif
                <p class="mt-3 text-lg font-semibold">{{ $employee?->full_name ?? $user->name }}</p>
                <p class="text-sm muted">{{ $user->email }}</p>
                <div class="mt-2 flex flex-wrap justify-center gap-1">
                    @foreach ($user->roles as $role)<x-badge color="blue">{{ $role->name }}</x-badge>@endforeach
                </div>
            </div>
            @if ($employee)
                <dl class="mt-6 divide-y divide-slate-100 dark:divide-slate-800">
                    <div class="dl-row"><dt>{{ __('Employee ID') }}</dt><dd>{{ $employee->employee_code }}</dd></div>
                    <div class="dl-row"><dt>{{ __('Department') }}</dt><dd>{{ $employee->department?->name ?? '—' }}</dd></div>
                    <div class="dl-row"><dt>{{ __('Designation') }}</dt><dd>{{ $employee->designation?->name ?? '—' }}</dd></div>
                    <div class="dl-row"><dt>{{ __('Office') }}</dt><dd>{{ $employee->office?->name ?? '—' }}</dd></div>
                    <div class="dl-row"><dt>{{ __('Manager') }}</dt><dd>{{ $employee->reportingManager?->full_name ?? '—' }}</dd></div>
                    <div class="dl-row"><dt>{{ __('Type') }}</dt><dd>{{ $employee->employment_type->label() }}</dd></div>
                    <div class="dl-row"><dt>{{ __('Joined') }}</dt><dd>{{ format_date($employee->joining_date) }}</dd></div>
                    <div class="dl-row"><dt>{{ __('Status') }}</dt><dd><x-status :value="$employee->status" /></dd></div>
                </dl>
            @endif
        </x-card>

        <div class="space-y-6 lg:col-span-2">
            <x-card :title="__('Contact information')">
                <x-ajax-form :action="route('profile.update')" :files="true" class="grid gap-4 sm:grid-cols-2" :reload="true">
                    @if ($employee)
                        <x-input name="phone" :label="__('Phone')" :value="$employee->phone" />
                        <x-input name="photo" type="file" accept="image/*" :label="__('Profile photo')" :help="__('JPG, PNG or WebP, max 2 MB.')" />
                        <x-textarea name="present_address" :label="__('Present address')" :value="$employee->present_address" class="sm:col-span-2" />
                        <x-input name="emergency_contact_name" :label="__('Emergency contact name')" :value="$employee->emergency_contact_name" />
                        <x-input name="emergency_contact_phone" :label="__('Emergency contact phone')" :value="$employee->emergency_contact_phone" />
                        <x-input name="emergency_contact_relation" :label="__('Relationship')" :value="$employee->emergency_contact_relation" />
                    @else
                        <x-input name="name" :label="__('Name')" :value="$user->name" required />
                    @endif
                    <div class="flex justify-end sm:col-span-2"><x-submit>{{ __('Save changes') }}</x-submit></div>
                </x-ajax-form>
            </x-card>

            @if ($employee && $employee->documents->isNotEmpty())
                <x-card :title="__('My documents')">
                    <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                        @foreach ($employee->documents as $document)
                            <li class="flex items-center justify-between py-2">
                                <span>{{ $document->title }} <span class="text-xs muted">{{ $document->category }}</span></span>
                                <a class="link" href="{{ route('employees.documents.download', [$employee, $document]) }}">{{ __('Download') }}</a>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        </div>
    </div>
</x-layouts.app>
