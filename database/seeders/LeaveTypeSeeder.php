<?php

namespace Database\Seeders;

use App\Models\LeaveType;
use Illuminate\Database\Seeder;

/**
 * Default leave types. Entitlements are placeholders to be reviewed against company policy.
 */
class LeaveTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['code' => 'CL', 'name' => 'Casual Leave', 'annual_entitlement' => 10, 'is_paid' => true, 'min_notice_days' => 1],
            ['code' => 'SL', 'name' => 'Sick Leave', 'annual_entitlement' => 14, 'is_paid' => true, 'requires_document' => true, 'document_required_after_days' => 2],
            ['code' => 'AL', 'name' => 'Annual Leave', 'annual_entitlement' => 15, 'is_paid' => true, 'carry_forward_enabled' => true, 'max_carry_forward' => 10, 'min_notice_days' => 7],
            ['code' => 'EL', 'name' => 'Emergency Leave', 'annual_entitlement' => 3, 'is_paid' => true],
            ['code' => 'UL', 'name' => 'Unpaid Leave', 'annual_entitlement' => 0, 'is_paid' => false, 'allow_negative_balance' => true],
            ['code' => 'ML', 'name' => 'Maternity Leave', 'annual_entitlement' => 112, 'is_paid' => true, 'requires_document' => true, 'allow_half_day' => false, 'applicable_gender' => 'female'],
            ['code' => 'PL', 'name' => 'Paternity Leave', 'annual_entitlement' => 5, 'is_paid' => true, 'allow_half_day' => false, 'applicable_gender' => 'male'],
            ['code' => 'COMP', 'name' => 'Compensatory Leave', 'annual_entitlement' => 0, 'is_paid' => true],
            ['code' => 'CUSTOM', 'name' => 'Custom Leave', 'annual_entitlement' => 0, 'is_paid' => true, 'is_active' => false],
        ];

        foreach ($types as $type) {
            LeaveType::query()->firstOrCreate(['code' => $type['code']], $type);
        }
    }
}
