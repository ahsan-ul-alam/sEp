<?php

use App\Models\Application;
use App\Models\ApplicationType;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Office;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\Role;
use App\Models\SalaryAdvance;
use App\Models\SalaryAdvanceRecovery;
use App\Models\SalaryPayment;
use App\Models\Shift;
use App\Models\User;
use App\Services\ApplicationWorkflowService;
use App\Services\SalaryStructureService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(fn () => $this->admin = userWithRoles('super-admin'));

function forceBulk(string $resource, array $ids, $user = null): TestResponse
{
    return test()->actingAs($user ?? test()->admin)->postJson(route('bulk.handle', $resource), ['ids' => $ids, 'action' => 'delete']);
}

/**
 * An employee with attendance, leave, an application with a file, a document and paid payroll.
 */
function employeeWithFullHistory(): Employee
{
    Storage::fake('local');
    $employee = employeeWithAccount();
    $hr = userWithRoles('hr-manager');

    Attendance::query()->create(['employee_id' => $employee->id, 'work_date' => '2026-11-02', 'status' => 'present']);
    $type = LeaveType::factory()->create();
    LeaveBalance::query()->create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => 2026, 'entitled' => 10]);
    LeaveRequest::query()->create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'start_date' => '2026-11-03', 'end_date' => '2026-11-03', 'days' => 1, 'reason' => 'x', 'status' => 'approved']);
    app(ApplicationWorkflowService::class)->submit($employee, ApplicationType::query()->where('code', 'general')->sole(), ['subject' => 'Hi'], [], [UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')], $employee->user);
    $employee->documents()->create(['title' => 'NID', 'path' => UploadedFile::fake()->create('n.pdf', 5)->store('docs', 'local'), 'original_name' => 'n.pdf', 'mime_type' => 'application/pdf', 'size' => 5]);

    app(SalaryStructureService::class)->create($employee, '2024-01-01', 3000000, [], test()->admin, 'initial', 'x');
    $period = PayrollPeriod::query()->firstOrCreate(['year' => 2026, 'month' => 11], ['start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'status' => 'approved']);
    $payroll = Payroll::query()->create(['payroll_period_id' => $period->id, 'employee_id' => $employee->id, 'payslip_number' => 'PS-'.$employee->id, 'snapshot' => [], 'net_salary' => 1000, 'paid_amount' => 1000]);
    SalaryPayment::query()->create(['payroll_id' => $payroll->id, 'amount' => 1000, 'paid_on' => '2026-11-30', 'method' => 'cash', 'recorded_by' => $hr->id]);
    $advance = SalaryAdvance::query()->create(['employee_id' => $employee->id, 'amount' => 5000, 'installment_amount' => 1000, 'recovered_amount' => 1000, 'recovery_start_period' => '2026-11']);
    SalaryAdvanceRecovery::query()->create(['salary_advance_id' => $advance->id, 'payroll_id' => $payroll->id, 'amount' => 1000]);

    return $employee;
}

test('super admin bulk delete removes employees with full history, their login and files — nothing is skipped', function () {
    $employee = employeeWithFullHistory();
    $second = employeeWithFullHistory();
    $userIds = [$employee->user_id, $second->user_id];

    forceBulk('employees', [$employee->id, $second->id])->assertOk()->assertJson(['done' => 2, 'skipped' => []]);

    expect(Employee::query()->count())->toBe(0)
        ->and(User::query()->whereIn('id', $userIds)->exists())->toBeFalse()
        ->and(Attendance::query()->count())->toBe(0)
        ->and(LeaveRequest::query()->count())->toBe(0)
        ->and(Application::query()->count())->toBe(0)
        ->and(Payroll::query()->count())->toBe(0)
        ->and(SalaryPayment::query()->count())->toBe(0)
        ->and(SalaryAdvance::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([])
        ->and(AuditLog::query()->where('action', 'force_deleted')->count())->toBe(2); // one entry per selected employee (their login is removed with them)
});

test('the single employee delete button also force-deletes for super admin', function () {
    $employee = employeeWithFullHistory();

    $this->actingAs($this->admin)->deleteJson(route('employees.destroy', $employee))->assertOk();

    expect(Employee::query()->whereKey($employee->id)->exists())->toBeFalse();
});

test('super admin deletes configuration that is still in use; employees are kept and unassigned', function () {
    $employee = employeeWithAccount();
    $shift = Shift::factory()->create();
    $employee->shiftAssignments()->create(['shift_id' => $shift->id, 'effective_from' => '2026-01-01']);
    $leaveType = LeaveType::factory()->create();
    LeaveBalance::query()->create(['employee_id' => $employee->id, 'leave_type_id' => $leaveType->id, 'year' => 2026, 'entitled' => 5]);

    forceBulk('departments', [$employee->department_id])->assertJson(['done' => 1, 'skipped' => []]);
    forceBulk('offices', [$employee->office_id])->assertJson(['done' => 1, 'skipped' => []]);
    forceBulk('shifts', [$shift->id])->assertJson(['done' => 1, 'skipped' => []]);
    forceBulk('leave-types', [$leaveType->id])->assertJson(['done' => 1, 'skipped' => []]);
    forceBulk('roles', [Role::query()->where('slug', 'hr-manager')->value('id')])->assertJson(['done' => 1, 'skipped' => []]);

    $employee->refresh();
    expect($employee->exists)->toBeTrue()
        ->and($employee->department_id)->toBeNull()
        ->and($employee->office_id)->toBeNull()
        ->and(Department::query()->count())->toBe(0)
        ->and(Office::query()->count())->toBe(0)
        ->and(LeaveBalance::query()->count())->toBe(0);
});

test('super admin can delete approved payroll periods and recoveries are reversed', function () {
    $employee = employeeWithFullHistory();
    $period = PayrollPeriod::query()->sole();

    forceBulk('payroll-periods', [$period->id])->assertJson(['done' => 1, 'skipped' => []]);

    expect(PayrollPeriod::query()->count())->toBe(0)
        ->and(SalaryPayment::query()->count())->toBe(0)
        ->and(SalaryAdvance::query()->where('employee_id', $employee->id)->sole()->recovered_amount)->toBe(0);
});

test('super admin can delete attendance records and approved leave restores the balance', function () {
    $employee = employeeWithFullHistory();
    LeaveBalance::query()->update(['used' => 1]);

    forceBulk('attendances', Attendance::query()->pluck('id')->all())->assertJsonPath('done', 1);
    forceBulk('leave-requests', LeaveRequest::query()->pluck('id')->all())->assertJsonPath('done', 1);

    expect(Attendance::query()->count())->toBe(0)
        ->and((float) LeaveBalance::query()->sole()->used)->toBe(0.0);
});

test('only the self-protection guards remain: own account, super admin role, last super admin', function () {
    $superRole = Role::query()->where('slug', 'super-admin')->value('id');

    forceBulk('users', [$this->admin->id])->assertJsonPath('done', 0);
    forceBulk('roles', [$superRole])->assertJsonPath('done', 0);

    $otherAdmin = userWithRoles('super-admin');
    forceBulk('users', [$otherAdmin->id])->assertJsonPath('done', 1); // another admin remains (the actor)
    expect(User::query()->find($this->admin->id))->not->toBeNull();
});

test('non super admins cannot use super-admin-only deletes', function () {
    $period = PayrollPeriod::query()->create(['year' => 2026, 'month' => 10, 'start_date' => '2026-10-01', 'end_date' => '2026-10-31', 'status' => 'draft']);

    forceBulk('payroll-periods', [$period->id], userWithRoles('accounts-manager'))->assertForbidden();
    forceBulk('attendances', [1], userWithRoles('hr-manager'))->assertForbidden();

    $this->actingAs(userWithRoles('accounts-manager'))->get(route('payroll.index'))->assertDontSee('Permanently delete');
    $this->actingAs($this->admin)->get(route('payroll.index'))->assertSee('Permanently delete');
});

test('the audit log can still never be deleted', function () {
    $this->actingAs($this->admin)->postJson(route('bulk.handle', 'audit-logs'), ['ids' => [1], 'action' => 'delete'])->assertNotFound();
});
