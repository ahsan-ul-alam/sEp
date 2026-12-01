<x-layouts.app :title="__('Settings')">
    @php
        $n = fn (string $key) => 'settings['.str_replace('.', '__', $key).']';
        $v = fn (string $key) => $settings[$key] ?? null;
        $days = \App\Models\Shift::DAY_NAMES;
    @endphp
    <x-page-header :title="__('Settings')" :subtitle="__('Company profile and business rules. Changes are audited and apply going forward; approved payroll and recorded attendance keep their snapshots.')" />

    <x-ajax-form :action="route('settings.update')" :files="true" :reset="false" class="space-y-6" x-data="{ tab: 'company' }">
        <div class="no-print flex gap-1 overflow-x-auto border-b border-slate-200 dark:border-slate-800" role="tablist">
            @foreach (['company' => __('Company'), 'office' => __('Office & Attendance'), 'payroll' => __('Payroll'), 'workflow' => __('Applications & Leave')] as $key => $label)
                <button type="button" role="tab" class="-mb-px border-b-2 px-4 py-2.5 text-sm font-medium whitespace-nowrap" :class="tab === '{{ $key }}' ? 'border-brand-600 text-brand-700 dark:text-brand-100' : 'border-transparent muted'" x-on:click="tab = '{{ $key }}'">{{ $label }}</button>
            @endforeach
        </div>

        <x-card x-show="tab === 'company'">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-input :name="$n('company.name')" :label="__('Company name')" :value="$v('company.name')" required />
                <x-input :name="$n('company.email')" type="email" :label="__('Email')" :value="$v('company.email')" />
                <x-input :name="$n('company.phone')" :label="__('Phone')" :value="$v('company.phone')" />
                <x-textarea :name="$n('company.address')" :label="__('Address')" :value="$v('company.address')" class="sm:col-span-2" />
                <div>
                    <x-input name="logo" type="file" accept="image/*" :label="__('Logo')" :help="__('PNG/JPG/WebP, max 1 MB. Run php artisan storage:link once.')" />
                    @if ($v('company.logo_path'))<img src="{{ asset('storage/'.$v('company.logo_path')) }}" alt="" class="mt-2 h-10">@endif
                </div>
                <x-input :name="$n('company.currency')" :label="__('Currency')" :value="$v('company.currency')" required />
                <x-select :name="$n('company.timezone')" :label="__('Timezone')" :options="$timezones" :value="$v('company.timezone')" required />
                <x-select :name="$n('company.date_format')" :label="__('Date format')" :options="['d-m-Y' => 'DD-MM-YYYY', 'd/m/Y' => 'DD/MM/YYYY', 'Y-m-d' => 'YYYY-MM-DD', 'm/d/Y' => 'MM/DD/YYYY', 'd M Y' => 'DD Mon YYYY']" :value="$v('company.date_format')" required />
                <x-select :name="$n('company.financial_year_start_month')" :label="__('Financial year starts')" :options="collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => \Carbon\Carbon::create(null, $m, 1)->translatedFormat('F')])" :value="$v('company.financial_year_start_month')" required />
                <x-input :name="$n('employee.id_prefix')" :label="__('Employee ID prefix')" :value="$v('employee.id_prefix')" required />
                <x-input :name="$n('employee.id_padding')" type="number" min="1" max="10" :label="__('Employee ID digits')" :value="$v('employee.id_padding')" required />
            </div>
        </x-card>

        <x-card x-show="tab === 'office'" x-cloak>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-input :name="$n('office.opening_time')" type="time" :label="__('Default opening time')" :value="$v('office.opening_time')" required />
                <x-input :name="$n('office.closing_time')" type="time" :label="__('Default closing time')" :value="$v('office.closing_time')" required />
                <x-input :name="$n('office.grace_minutes')" type="number" min="0" :label="__('Default grace period (min)')" :value="$v('office.grace_minutes')" required />
                <fieldset class="sm:col-span-3">
                    <legend class="label">{{ __('Default weekly holidays') }}</legend>
                    <div class="flex flex-wrap gap-3">
                        @foreach ($days as $day => $name)
                            <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="{{ $n('office.weekly_holidays') }}[]" value="{{ $day }}" @checked(in_array($day, (array) $v('office.weekly_holidays'), true)) class="size-4 rounded">{{ __($name) }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <x-input :name="$n('attendance.early_sign_in_minutes')" type="number" min="0" :label="__('Earliest sign-in before shift (min)')" :value="$v('attendance.early_sign_in_minutes')" required />
                <x-input :name="$n('attendance.sign_out_window_hours')" type="number" min="1" :label="__('Sign-out window after shift (hours)')" :value="$v('attendance.sign_out_window_hours')" required />
                <x-input :name="$n('attendance.absence_cutoff_minutes')" type="number" min="0" :label="__('Absence cutoff after shift end (min)')" :value="$v('attendance.absence_cutoff_minutes')" required />
                <x-input :name="$n('attendance.reminder_after_minutes')" type="number" min="5" :label="__('Reminder after shift start (min)')" :value="$v('attendance.reminder_after_minutes')" required />
                <x-input :name="$n('attendance.attempt_retention_days')" type="number" min="7" :label="__('Keep attempt logs (days)')" :value="$v('attendance.attempt_retention_days')" required />
                <div class="space-y-3 sm:col-span-3">
                    <x-checkbox :name="$n('attendance.reminder_enabled')" :label="__('Send sign-in reminders')" :checked="$v('attendance.reminder_enabled')" />
                    <x-checkbox :name="$n('attendance.deduct_break')" :label="__('Deduct shift break from worked duration')" :checked="$v('attendance.deduct_break')" />
                    <x-checkbox :name="$n('attendance.mark_absent_below_half_day')" :label="__('Mark Absent (instead of Half Day) when worked time is below the half-day threshold')" :checked="$v('attendance.mark_absent_below_half_day')" />
                    <x-checkbox :name="$n('attendance.leave_overrides_presence')" :label="__('Approved leave overrides recorded presence')" :checked="$v('attendance.leave_overrides_presence')" :help="__('Approved leave always overrides absence.')" />
                </div>
            </div>
        </x-card>

        <x-card x-show="tab === 'payroll'" x-cloak>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-select :name="$n('payroll.proration_method')" :label="__('Proration method')" :options="['calendar_days' => __('Calendar days in month'), 'working_days' => __('Working days in month'), 'fixed_30' => __('Fixed 30 days')]" :value="$v('payroll.proration_method')" required />
                <x-select :name="$n('payroll.deduction_base')" :label="__('Daily rate base for deductions')" :options="['gross' => __('Monthly gross'), 'basic' => __('Basic salary')]" :value="$v('payroll.deduction_base')" required />
                <x-input :name="$n('payroll.standard_daily_hours')" type="number" min="1" :label="__('Standard daily hours (overtime rate)')" :value="$v('payroll.standard_daily_hours')" required />
                <x-input :name="$n('payroll.overtime_rate_percent')" type="number" min="0" :label="__('Overtime rate (% of hourly basic)')" :value="$v('payroll.overtime_rate_percent')" required />
                <x-input :name="$n('payroll.lates_per_day_deduction')" type="number" min="1" :label="__('Late arrivals per 1-day deduction')" :value="$v('payroll.lates_per_day_deduction')" required />
                <x-input :name="$n('payroll.signature_label')" :label="__('Payslip signature label')" :value="$v('payroll.signature_label')" required />
                <div class="space-y-3 sm:col-span-3">
                    <x-checkbox :name="$n('payroll.deduct_absence')" :label="__('Deduct salary for absences')" :checked="$v('payroll.deduct_absence')" />
                    <x-checkbox :name="$n('payroll.half_day_as_half_absence')" :label="__('Treat half days as half absence for deductions')" :checked="$v('payroll.half_day_as_half_absence')" />
                    <x-checkbox :name="$n('payroll.late_deduction_enabled')" :label="__('Enable late-arrival deduction')" :checked="$v('payroll.late_deduction_enabled')" />
                    <x-checkbox :name="$n('payroll.allow_partial_payments')" :label="__('Allow partial salary payments')" :checked="$v('payroll.allow_partial_payments')" />
                    <x-checkbox :name="$n('payroll.allow_self_approval')" :label="__('Allow the preparer to approve payroll (not recommended)')" :checked="$v('payroll.allow_self_approval')" />
                    <x-checkbox :name="$n('payroll.show_signature')" :label="__('Show signature area on payslips')" :checked="$v('payroll.show_signature')" />
                </div>
            </div>
        </x-card>

        <x-card x-show="tab === 'workflow'" x-cloak>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input :name="$n('applications.tracking_prefix')" :label="__('Application tracking prefix')" :value="$v('applications.tracking_prefix')" required />
                <div class="space-y-3 sm:col-span-2">
                    <x-checkbox :name="$n('applications.allow_employee_cancel')" :label="__('Employees may withdraw open applications')" :checked="$v('applications.allow_employee_cancel')" />
                    <x-checkbox :name="$n('leave.allow_backdated_requests')" :label="__('Allow backdated leave requests')" :checked="$v('leave.allow_backdated_requests')" />
                </div>
                <p class="text-sm muted sm:col-span-2">{{ __('Approval flows per application type are configured in Application Types; leave policies in Leave Types.') }}</p>
            </div>
        </x-card>

        <div class="flex justify-end"><x-submit>{{ __('Save settings') }}</x-submit></div>
    </x-ajax-form>
</x-layouts.app>
