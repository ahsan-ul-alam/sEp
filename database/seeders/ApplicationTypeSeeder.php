<?php

namespace Database\Seeders;

use App\Enums\ApplicationHandler;
use App\Models\ApplicationType;
use App\Models\Role;
use App\Support\Permissions;
use Illuminate\Database\Seeder;

class ApplicationTypeSeeder extends Seeder
{
    public function run(): void
    {
        $hr = Role::query()->where('slug', Permissions::HR_MANAGER)->value('id');
        $accounts = Role::query()->where('slug', Permissions::ACCOUNTS_MANAGER)->value('id');

        $types = [
            ['code' => 'leave', 'name' => 'Leave Application', 'handler' => ApplicationHandler::Leave, 'manager' => true, 'approver' => $hr, 'system' => true],
            ['code' => 'promotion', 'name' => 'Promotion Application', 'handler' => ApplicationHandler::Promotion, 'manager' => true, 'approver' => $hr, 'fields' => [
                ['label' => 'Proposed Designation', 'key' => 'proposed_designation', 'type' => 'text', 'is_required' => true],
                ['label' => 'Justification', 'key' => 'justification', 'type' => 'textarea', 'is_required' => true],
            ]],
            ['code' => 'salary_increment', 'name' => 'Salary Increment Application', 'handler' => ApplicationHandler::SalaryIncrement, 'manager' => true, 'approver' => $hr, 'final' => $accounts, 'fields' => [
                ['label' => 'Requested Monthly Increase', 'key' => 'requested_amount', 'type' => 'number', 'is_required' => true],
                ['label' => 'Justification', 'key' => 'justification', 'type' => 'textarea', 'is_required' => true],
            ]],
            ['code' => 'salary_advance', 'name' => 'Salary Advance Application', 'handler' => ApplicationHandler::SalaryAdvance, 'manager' => false, 'approver' => $accounts, 'system' => true, 'fields' => [
                ['label' => 'Amount', 'key' => 'amount', 'type' => 'number', 'is_required' => true],
                ['label' => 'Number of Installments', 'key' => 'installments', 'type' => 'number', 'is_required' => true],
            ]],
            ['code' => 'attendance_correction', 'name' => 'Attendance Correction Application', 'handler' => ApplicationHandler::AttendanceCorrection, 'manager' => true, 'approver' => $hr, 'system' => true],
            ['code' => 'overtime', 'name' => 'Overtime Approval Application', 'handler' => ApplicationHandler::Overtime, 'manager' => true, 'approver' => $hr, 'system' => true, 'fields' => [
                ['label' => 'Work Date', 'key' => 'work_date', 'type' => 'date', 'is_required' => true],
                ['label' => 'Overtime Minutes', 'key' => 'minutes', 'type' => 'number', 'is_required' => true],
            ]],
            ['code' => 'remote_work', 'name' => 'Remote Work Application', 'handler' => ApplicationHandler::RemoteWork, 'manager' => true, 'approver' => $hr, 'system' => true, 'fields' => [
                ['label' => 'Start Date', 'key' => 'start_date', 'type' => 'date', 'is_required' => true],
                ['label' => 'End Date', 'key' => 'end_date', 'type' => 'date', 'is_required' => true],
            ]],
            ['code' => 'outside_duty', 'name' => 'Official Outside Duty Application', 'handler' => ApplicationHandler::OutsideDuty, 'manager' => true, 'approver' => $hr, 'system' => true, 'fields' => [
                ['label' => 'Start Date', 'key' => 'start_date', 'type' => 'date', 'is_required' => true],
                ['label' => 'End Date', 'key' => 'end_date', 'type' => 'date', 'is_required' => true],
                ['label' => 'Location', 'key' => 'location', 'type' => 'text', 'is_required' => true],
            ]],
            ['code' => 'shift_change', 'name' => 'Shift Change Application', 'handler' => ApplicationHandler::ShiftChange, 'manager' => true, 'approver' => $hr, 'fields' => [
                ['label' => 'Requested Shift', 'key' => 'requested_shift', 'type' => 'text', 'is_required' => true],
                ['label' => 'Effective From', 'key' => 'effective_from', 'type' => 'date', 'is_required' => true],
            ]],
            ['code' => 'equipment', 'name' => 'Equipment Request', 'handler' => ApplicationHandler::General, 'manager' => true, 'approver' => $hr, 'fields' => [
                ['label' => 'Item', 'key' => 'item', 'type' => 'text', 'is_required' => true],
            ]],
            ['code' => 'expense_reimbursement', 'name' => 'Expense Reimbursement Application', 'handler' => ApplicationHandler::General, 'manager' => true, 'approver' => $accounts, 'fields' => [
                ['label' => 'Amount', 'key' => 'amount', 'type' => 'number', 'is_required' => true],
                ['label' => 'Expense Date', 'key' => 'expense_date', 'type' => 'date', 'is_required' => true],
                ['label' => 'Receipt', 'key' => 'receipt', 'type' => 'file', 'is_required' => true],
            ]],
            ['code' => 'experience_certificate', 'name' => 'Experience Certificate Application', 'handler' => ApplicationHandler::General, 'manager' => false, 'approver' => $hr],
            ['code' => 'employment_certificate', 'name' => 'Employment Certificate Application', 'handler' => ApplicationHandler::General, 'manager' => false, 'approver' => $hr, 'fields' => [
                ['label' => 'Purpose', 'key' => 'purpose', 'type' => 'select', 'is_required' => true, 'options' => ['Bank', 'Visa', 'Other']],
            ]],
            ['code' => 'resignation', 'name' => 'Resignation Application', 'handler' => ApplicationHandler::Resignation, 'manager' => true, 'approver' => $hr, 'fields' => [
                ['label' => 'Proposed Last Working Day', 'key' => 'last_working_day', 'type' => 'date', 'is_required' => true],
            ]],
            ['code' => 'general', 'name' => 'General Application', 'handler' => ApplicationHandler::General, 'manager' => true, 'approver' => $hr],
            ['code' => 'grievance', 'name' => 'Complaint or Grievance', 'handler' => ApplicationHandler::General, 'manager' => false, 'approver' => $hr, 'confidential' => true],
            ['code' => 'other', 'name' => 'Other Requests', 'handler' => ApplicationHandler::General, 'manager' => false, 'approver' => $hr],
        ];

        foreach ($types as $definition) {
            $type = ApplicationType::query()->firstOrCreate(['code' => $definition['code']], [
                'name' => $definition['name'],
                'handler' => $definition['handler'],
                'requires_manager_approval' => $definition['manager'],
                'approver_role_id' => $definition['approver'],
                'final_approver_role_id' => $definition['final'] ?? null,
                'is_confidential' => $definition['confidential'] ?? false,
                'is_system' => $definition['system'] ?? false,
                'is_active' => true,
            ]);

            if (! $type->wasRecentlyCreated) {
                continue;
            }

            foreach ($definition['fields'] ?? [] as $index => $field) {
                $type->fields()->create($field + ['sort_order' => $index]);
            }
        }
    }
}
