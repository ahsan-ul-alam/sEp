@php $editing = $employee->exists; @endphp
<x-layouts.app :title="$editing ? __('Edit Employee') : __('Add Employee')">
    <x-page-header :title="$editing ? __('Edit :name', ['name' => $employee->full_name]) : __('Add Employee')"
        :subtitle="$editing ? $employee->employee_code : __('An employee ID is generated automatically. A login account with a temporary password is created by default.')"
        :back="$editing ? route('employees.show', $employee) : route('employees.index')" />

    <x-ajax-form :action="$editing ? route('employees.update', $employee) : route('employees.store')" :method="$editing ? 'PUT' : 'POST'" :files="true" :reset="false" class="space-y-6">
        <x-card :title="__('Personal information')">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-input name="full_name" :label="__('Full name')" :value="$employee->full_name" required />
                <x-input name="email" type="email" :label="__('Work email')" :value="$employee->email" required :help="__('Used as the login username.')" />
                <x-input name="phone" :label="__('Phone')" :value="$employee->phone" />
                <x-input name="date_of_birth" type="date" :label="__('Date of birth')" :value="$employee->date_of_birth?->toDateString()" />
                <x-select name="gender" :label="__('Gender (optional)')" :options="['male' => __('Male'), 'female' => __('Female'), 'other' => __('Other')]" :value="$employee->gender" :placeholder="__('Prefer not to say')" />
                <x-select name="blood_group" :label="__('Blood group (optional)')" :options="array_combine($g = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], $g)" :value="$employee->blood_group" placeholder="—" />
                <x-textarea name="present_address" :label="__('Present address')" :value="$employee->present_address" class="sm:col-span-2 lg:col-span-1" />
                <x-textarea name="permanent_address" :label="__('Permanent address')" :value="$employee->permanent_address" />
                <x-input name="photo" type="file" accept="image/*" :label="__('Photograph')" :help="__('JPG, PNG or WebP, max 2 MB.')" />
                <x-input name="emergency_contact_name" :label="__('Emergency contact name')" :value="$employee->emergency_contact_name" />
                <x-input name="emergency_contact_phone" :label="__('Emergency contact phone')" :value="$employee->emergency_contact_phone" />
                <x-input name="emergency_contact_relation" :label="__('Relationship')" :value="$employee->emergency_contact_relation" />
            </div>
        </x-card>

        <x-card :title="__('Employment')">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-select name="department_id" :label="__('Department')" :options="$departments" :value="$employee->department_id" :placeholder="__('Select…')" required />
                <x-select name="designation_id" :label="__('Designation')" :options="$designations" :value="$employee->designation_id" :placeholder="__('Select…')" />
                <x-select name="office_id" :label="__('Office / branch')" :options="$offices" :value="$employee->office_id" :placeholder="__('Select…')" required :help="__('Attendance is verified against this office’s networks.')" />
                <x-select name="reporting_manager_id" :label="__('Reporting manager')" :options="$managers->except($employee->id)" :value="$employee->reporting_manager_id" placeholder="—" />
                <x-select name="employment_type" :label="__('Employment type')" :options="$types" :value="$employee->employment_type?->value" required />
                <x-select name="status" :label="__('Employment status')" :options="$statuses" :value="$employee->status?->value" required />
                <x-input name="joining_date" type="date" :label="__('Joining date')" :value="$employee->joining_date?->toDateString()" required />
                <x-input name="probation_months" type="number" min="0" max="24" :label="__('Probation (months)')" :value="$employee->probation_months" />
                <x-input name="confirmation_date" type="date" :label="__('Confirmation date')" :value="$employee->confirmation_date?->toDateString()" />
                <x-input name="exit_date" type="date" :label="__('Exit date')" :value="$employee->exit_date?->toDateString()" />
            </div>
        </x-card>

        @if (! $editing || auth()->user()->can('viewSensitive', $employee))
            <x-card :title="__('Payment information')" :subtitle="__('Stored encrypted. Leave account numbers blank to keep the current value.')">
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <x-select name="payment_method" :label="__('Preferred payment method')" :options="\App\Enums\PaymentMethod::options()" :value="$employee->payment_method" placeholder="—" />
                    <x-input name="bank_name" :label="__('Bank name')" :value="$employee->bank_name" />
                    <x-input name="bank_branch" :label="__('Branch')" :value="$employee->bank_branch" />
                    <x-input name="bank_account_name" :label="__('Account name')" :value="$employee->bank_account_name" />
                    <x-input name="bank_account_number" :label="__('Account number')" autocomplete="off" :placeholder="$editing ? $employee->maskedAccountNumber() : null" />
                    <x-input name="mobile_wallet_number" :label="__('Mobile wallet number')" autocomplete="off" :placeholder="$editing && $employee->mobile_wallet_number ? '••••'.mb_substr($employee->mobile_wallet_number, -3) : null" />
                </div>
            </x-card>
        @endif

        @unless ($editing)
            <x-card>
                <x-checkbox name="create_account" :label="__('Create a login account')" :checked="true" :help="__('A temporary password will be shown once after saving; the employee must change it at first login.')" />
            </x-card>
        @endunless

        <div class="flex justify-end gap-2">
            <a href="{{ $editing ? route('employees.show', $employee) : route('employees.index') }}" class="btn btn-secondary">{{ __('Cancel') }}</a>
            <x-submit>{{ $editing ? __('Save changes') : __('Create employee') }}</x-submit>
        </div>
    </x-ajax-form>
</x-layouts.app>
