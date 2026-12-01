<x-layouts.app :title="__('ID Card')">
    <x-page-header :title="__('Employee ID Card')" :back="route('employees.show', $employee)">
        <button type="button" class="btn btn-primary" onclick="window.print()"><x-icon name="printer" class="size-4" />{{ __('Print') }}</button>
    </x-page-header>

    <div class="flex justify-center">
        <div class="w-[340px] overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-lg print:shadow-none dark:border-slate-700 dark:bg-slate-900">
            <div class="bg-gradient-to-br from-brand-600 to-indigo-700 px-6 py-5 text-center text-white">
                <p class="text-sm font-semibold">{{ setting('company.name') }}</p>
                <p class="text-xs text-white/80">{{ $employee->office?->name }}</p>
            </div>
            <div class="-mt-0 flex flex-col items-center px-6 py-6 text-center">
                @if ($employee->photo_path)
                    <img src="{{ route('employees.photo', $employee) }}" alt="" class="size-28 rounded-2xl object-cover ring-4 ring-white">
                @else
                    <span class="grid size-28 place-items-center rounded-2xl bg-brand-100 text-3xl font-semibold text-brand-700">{{ $employee->initials() }}</span>
                @endif
                <p class="mt-4 text-lg font-semibold text-slate-900 dark:text-white">{{ $employee->full_name }}</p>
                <p class="text-sm muted">{{ $employee->designation?->name }}</p>
                <p class="text-sm muted">{{ $employee->department?->name }}</p>
                <div class="mt-4 w-full space-y-1 rounded-2xl bg-slate-50 p-3 text-left text-xs dark:bg-slate-800">
                    <p><span class="muted">{{ __('Employee ID') }}:</span> <strong>{{ $employee->employee_code }}</strong></p>
                    <p><span class="muted">{{ __('Joined') }}:</span> {{ format_date($employee->joining_date) }}</p>
                    @if ($employee->blood_group)<p><span class="muted">{{ __('Blood group') }}:</span> {{ $employee->blood_group }}</p>@endif
                    @if ($employee->emergency_contact_phone)<p><span class="muted">{{ __('Emergency') }}:</span> {{ $employee->emergency_contact_phone }}</p>@endif
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
