<?php

namespace Database\Seeders;

use App\Models\SalaryComponent;
use Illuminate\Database\Seeder;

/**
 * Initial salary component types. Amounts/percentages are set per employee; no tax rates are assumed.
 */
class SalaryComponentSeeder extends Seeder
{
    public function run(): void
    {
        $components = [
            ['code' => 'HRA', 'name' => 'House Rent Allowance', 'type' => 'earning', 'calculation_type' => 'percentage_of_basic'],
            ['code' => 'MEDICAL', 'name' => 'Medical Allowance', 'type' => 'earning', 'calculation_type' => 'fixed'],
            ['code' => 'TRANSPORT', 'name' => 'Transport Allowance', 'type' => 'earning', 'calculation_type' => 'fixed'],
            ['code' => 'FOOD', 'name' => 'Food Allowance', 'type' => 'earning', 'calculation_type' => 'fixed'],
            ['code' => 'OTHER_ALLOW', 'name' => 'Other Allowances', 'type' => 'earning', 'calculation_type' => 'fixed'],
            ['code' => 'PERF_BONUS', 'name' => 'Performance Bonus', 'type' => 'earning', 'calculation_type' => 'fixed', 'is_recurring' => false, 'is_prorated' => false],
            ['code' => 'FESTIVAL_BONUS', 'name' => 'Festival Bonus', 'type' => 'earning', 'calculation_type' => 'percentage_of_basic', 'is_recurring' => false, 'is_prorated' => false],
            ['code' => 'OTHER_EARN', 'name' => 'Other Earnings', 'type' => 'earning', 'calculation_type' => 'fixed', 'is_recurring' => false, 'is_prorated' => false],
            ['code' => 'TAX', 'name' => 'Tax Deduction', 'type' => 'deduction', 'calculation_type' => 'fixed', 'is_prorated' => false],
            ['code' => 'OTHER_DED', 'name' => 'Other Authorized Deductions', 'type' => 'deduction', 'calculation_type' => 'fixed', 'is_prorated' => false],
        ];

        foreach ($components as $component) {
            SalaryComponent::query()->firstOrCreate(['code' => $component['code']], $component + ['is_system' => true]);
        }
    }
}
