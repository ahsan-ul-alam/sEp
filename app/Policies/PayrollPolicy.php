<?php

namespace App\Policies;

use App\Models\Payroll;
use App\Models\User;

class PayrollPolicy
{
    /**
     * Employees may only see their own payslips, and only once published.
     */
    public function viewPayslip(User $user, Payroll $payroll): bool
    {
        $payroll->loadMissing('employee');

        if ($payroll->employee->user_id === $user->id) {
            return $payroll->published_at !== null;
        }

        return $user->hasPermission('payroll.view') && $user->canAccessEmployee($payroll->employee);
    }

    public function viewOwn(User $user, Payroll $payroll): bool
    {
        $payroll->loadMissing('employee');

        return $payroll->employee->user_id === $user->id && $payroll->published_at !== null;
    }
}
