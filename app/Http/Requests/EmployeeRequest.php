<?php

namespace App\Http\Requests;

use App\Enums\EmploymentStatus;
use App\Enums\EmploymentType;
use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $employee = $this->route('employee');

        return $employee instanceof Employee
            ? $this->user()->can('update', $employee)
            : $this->user()->can('employees.create');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $employee = $this->route('employee');
        $user = $this->user();
        $departmentRule = Rule::exists('departments', 'id');

        if (! $user->hasAllDepartmentAccess()) {
            $departmentRule = $departmentRule->whereIn('id', $user->managedDepartmentIds() ?: [0]);
        }

        $rules = [
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('employees', 'email')->ignore($employee?->id), Rule::unique('users', 'email')->ignore($employee?->user_id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
            'blood_group' => ['nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
            'present_address' => ['nullable', 'string', 'max:1000'],
            'permanent_address' => ['nullable', 'string', 'max:1000'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:40'],
            'emergency_contact_relation' => ['nullable', 'string', 'max:60'],
            'department_id' => ['required', 'integer', $departmentRule],
            'designation_id' => ['nullable', 'integer', Rule::exists('designations', 'id')],
            'office_id' => ['required', 'integer', Rule::exists('offices', 'id')],
            'reporting_manager_id' => ['nullable', 'integer', Rule::exists('employees', 'id'), Rule::notIn([$employee?->id])],
            'employment_type' => ['required', Rule::enum(EmploymentType::class)],
            'joining_date' => ['required', 'date'],
            'probation_months' => ['nullable', 'integer', 'min:0', 'max:24'],
            'confirmation_date' => ['nullable', 'date', 'after_or_equal:joining_date'],
            'exit_date' => ['nullable', 'date', 'after_or_equal:joining_date'],
            'status' => ['required', Rule::enum(EmploymentStatus::class)],
            'photo' => ['nullable', 'image', 'mimes:'.config('hr.uploads.image_mimes'), 'max:2048'],
        ];

        if ($employee === null || $user->can('viewSensitive', $employee)) {
            $rules += [
                'payment_method' => ['nullable', Rule::in(['cash', 'bank_transfer', 'mobile_financial_service', 'other'])],
                'bank_name' => ['nullable', 'string', 'max:255'],
                'bank_branch' => ['nullable', 'string', 'max:255'],
                'bank_account_name' => ['nullable', 'string', 'max:255'],
                'bank_account_number' => ['nullable', 'string', 'max:40'],
                'mobile_wallet_number' => ['nullable', 'string', 'max:40'],
            ];
        }

        if ($employee === null) {
            $rules['create_account'] = ['nullable', 'boolean'];
        }

        return $rules;
    }

    /**
     * Validated attributes for the Employee model (excludes upload/control fields; keeps existing secrets when left blank).
     *
     * @return array<string, mixed>
     */
    public function employeeData(): array
    {
        $data = collect($this->validated())->except(['photo', 'create_account'])->all();

        foreach (['bank_account_number', 'mobile_wallet_number'] as $secret) {
            if (array_key_exists($secret, $data) && ($data[$secret] === null || $data[$secret] === '') && $this->route('employee')) {
                unset($data[$secret]);
            }
        }

        $data['probation_months'] = (int) ($data['probation_months'] ?? 0);

        return $data;
    }
}
