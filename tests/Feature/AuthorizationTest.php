<?php

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\Office;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

test('employees without management roles cannot open management pages', function (string $routeName) {
    $employee = employeeWithAccount();

    $this->actingAs($employee->user)->get(route($routeName))->assertForbidden();
})->with([
    'admin.dashboard', 'employees.index', 'attendance.index', 'payroll.index', 'settings.edit',
    'roles.index', 'users.index', 'audit.index', 'offices.index', 'reports.index', 'leave.balances.index',
]);

test('department managers only see employees of the departments they manage', function () {
    $manager = userWithRoles('department-manager');
    $mine = employeeWithAccount();
    $other = employeeWithAccount();
    $manager->managedDepartments()->attach($mine->department_id);
    $manager = $manager->fresh();

    $this->actingAs($manager)->get(route('employees.show', $mine))->assertOk();
    $this->actingAs($manager)->get(route('employees.show', $other))->assertForbidden();
    $this->actingAs($manager)->get(route('attendance.employee', $other))->assertForbidden();
    $this->actingAs($manager)->get(route('employees.index'))->assertSee($mine->full_name)->assertDontSee($other->full_name);
    $this->actingAs($manager)->get(route('employees.edit', $mine))->assertForbidden(); // no update permission
});

test('a user can hold multiple roles and receives the union of their permissions', function () {
    $user = userWithRoles(['department-manager', 'accounts-manager']);

    expect($user->hasPermission('leave.approve'))->toBeTrue()
        ->and($user->hasPermission('payroll.approve'))->toBeTrue()
        ->and($user->hasPermission('settings.manage'))->toBeFalse();
});

test('role permissions are configurable and changes are audited', function () {
    $admin = userWithRoles('super-admin');
    $role = Role::query()->where('slug', 'department-manager')->sole();
    $permission = Permission::query()->where('slug', 'reports.hr')->sole();

    $this->actingAs($admin)->putJson(route('roles.update', $role), [
        'name' => $role->name, 'permissions' => [...$role->permissions()->pluck('permissions.id')->all(), $permission->id],
    ])->assertOk();

    expect($role->fresh()->permissions->contains($permission))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'role.permissions_changed')->exists())->toBeTrue();
});

test('only a super admin can grant the super admin role and nobody can strip it from themselves', function () {
    $hr = userWithRoles(['hr-manager']);
    $hr->roles()->attach(Role::query()->where('slug', 'roles.manage')->value('id'));
    $target = User::factory()->create();
    $superAdminRole = Role::query()->where('slug', 'super-admin')->value('id');
    $usersManager = userWithRoles('hr-manager');

    $this->actingAs($usersManager)->putJson(route('users.update', $target), ['roles' => [$superAdminRole]])->assertUnprocessable();

    $admin = userWithRoles('super-admin');
    $this->actingAs($admin)->putJson(route('users.update', $admin), ['roles' => []])->assertUnprocessable();
});

test('sensitive bank details are masked and hidden from users without permission', function () {
    $employee = employeeWithAccount(['bank_account_number' => '1234567890', 'bank_name' => 'Demo Bank']);
    $manager = userWithRoles('department-manager');
    $manager->managedDepartments()->attach($employee->department_id);

    $this->actingAs($manager->fresh())->get(route('employees.show', $employee))->assertOk()->assertDontSee('Demo Bank')->assertDontSee('1234567890');
    $this->actingAs(userWithRoles('hr-manager'))->get(route('employees.show', $employee))->assertOk()->assertSee('••••••7890')->assertDontSee('1234567890');

    expect(DB::table('employees')->where('id', $employee->id)->value('bank_account_number'))->not->toContain('1234567890');
});

test('private employee documents are only downloadable by authorized users', function () {
    Storage::fake('local');
    $employee = employeeWithAccount();
    $hr = userWithRoles('hr-manager');

    $this->actingAs($hr)->post(route('employees.documents.store', $employee), [
        'title' => 'NID', 'document' => UploadedFile::fake()->create('nid.exe', 10),
    ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('document');

    $this->actingAs($hr)->post(route('employees.documents.store', $employee), [
        'title' => 'NID', 'document' => UploadedFile::fake()->create('nid.pdf', 10, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertOk();

    $document = EmployeeDocument::query()->sole();
    Storage::disk('local')->assertExists($document->path);
    expect($document->path)->not->toContain('public');

    $this->actingAs($employee->user->fresh())->get(route('employees.documents.download', [$employee, $document]))->assertOk();
    $this->actingAs(employeeWithAccount()->user)->get(route('employees.documents.download', [$employee, $document]))->assertForbidden();
    $this->actingAs($hr)->get(route('employees.documents.download', [$employee, $document]))->assertOk();
});

test('HR creates an employee with a generated ID, temporary password and joining history', function () {
    $hr = userWithRoles('hr-manager');
    $office = Office::factory()->create();
    $department = Department::factory()->create();

    $this->actingAs($hr)->postJson(route('employees.store'), [
        'full_name' => 'New Hire', 'email' => 'new.hire@example.com', 'department_id' => $department->id,
        'office_id' => $office->id, 'employment_type' => 'probationary', 'joining_date' => '2026-12-01', 'status' => 'active',
    ])->assertOk();

    $employee = Employee::query()->where('email', 'new.hire@example.com')->sole();
    expect($employee->employee_code)->toBe('EMP-0001')
        ->and($employee->user->must_change_password)->toBeTrue()
        ->and($employee->user->hasRole('employee'))->toBeTrue()
        ->and($employee->histories()->where('change_type', 'joined')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'Employee.created')->exists())->toBeTrue();

    $this->actingAs($hr)->postJson(route('employees.store'), [
        'full_name' => 'Second', 'email' => 'second@example.com', 'department_id' => $department->id,
        'office_id' => $office->id, 'employment_type' => 'permanent', 'joining_date' => '2026-12-01', 'status' => 'active',
    ])->assertOk();
    expect(Employee::query()->where('email', 'second@example.com')->value('employee_code'))->toBe('EMP-0002');
});

test('changing an employee email also changes their login username', function () {
    $employee = employeeWithAccount();
    $data = $employee->only(['full_name', 'department_id', 'office_id', 'joining_date']) + ['employment_type' => 'permanent', 'status' => 'active'];

    $this->actingAs(userWithRoles('hr-manager'))->putJson(route('employees.update', $employee), array_merge($data, [
        'email' => 'renamed@example.com', 'joining_date' => $employee->joining_date->toDateString(),
    ]))->assertOk();

    expect($employee->user->fresh()->email)->toBe('renamed@example.com');
});

test('employees with attendance history cannot be permanently deleted', function () {
    $employee = employeeWithAccount();
    Attendance::query()->create(['employee_id' => $employee->id, 'work_date' => '2026-11-01', 'status' => 'absent']);

    $this->actingAs(userWithRoles('hr-manager'))->deleteJson(route('employees.destroy', $employee))->assertUnprocessable();
    expect(Employee::query()->whereKey($employee->id)->exists())->toBeTrue();
});

test('resigning an employee deactivates their login and records history', function () {
    $employee = employeeWithAccount();
    $hr = userWithRoles('hr-manager');

    $this->actingAs($hr)->postJson(route('employees.change', $employee), [
        'change' => 'status', 'status' => 'resigned', 'effective_date' => '2026-12-01', 'remarks' => 'Resigned',
    ])->assertOk();

    expect($employee->user->fresh()->is_active)->toBeFalse()
        ->and($employee->fresh()->exit_date)->not->toBeNull()
        ->and($employee->histories()->where('change_type', 'status_change')->exists())->toBeTrue();
});

test('audit logs cannot be modified or deleted', function () {
    $log = app(AuditLogService::class)->log('test.action');

    expect(fn () => $log->update(['action' => 'tampered']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});

test('reports respect permissions and department scope', function () {
    $employee = employeeWithAccount();
    $hrOnly = userWithRoles('hr-manager');

    $this->actingAs($hrOnly)->get(route('reports.show', 'monthly-payroll'))->assertForbidden();
    $this->actingAs($hrOnly)->get(route('reports.export', ['monthly-payroll', 'csv']))->assertForbidden();
    $this->actingAs($hrOnly)->get(route('reports.show', 'employee-directory'))->assertOk()->assertSee($employee->full_name);

    $manager = userWithRoles('department-manager');
    $manager->managedDepartments()->attach(Department::factory()->create());
    $this->actingAs($manager->fresh())->get(route('reports.show', 'daily-attendance'))->assertOk()->assertDontSee($employee->full_name);
    $this->actingAs($manager->fresh())->get(route('reports.show', 'employee-directory'))->assertForbidden();
});

test('CSV exports neutralise spreadsheet formula injection', function () {
    employeeWithAccount(['full_name' => '=HYPERLINK("http://evil")']);

    $csv = $this->actingAs(userWithRoles('hr-manager'))->get(route('reports.export', ['employee-directory', 'csv']))->streamedContent();

    expect($csv)->toContain("'=HYPERLINK");
});

test('user-provided text is escaped in rendered pages', function () {
    $employee = employeeWithAccount(['full_name' => '<script>alert(1)</script>']);

    $this->actingAs(userWithRoles('hr-manager'))->get(route('employees.index'))
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});
