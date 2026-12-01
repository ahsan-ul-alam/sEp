<?php

use App\Enums\ApplicationStatus;
use App\Enums\EmploymentStatus;
use App\Models\Application;
use App\Models\ApplicationType;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Permission;
use App\Models\Role;
use App\Services\ApplicationWorkflowService;
use App\Services\NotificationService;
use Illuminate\Testing\TestResponse;

function bulk(string $resource, array $ids, string $action, array $values = [], $user = null): TestResponse
{
    return test()->actingAs($user ?? userWithRoles('super-admin'))
        ->postJson(route('bulk.handle', $resource), ['ids' => $ids, 'action' => $action, 'values' => $values]);
}

test('bulk status change updates every selected employee and records history', function () {
    $employees = collect([employeeWithAccount(), employeeWithAccount(), employeeWithAccount()]);

    bulk('employees', $employees->pluck('id')->all(), 'status', ['status' => 'suspended'])
        ->assertOk()->assertJson(['done' => 3, 'skipped' => []]);

    $employees->each(function (Employee $e) {
        expect($e->fresh()->status)->toBe(EmploymentStatus::Suspended)
            ->and($e->histories()->where('change_type', 'status_change')->exists())->toBeTrue();
    });
    expect(AuditLog::query()->where('action', 'bulk.employees.status')->exists())->toBeTrue();
});

test('for non super admins, bulk delete removes only employees without history and reports the rest', function () {
    $clean = employeeWithAccount();
    $withHistory = employeeWithAccount();
    Attendance::query()->create(['employee_id' => $withHistory->id, 'work_date' => '2026-11-02', 'status' => 'absent']);

    $response = bulk('employees', [$clean->id, $withHistory->id], 'delete', [], userWithRoles('hr-manager'))->assertOk();

    expect($response->json('done'))->toBe(1)
        ->and($response->json('skipped.0.id'))->toBe($withHistory->id)
        ->and(Employee::query()->whereKey($clean->id)->exists())->toBeFalse()
        ->and(Employee::query()->whereKey($withHistory->id)->exists())->toBeTrue();
});

test('bulk input values are validated', function () {
    $employee = employeeWithAccount();

    bulk('employees', [$employee->id], 'status', ['status' => 'not-a-status'])->assertUnprocessable()->assertJsonValidationErrors('values.status');
    bulk('employees', [$employee->id], 'status')->assertUnprocessable();
    bulk('employees', [$employee->id], 'explode')->assertUnprocessable()->assertJsonValidationErrors('action');
    bulk('employees', [], 'status', ['status' => 'active'])->assertUnprocessable()->assertJsonValidationErrors('ids');
});

test('bulk actions require the resource and action permissions', function () {
    $employee = employeeWithAccount();

    bulk('employees', [$employee->id], 'status', ['status' => 'inactive'], employeeWithAccount()->user)->assertForbidden();
    bulk('employees', [$employee->id], 'delete', [], userWithRoles('accounts-manager'))->assertForbidden();
    bulk('payrolls', [1], 'pay', [], userWithRoles('hr-manager'))->assertForbidden();
    bulk('unknown-resource', [1], 'delete')->assertNotFound();

    expect($employee->fresh()->status)->toBe(EmploymentStatus::Active);
});

test('department managers cannot bulk-touch employees outside their departments', function () {
    $manager = userWithRoles('department-manager');
    $role = Role::query()->create(['name' => 'Scoped editor', 'slug' => 'scoped-editor']);
    $role->permissions()->attach(Permission::query()->whereIn('slug', ['employees.view', 'employees.update'])->pluck('id'));
    $manager->roles()->attach($role);
    $mine = employeeWithAccount();
    $other = employeeWithAccount();
    $manager->managedDepartments()->attach($mine->department_id);

    $response = bulk('employees', [$mine->id, $other->id], 'status', ['status' => 'inactive'], $manager->fresh())->assertOk();

    expect($response->json('done'))->toBe(1)
        ->and($response->json('skipped.0.reason'))->toBe('Not found or not accessible.')
        ->and($other->fresh()->status)->toBe(EmploymentStatus::Active);
});

test('a user cannot bulk-change their own employment record', function () {
    $hr = userWithRoles('hr-manager', true);

    $response = bulk('employees', [$hr->employee->id], 'status', ['status' => 'terminated'], $hr)->assertOk();

    expect($response->json('done'))->toBe(0)
        ->and($hr->employee->fresh()->status)->toBe(EmploymentStatus::Active);
});

test('for non super admins, bulk delete of departments skips those with employees', function () {
    $empty = Department::factory()->create();
    $used = employeeWithAccount()->department;

    bulk('departments', [$empty->id, $used->id], 'delete', [], userWithRoles('hr-manager'))->assertOk()->assertJsonPath('done', 1);

    expect(Department::query()->whereKey($empty->id)->exists())->toBeFalse()
        ->and(Department::query()->whereKey($used->id)->exists())->toBeTrue();
});

test('bulk deactivate and delete work for simple configuration lists', function () {
    $types = LeaveType::factory()->count(2)->create();
    bulk('leave-types', $types->pluck('id')->all(), 'deactivate')->assertJsonPath('done', 2);
    expect(LeaveType::query()->whereKey($types->pluck('id'))->where('is_active', false)->count())->toBe(2);

    $holidays = Holiday::factory()->count(3)->create();
    bulk('holidays', $holidays->pluck('id')->all(), 'delete')->assertJsonPath('done', 3);
    expect(Holiday::query()->count())->toBe(0);
});

test('bulk approve processes only applications awaiting the user and never their own', function () {
    $type = ApplicationType::factory()->create(['approver_role_id' => Role::query()->where('slug', 'hr-manager')->value('id')]);
    $hr = userWithRoles('hr-manager', true);
    $workflow = app(ApplicationWorkflowService::class);
    $others = collect([employeeWithAccount(), employeeWithAccount()])
        ->map(fn ($e) => $workflow->submit($e, $type, ['subject' => 'Request'], [], [], $e->user));
    $own = $workflow->submit($hr->employee, $type, ['subject' => 'Mine'], [], [], $hr);

    $response = bulk('applications', [...$others->pluck('id')->all(), $own->id], 'approve', [], $hr)->assertOk();

    expect($response->json('done'))->toBe(2)
        ->and(Application::query()->where('status', ApplicationStatus::Approved)->count())->toBe(2)
        ->and($own->fresh()->status)->toBe(ApplicationStatus::Submitted);
});

test('bulk reject requires a reason', function () {
    $type = ApplicationType::factory()->create(['approver_role_id' => Role::query()->where('slug', 'hr-manager')->value('id')]);
    $employee = employeeWithAccount();
    $application = app(ApplicationWorkflowService::class)->submit($employee, $type, ['subject' => 'x'], [], [], $employee->user);
    $hr = userWithRoles('hr-manager');

    bulk('applications', [$application->id], 'reject', [], $hr)->assertUnprocessable();
    bulk('applications', [$application->id], 'reject', ['remarks' => 'Out of budget'], $hr)->assertJsonPath('done', 1);

    expect($application->fresh()->status)->toBe(ApplicationStatus::Rejected);
});

test('bulk leave balance adjustment is applied and audited per balance', function () {
    $type = LeaveType::factory()->create();
    $balances = collect([employeeWithAccount(), employeeWithAccount()])
        ->map(fn ($e) => LeaveBalance::query()->create(['employee_id' => $e->id, 'leave_type_id' => $type->id, 'year' => 2026, 'entitled' => 10]));

    bulk('leave-balances', $balances->pluck('id')->all(), 'adjust', ['days' => '1.5', 'remarks' => 'Year-end bonus leave'])->assertJsonPath('done', 2);
    bulk('leave-balances', $balances->pluck('id')->all(), 'adjust', ['days' => '0.3', 'remarks' => 'Bad'])->assertJsonPath('done', 0);

    expect($balances->map(fn ($b) => $b->fresh()->available())->all())->toBe([11.5, 11.5])
        ->and(AuditLog::query()->where('action', 'leave_balance.adjusted')->count())->toBe(2);
});

test('users can bulk mark and delete only their own notifications', function () {
    $user = employeeWithAccount()->user;
    $other = employeeWithAccount()->user;
    $service = app(NotificationService::class);
    $service->send($user, 't', 'A', 'a');
    $service->send($user, 't', 'B', 'b');
    $service->send($other, 't', 'C', 'c');
    $mine = $user->notifications()->pluck('id')->all();
    $theirs = $other->notifications()->pluck('id')->all();

    $this->actingAs($user)->postJson(route('notifications.bulk'), ['ids' => [...$mine, ...$theirs], 'action' => 'mark_read'])->assertJsonPath('done', 2);
    $this->actingAs($user)->postJson(route('notifications.bulk'), ['ids' => [...$mine, ...$theirs], 'action' => 'delete'])->assertJsonPath('done', 2);

    expect($user->notifications()->count())->toBe(0)
        ->and($other->notifications()->whereNull('read_at')->count())->toBe(1);
});

test('the bulk bar only offers actions the user is permitted to run', function () {
    employeeWithAccount();

    $this->actingAs(userWithRoles('super-admin'))->get(route('employees.index'))->assertSee('Change status')->assertSee(route('bulk.handle', 'employees'), false);
    $this->actingAs(userWithRoles('department-manager'))->get(route('employees.index'))->assertOk()->assertDontSee('Change status');
});
