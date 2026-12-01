<?php

use App\Enums\AttendanceStatus;
use App\Enums\LeaveRequestStatus;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    travelToLocal('2026-12-07 10:00:00'); // Monday; Friday & Saturday are weekly off days.
    $this->leaveType = LeaveType::factory()->create(['annual_entitlement' => 10]);
    $this->employee = employeeWithAccount();
});

function applyLeave(array $overrides = []): TestResponse
{
    return test()->actingAs(test()->employee->user->fresh())->postJson(route('my.leave.store'), array_merge([
        'leave_type_id' => test()->leaveType->id,
        'start_date' => '2026-12-09',
        'end_date' => '2026-12-09',
        'day_part' => 'full',
        'reason' => 'Family event',
    ], $overrides));
}

test('leave days exclude weekly off days and holidays', function () {
    Holiday::factory()->create(['start_date' => '2026-12-13', 'end_date' => '2026-12-13']);

    // Thu 10, (Fri 11, Sat 12 off), Sun 13 holiday, Mon 14 => 2 days.
    applyLeave(['start_date' => '2026-12-10', 'end_date' => '2026-12-14'])->assertOk();

    expect((float) LeaveRequest::query()->sole()->days)->toBe(2.0);
});

test('the leave preview endpoint returns chargeable days', function () {
    $this->actingAs($this->employee->user)->postJson(route('my.leave.preview'), ['start_date' => '2026-12-10', 'end_date' => '2026-12-14', 'day_part' => 'full'])
        ->assertOk()->assertJson(['days' => 3]);
});

test('half-day leave counts half a day and must be a single day', function () {
    applyLeave(['day_part' => 'first_half'])->assertOk();
    expect((float) LeaveRequest::query()->sole()->days)->toBe(0.5);

    applyLeave(['start_date' => '2026-12-15', 'end_date' => '2026-12-16', 'day_part' => 'second_half'])
        ->assertUnprocessable()->assertJsonValidationErrors('day_part');
});

test('overlapping leave requests are rejected', function () {
    applyLeave(['start_date' => '2026-12-08', 'end_date' => '2026-12-10'])->assertOk();

    applyLeave(['start_date' => '2026-12-10', 'end_date' => '2026-12-14'])
        ->assertUnprocessable()->assertJsonValidationErrors('start_date');
});

test('a request exceeding the available balance (including pending days) is rejected', function () {
    $this->leaveType->update(['annual_entitlement' => 3]);

    applyLeave(['start_date' => '2026-12-08', 'end_date' => '2026-12-09'])->assertOk(); // 2 days pending
    applyLeave(['start_date' => '2026-12-14', 'end_date' => '2026-12-15'])->assertUnprocessable()->assertJsonValidationErrors('leave_type_id');
    applyLeave(['start_date' => '2026-12-14', 'end_date' => '2026-12-14'])->assertOk();
});

test('unpaid leave allows a negative balance when the policy permits it', function () {
    $unpaid = LeaveType::query()->where('code', 'UL')->firstOrFail();

    applyLeave(['leave_type_id' => $unpaid->id, 'start_date' => '2026-12-08', 'end_date' => '2026-12-10'])->assertOk();

    expect((float) LeaveRequest::query()->sole()->days)->toBe(3.0);
});

test('leave types requiring a document reject requests without one', function () {
    $this->leaveType->update(['requires_document' => true, 'document_required_after_days' => 1]);

    applyLeave(['start_date' => '2026-12-08', 'end_date' => '2026-12-09'])->assertUnprocessable()->assertJsonValidationErrors('attachment');
    applyLeave()->assertOk(); // 1 day is not longer than the threshold
});

test('approval consumes the balance and marks past attendance as on leave', function () {
    applyLeave(['start_date' => '2026-12-07', 'end_date' => '2026-12-08'])->assertOk();
    $request = LeaveRequest::query()->sole();

    $this->actingAs(userWithRoles('hr-manager'))->postJson(route('applications.approve', $request->application))->assertOk();

    $balance = LeaveBalance::query()->where(['employee_id' => $this->employee->id, 'leave_type_id' => $this->leaveType->id])->sole();
    expect($request->fresh()->status)->toBe(LeaveRequestStatus::Approved)
        ->and((float) $balance->used)->toBe(2.0)
        ->and($balance->available())->toBe(8.0)
        ->and(Attendance::query()->where('employee_id', $this->employee->id)->whereDate('work_date', '2026-12-07')->sole()->status)->toBe(AttendanceStatus::OnLeave)
        ->and(Attendance::query()->whereDate('work_date', '2026-12-08')->exists())->toBeFalse()
        ->and($balance->transactions()->where('type', 'usage')->exists())->toBeTrue();
});

test('rejection requires a reason and does not consume balance', function () {
    applyLeave()->assertOk();
    $request = LeaveRequest::query()->sole();
    $hr = userWithRoles('hr-manager');

    $this->actingAs($hr)->postJson(route('applications.reject', $request->application), ['remarks' => ''])->assertUnprocessable();
    $this->actingAs($hr)->postJson(route('applications.reject', $request->application), ['remarks' => 'Busy period'])->assertOk();

    expect($request->fresh()->status)->toBe(LeaveRequestStatus::Rejected)
        ->and((float) LeaveBalance::query()->sole()->used)->toBe(0.0);
});

test('employees without approval permission cannot approve leave', function () {
    applyLeave()->assertOk();
    $request = LeaveRequest::query()->sole();
    $colleague = employeeWithAccount();

    $this->actingAs($colleague->user)->postJson(route('applications.approve', $request->application))->assertForbidden();
    expect($request->fresh()->status)->toBe(LeaveRequestStatus::Pending);
});

test('an approver cannot approve their own leave', function () {
    $hr = userWithRoles('hr-manager', true);
    $this->employee = $hr->employee;

    applyLeave()->assertOk();
    $request = LeaveRequest::query()->sole();

    $this->actingAs($hr)->postJson(route('applications.approve', $request->application))->assertForbidden();
    expect($request->fresh()->status)->toBe(LeaveRequestStatus::Pending);
});

test('department managers only approve leave for their own departments', function () {
    applyLeave()->assertOk();
    $request = LeaveRequest::query()->sole();
    $request->application->update(['approval_flow' => [['type' => 'department_manager', 'role_id' => null, 'label' => 'Manager']]]);
    $request->application->approvals()->delete();
    $request->application->approvals()->create(['cycle' => 1, 'step' => 1, 'approver_type' => 'department_manager', 'status' => 'pending']);

    $otherManager = userWithRoles('department-manager');
    $otherManager->managedDepartments()->attach(Department::factory()->create());
    $ownManager = userWithRoles('department-manager');
    $ownManager->managedDepartments()->attach($this->employee->department_id);

    $this->actingAs($otherManager->fresh())->postJson(route('applications.approve', $request->application))->assertForbidden();
    $this->actingAs($ownManager->fresh())->postJson(route('applications.approve', $request->application))->assertOk();
});

test('cancelling approved leave restores the balance', function () {
    applyLeave(['start_date' => '2026-12-14', 'end_date' => '2026-12-14'])->assertOk();
    $request = LeaveRequest::query()->sole();
    $hr = userWithRoles('hr-manager');
    $this->actingAs($hr)->postJson(route('applications.approve', $request->application))->assertOk();

    $this->actingAs($this->employee->user->fresh())->postJson(route('my.leave.cancellation', $request), ['reason' => 'Plans changed'])->assertOk();
    $this->actingAs($hr)->postJson(route('leave.requests.cancel', $request), ['reason' => 'Approved cancellation'])->assertOk();

    expect($request->fresh()->status)->toBe(LeaveRequestStatus::Cancelled)
        ->and((float) LeaveBalance::query()->sole()->used)->toBe(0.0);
});

test('yearly allocation carries forward within the cap and is idempotent', function () {
    $this->leaveType->update(['carry_forward_enabled' => true, 'max_carry_forward' => 5, 'annual_entitlement' => 10]);
    LeaveBalance::query()->create(['employee_id' => $this->employee->id, 'leave_type_id' => $this->leaveType->id, 'year' => 2026, 'entitled' => 10, 'used' => 2]);

    $this->artisan('leave:allocate', ['--year' => 2027])->assertSuccessful();
    $this->artisan('leave:allocate', ['--year' => 2027])->assertSuccessful();

    $new = LeaveBalance::query()->where(['employee_id' => $this->employee->id, 'leave_type_id' => $this->leaveType->id, 'year' => 2027])->sole();
    $old = LeaveBalance::query()->where(['employee_id' => $this->employee->id, 'leave_type_id' => $this->leaveType->id, 'year' => 2026])->sole();

    expect((float) $new->carried_forward)->toBe(5.0)
        ->and($new->available())->toBe(15.0)
        ->and((float) $old->expired)->toBe(3.0)
        ->and($old->available())->toBe(0.0);
});

test('HR can adjust balances with a reason and the change is audited', function () {
    $balance = LeaveBalance::query()->create(['employee_id' => $this->employee->id, 'leave_type_id' => $this->leaveType->id, 'year' => 2026, 'entitled' => 10]);

    $this->actingAs(userWithRoles('hr-manager'))->postJson(route('leave.balances.adjust', $balance), ['days' => 1.5, 'remarks' => 'Comp off'])->assertOk();

    expect($balance->fresh()->available())->toBe(11.5)
        ->and(AuditLog::query()->where('action', 'leave_balance.adjusted')->exists())->toBeTrue();
});
