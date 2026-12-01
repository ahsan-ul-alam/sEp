<?php

namespace App\Support;

/**
 * Catalogue of granular permissions and the default role mapping.
 *
 * Permissions are stored in the database (and can be re-assigned to roles through the UI);
 * this class is the source used by the seeder and for registering Gate abilities.
 */
final class Permissions
{
    public const SUPER_ADMIN = 'super-admin';

    public const HR_MANAGER = 'hr-manager';

    public const ACCOUNTS_MANAGER = 'accounts-manager';

    public const DEPARTMENT_MANAGER = 'department-manager';

    public const EMPLOYEE = 'employee';

    /**
     * @return array<string, array{name: string, group: string}>
     */
    public static function all(): array
    {
        return [
            'dashboard.admin' => ['name' => 'View management dashboard', 'group' => 'Dashboard'],

            'employees.view' => ['name' => 'View employees', 'group' => 'Employees'],
            'employees.create' => ['name' => 'Create employees', 'group' => 'Employees'],
            'employees.update' => ['name' => 'Update employees, transfers and status', 'group' => 'Employees'],
            'employees.delete' => ['name' => 'Delete employees without history', 'group' => 'Employees'],
            'employees.view_sensitive' => ['name' => 'View sensitive personal and bank information', 'group' => 'Employees'],
            'employees.documents' => ['name' => 'Manage employee documents', 'group' => 'Employees'],
            'scope.all_departments' => ['name' => 'Access records of all departments', 'group' => 'Employees'],

            'departments.manage' => ['name' => 'Manage departments', 'group' => 'Organization'],
            'designations.manage' => ['name' => 'Manage designations', 'group' => 'Organization'],
            'offices.manage' => ['name' => 'Manage offices and branches', 'group' => 'Organization'],
            'office_networks.manage' => ['name' => 'Manage authorized office networks', 'group' => 'Organization'],
            'shifts.manage' => ['name' => 'Manage shifts and assignments', 'group' => 'Organization'],
            'holidays.manage' => ['name' => 'Manage holiday calendar', 'group' => 'Organization'],

            'attendance.view' => ['name' => 'View attendance records', 'group' => 'Attendance'],
            'attendance.correct' => ['name' => 'Record manual attendance adjustments', 'group' => 'Attendance'],
            'attendance.approve' => ['name' => 'Approve attendance corrections, remote work and overtime', 'group' => 'Attendance'],

            'leave.manage' => ['name' => 'Manage leave types and balances', 'group' => 'Leave'],
            'leave.approve' => ['name' => 'Approve leave applications', 'group' => 'Leave'],

            'applications.view_all' => ['name' => 'View applications of accessible employees', 'group' => 'Applications'],
            'applications.review' => ['name' => 'Review and comment on applications', 'group' => 'Applications'],
            'applications.approve' => ['name' => 'Approve general applications', 'group' => 'Applications'],
            'applications.view_confidential' => ['name' => 'View confidential applications (grievances)', 'group' => 'Applications'],
            'applications.manage_types' => ['name' => 'Configure application types', 'group' => 'Applications'],
            'applications.execute' => ['name' => 'Execute approved promotions, increments and changes', 'group' => 'Applications'],

            'salary.manage' => ['name' => 'Manage salary components, structures and advances', 'group' => 'Payroll'],
            'payroll.view' => ['name' => 'View payroll', 'group' => 'Payroll'],
            'payroll.prepare' => ['name' => 'Prepare and calculate payroll', 'group' => 'Payroll'],
            'payroll.approve' => ['name' => 'Approve payroll', 'group' => 'Payroll'],
            'payroll.pay' => ['name' => 'Record salary payments', 'group' => 'Payroll'],
            'payroll.publish' => ['name' => 'Publish payslips', 'group' => 'Payroll'],

            'notices.manage' => ['name' => 'Manage notices and announcements', 'group' => 'Communication'],

            'reports.attendance' => ['name' => 'View attendance reports', 'group' => 'Reports'],
            'reports.hr' => ['name' => 'View HR reports', 'group' => 'Reports'],
            'reports.payroll' => ['name' => 'View payroll reports', 'group' => 'Reports'],

            'settings.manage' => ['name' => 'Manage system settings', 'group' => 'System'],
            'roles.manage' => ['name' => 'Manage roles and permissions', 'group' => 'System'],
            'users.manage' => ['name' => 'Manage user accounts and role assignments', 'group' => 'System'],
            'audit.view' => ['name' => 'View audit logs', 'group' => 'System'],
        ];
    }

    /**
     * @return array<string, array{name: string, description: string, permissions: array<int, string>}>
     */
    public static function defaultRoles(): array
    {
        $all = array_keys(self::all());

        return [
            self::SUPER_ADMIN => [
                'name' => 'Super Admin',
                'description' => 'Full operational authority.',
                'permissions' => $all,
            ],
            self::HR_MANAGER => [
                'name' => 'HR Manager',
                'description' => 'Manages employees, attendance, leave, applications and notices.',
                'permissions' => [
                    'dashboard.admin', 'employees.view', 'employees.create', 'employees.update', 'employees.delete',
                    'employees.view_sensitive', 'employees.documents', 'scope.all_departments',
                    'departments.manage', 'designations.manage', 'offices.manage', 'office_networks.manage',
                    'shifts.manage', 'holidays.manage', 'attendance.view', 'attendance.correct', 'attendance.approve',
                    'leave.manage', 'leave.approve', 'applications.view_all', 'applications.review',
                    'applications.approve', 'applications.view_confidential', 'applications.manage_types',
                    'applications.execute', 'notices.manage', 'reports.attendance', 'reports.hr', 'payroll.view',
                    'users.manage', 'audit.view',
                ],
            ],
            self::ACCOUNTS_MANAGER => [
                'name' => 'Accounts Manager',
                'description' => 'Prepares payroll, records payments and manages salary structures.',
                'permissions' => [
                    'dashboard.admin', 'employees.view', 'employees.view_sensitive', 'scope.all_departments',
                    'attendance.view', 'applications.view_all', 'applications.review', 'applications.approve',
                    'salary.manage', 'payroll.view', 'payroll.prepare', 'payroll.approve', 'payroll.pay',
                    'payroll.publish', 'reports.payroll', 'reports.attendance',
                ],
            ],
            self::DEPARTMENT_MANAGER => [
                'name' => 'Department Manager',
                'description' => 'Oversees employees of the departments they manage.',
                'permissions' => [
                    'dashboard.admin', 'employees.view', 'attendance.view', 'attendance.approve', 'leave.approve',
                    'applications.view_all', 'applications.review', 'applications.approve', 'reports.attendance',
                ],
            ],
            self::EMPLOYEE => [
                'name' => 'Employee',
                'description' => 'Self-service access to own records.',
                'permissions' => [],
            ],
        ];
    }
}
