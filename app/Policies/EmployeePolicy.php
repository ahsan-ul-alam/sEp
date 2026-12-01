<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;

class EmployeePolicy
{
    public function view(User $user, Employee $employee): bool
    {
        return $user->isEmployee($employee)
            || ($user->hasPermission('employees.view') && $user->canAccessEmployee($employee));
    }

    public function update(User $user, Employee $employee): bool
    {
        return $user->hasPermission('employees.update') && $user->canAccessEmployee($employee);
    }

    public function viewSensitive(User $user, Employee $employee): bool
    {
        return $user->isEmployee($employee)
            || ($user->hasPermission('employees.view_sensitive') && $user->canAccessEmployee($employee));
    }

    public function viewDocuments(User $user, Employee $employee): bool
    {
        return $user->isEmployee($employee)
            || (($user->hasPermission('employees.documents') || $user->hasPermission('employees.view_sensitive')) && $user->canAccessEmployee($employee));
    }

    public function manageDocuments(User $user, Employee $employee): bool
    {
        return $user->hasPermission('employees.documents') && $user->canAccessEmployee($employee);
    }

    public function viewAttendance(User $user, Employee $employee): bool
    {
        return $user->isEmployee($employee)
            || ($user->hasPermission('attendance.view') && $user->canAccessEmployee($employee));
    }

    public function viewSalary(User $user, Employee $employee): bool
    {
        return ($user->hasPermission('salary.manage') || $user->hasPermission('payroll.view')) && $user->canAccessEmployee($employee);
    }

    public function delete(User $user, Employee $employee): bool
    {
        return $user->hasPermission('employees.delete') && $user->canAccessEmployee($employee) && ! $user->isEmployee($employee);
    }
}
