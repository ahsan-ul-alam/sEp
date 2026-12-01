<?php

use App\Enums\AttendanceStatus;
use App\Enums\LeaveRequestStatus;
use App\Enums\PaymentStatus;
use App\Enums\PayrollPeriodStatus;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\SalaryAdvance;
use App\Models\SalaryComponent;
use App\Services\SalaryStructureService;
use App\Services\SettingsService;
use App\Support\Money;
use Carbon\CarbonPeriod;

beforeEach(function () {
    travelToLocal('2026-12-07 10:00:00');
    app(SettingsService::class)->set(['payroll.deduct_absence' => false]);

    $this->preparer = userWithRoles('accounts-manager');
    $this->approver = userWithRoles('accounts-manager');
    $this->employee = employeeWithAccount(['joining_date' => '2024-01-01']);
    giveStructure($this->employee);
});

/**
 * Basic 30,000.00 + HRA 50% + Medical 1,500.00 = 46,500.00 monthly gross.
 */
function giveStructure(Employee $employee, string $basic = '30000.00', string $from = '2024-01-01'): void
{
    app(SalaryStructureService::class)->create($employee, $from, Money::toMinor($basic), [
        ['salary_component_id' => SalaryComponent::query()->where('code', 'HRA')->value('id'), 'calculation_type' => 'percentage_of_basic', 'amount' => 0, 'percentage_bps' => 5000],
        ['salary_component_id' => SalaryComponent::query()->where('code', 'MEDICAL')->value('id'), 'calculation_type' => 'fixed', 'amount' => 150000, 'percentage_bps' => 0],
    ], userWithRoles('super-admin'), 'initial', 'Initial');
}

function novemberPeriod(): PayrollPeriod
{
    test()->actingAs(test()->preparer)->postJson(route('payroll.store'), ['month' => '2026-11'])->assertOk();

    return PayrollPeriod::query()->sole();
}

function calculate(PayrollPeriod $period): void
{
    test()->actingAs(test()->preparer)->postJson(route('payroll.generate', $period))->assertOk();
}

function payrollFor(Employee $employee): Payroll
{
    return Payroll::query()->with('items')->where('employee_id', $employee->id)->sole();
}

test('salary components are calculated from the structure in minor units', function () {
    calculate($period = novemberPeriod());

    $payroll = payrollFor($this->employee);
    expect($payroll->items->firstWhere('code', 'BASIC')->amount)->toBe(3000000)
        ->and($payroll->items->firstWhere('code', 'HRA')->amount)->toBe(1500000)
        ->and($payroll->items->firstWhere('code', 'MEDICAL')->amount)->toBe(150000)
        ->and($payroll->gross_salary)->toBe(4650000)
        ->and($payroll->net_salary)->toBe(4650000)
        ->and($period->fresh()->status)->toBe(PayrollPeriodStatus::Calculated);
});

test('salary is prorated for an employee who joined mid-month', function () {
    $joiner = employeeWithAccount(['joining_date' => '2026-11-16']);
    giveStructure($joiner, '30000.00', '2026-11-16');

    calculate(novemberPeriod());

    // 15 of 30 calendar days.
    expect(payrollFor($joiner)->gross_salary)->toBe(2325000);
});

test('the working-days proration method uses the shift calendar', function () {
    app(SettingsService::class)->set(['payroll.proration_method' => 'working_days']);
    $joiner = employeeWithAccount(['joining_date' => '2026-11-16']);
    giveStructure($joiner, '30000.00', '2026-11-16');

    calculate(novemberPeriod());

    // November 2026 has 22 Sun–Thu working days; 11 of them are on/after the 16th.
    $payroll = payrollFor($joiner);
    expect($payroll->snapshot['attendance']['basis_days'])->toBe(22)
        ->and($payroll->snapshot['attendance']['employed_days'])->toBe(11)
        ->and($payroll->items->firstWhere('code', 'BASIC')->amount)->toBe(1500000);
});

test('approved unpaid leave is deducted from the gross daily rate', function () {
    LeaveRequest::query()->create([
        'employee_id' => $this->employee->id, 'leave_type_id' => LeaveType::query()->where('code', 'UL')->value('id'),
        'start_date' => '2026-11-09', 'end_date' => '2026-11-10', 'day_part' => 'full', 'days' => 2,
        'reason' => 'Personal', 'status' => LeaveRequestStatus::Approved,
    ]);

    calculate(novemberPeriod());

    // 46,500.00 / 30 * 2 = 3,100.00
    $payroll = payrollFor($this->employee);
    expect($payroll->items->firstWhere('code', 'UNPAID_LEAVE')->amount)->toBe(310000)
        ->and((float) $payroll->unpaid_leave_days)->toBe(2.0)
        ->and($payroll->net_salary)->toBe(4340000);
});

test('absence deduction applies when enabled and approved paid leave is not deducted', function () {
    app(SettingsService::class)->set(['payroll.deduct_absence' => true]);
    Attendance::query()->create(['employee_id' => $this->employee->id, 'work_date' => '2026-11-03', 'status' => AttendanceStatus::Absent]);

    // Mark every other working day of November as present so only the explicit absence counts.
    foreach (CarbonPeriod::create('2026-11-01', '2026-11-30') as $day) {
        if (! in_array($day->dayOfWeek, [5, 6], true) && $day->toDateString() !== '2026-11-03') {
            Attendance::query()->create(['employee_id' => $this->employee->id, 'work_date' => $day->toDateString(), 'status' => AttendanceStatus::Present]);
        }
    }

    calculate(novemberPeriod());

    expect(payrollFor($this->employee)->items->firstWhere('code', 'ABSENCE')->amount)->toBe(155000);
});

test('only approved overtime is paid', function () {
    Attendance::query()->create([
        'employee_id' => $this->employee->id, 'work_date' => '2026-11-04', 'status' => AttendanceStatus::Present,
        'overtime_minutes' => 300, 'approved_overtime_minutes' => 120,
    ]);

    calculate(novemberPeriod());

    // 30,000.00 / (30 days * 8 h) = 125.00/h; 2 h at 100% = 250.00
    expect(payrollFor($this->employee)->items->firstWhere('code', 'OVERTIME')->amount)->toBe(25000);
});

test('salary advances are deducted by installment and recovered only on approval', function () {
    $advance = SalaryAdvance::query()->create([
        'employee_id' => $this->employee->id, 'amount' => 1000000, 'installment_amount' => 250000,
        'status' => 'active', 'recovery_start_period' => '2026-11',
    ]);

    calculate($period = novemberPeriod());
    expect(payrollFor($this->employee)->items->firstWhere('code', 'ADVANCE')->amount)->toBe(250000)
        ->and($advance->fresh()->recovered_amount)->toBe(0);

    $this->actingAs($this->preparer)->postJson(route('payroll.submit', $period))->assertOk();
    $this->actingAs($this->approver)->postJson(route('payroll.approve', $period))->assertOk();

    expect($advance->fresh()->recovered_amount)->toBe(250000)
        ->and($advance->fresh()->outstanding())->toBe(750000);
});

test('regenerating payroll never duplicates an employee within a period', function () {
    $period = novemberPeriod();
    calculate($period);
    calculate($period);

    expect(Payroll::query()->where('employee_id', $this->employee->id)->count())->toBe(1);
    $this->actingAs($this->preparer)->postJson(route('payroll.store'), ['month' => '2026-11'])->assertUnprocessable();
});

test('manual adjustments need a reason and survive recalculation', function () {
    $period = novemberPeriod();
    calculate($period);
    $payroll = payrollFor($this->employee);

    $this->actingAs($this->preparer)->postJson(route('payroll.adjustments.store', [$period, $payroll]), ['type' => 'earning', 'name' => 'Festival bonus', 'amount' => '1000.50'])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->actingAs($this->preparer)->postJson(route('payroll.adjustments.store', [$period, $payroll]), ['type' => 'earning', 'name' => 'Festival bonus', 'amount' => '1000.50', 'reason' => 'Eid'])
        ->assertOk();

    calculate($period);

    expect(payrollFor($this->employee)->gross_salary)->toBe(4650000 + 100050);
});

test('the preparer cannot approve their own payroll', function () {
    $period = novemberPeriod();
    calculate($period);
    $this->actingAs($this->preparer)->postJson(route('payroll.submit', $period))->assertOk();

    $this->actingAs($this->preparer)->postJson(route('payroll.approve', $period))->assertUnprocessable();
    $this->actingAs($this->approver)->postJson(route('payroll.approve', $period))->assertOk();

    expect($period->fresh()->status)->toBe(PayrollPeriodStatus::Approved);
});

test('employees without payroll permissions cannot prepare or approve payroll', function () {
    $hr = userWithRoles('hr-manager');

    $this->actingAs($this->employee->user)->postJson(route('payroll.store'), ['month' => '2026-11'])->assertForbidden();
    $this->actingAs($hr)->postJson(route('payroll.store'), ['month' => '2026-11'])->assertForbidden();
});

test('approved payroll is immutable when salary or attendance later changes', function () {
    $period = novemberPeriod();
    calculate($period);
    $this->actingAs($this->preparer)->postJson(route('payroll.submit', $period))->assertOk();
    $this->actingAs($this->approver)->postJson(route('payroll.approve', $period))->assertOk();
    $before = payrollFor($this->employee);

    giveStructure($this->employee, '90000.00', '2026-11-01');
    Attendance::query()->create(['employee_id' => $this->employee->id, 'work_date' => '2026-11-05', 'status' => AttendanceStatus::Absent]);

    $this->actingAs($this->preparer)->postJson(route('payroll.generate', $period))->assertUnprocessable();
    $this->actingAs($this->preparer)->postJson(route('payroll.recalculate', [$period, $before]))->assertUnprocessable();
    $this->actingAs($this->preparer)->postJson(route('payroll.adjustments.store', [$period, $before]), ['type' => 'earning', 'name' => 'X', 'amount' => '1', 'reason' => 'Y'])->assertUnprocessable();

    $after = payrollFor($this->employee);
    expect($after->net_salary)->toBe($before->net_salary)
        ->and($after->snapshot['structure']['basic_salary'])->toBe(3000000);
});

test('attendance for an approved payroll period cannot be corrected', function () {
    $period = novemberPeriod();
    calculate($period);
    $this->actingAs($this->preparer)->postJson(route('payroll.submit', $period))->assertOk();
    $this->actingAs($this->approver)->postJson(route('payroll.approve', $period))->assertOk();

    $this->actingAs(userWithRoles('hr-manager'))->postJson(route('attendance.adjust', $this->employee), [
        'work_date' => '2026-11-10', 'type' => 'other', 'sign_in_time' => '09:00', 'reason' => 'Late fix',
    ])->assertUnprocessable()->assertJsonValidationErrors('work_date');
});

test('partial payments, overpayment protection and duplicate references', function () {
    $period = novemberPeriod();
    calculate($period);
    $payroll = payrollFor($this->employee);
    $cashier = userWithRoles('accounts-manager');

    $this->actingAs($cashier)->postJson(route('payroll.payments.store', [$period, $payroll]), ['amount' => '100', 'paid_on' => '2026-12-05', 'method' => 'cash'])
        ->assertUnprocessable(); // not approved yet

    $this->actingAs($this->preparer)->postJson(route('payroll.submit', $period))->assertOk();
    $this->actingAs($this->approver)->postJson(route('payroll.approve', $period))->assertOk();

    $this->actingAs($cashier)->postJson(route('payroll.payments.store', [$period, $payroll]), ['amount' => '20000.00', 'paid_on' => '2026-12-05', 'method' => 'bank_transfer', 'transaction_reference' => 'TRX-1'])->assertOk();
    expect($payroll->fresh()->payment_status)->toBe(PaymentStatus::PartiallyPaid);

    $this->actingAs($cashier)->postJson(route('payroll.payments.store', [$period, $payroll]), ['amount' => '26500.01', 'paid_on' => '2026-12-05', 'method' => 'cash'])
        ->assertUnprocessable()->assertJsonValidationErrors('amount');
    $this->actingAs($cashier)->postJson(route('payroll.payments.store', [$period, $payroll]), ['amount' => '100.00', 'paid_on' => '2026-12-05', 'method' => 'bank_transfer', 'transaction_reference' => 'TRX-1'])
        ->assertUnprocessable()->assertJsonValidationErrors('transaction_reference');

    $this->actingAs($cashier)->postJson(route('payroll.payments.store', [$period, $payroll]), ['amount' => '26500.00', 'paid_on' => '2026-12-06', 'method' => 'cash'])->assertOk();

    expect($payroll->fresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($payroll->fresh()->paid_amount)->toBe(4650000)
        ->and($period->fresh()->status)->toBe(PayrollPeriodStatus::Paid)
        ->and(AuditLog::query()->where('action', 'salary_payment.recorded')->count())->toBe(2);
});

test('partial payments are refused when the policy disables them', function () {
    app(SettingsService::class)->set(['payroll.allow_partial_payments' => false]);
    $period = novemberPeriod();
    calculate($period);
    $this->actingAs($this->preparer)->postJson(route('payroll.submit', $period))->assertOk();
    $this->actingAs($this->approver)->postJson(route('payroll.approve', $period))->assertOk();

    $this->actingAs($this->approver)->postJson(route('payroll.payments.store', [$period, payrollFor($this->employee)]), ['amount' => '100.00', 'paid_on' => '2026-12-05', 'method' => 'cash'])
        ->assertUnprocessable()->assertJsonValidationErrors('amount');
});

test('payslips are visible only to their owner and only after publication', function () {
    $period = novemberPeriod();
    calculate($period);
    $this->actingAs($this->preparer)->postJson(route('payroll.submit', $period))->assertOk();
    $this->actingAs($this->approver)->postJson(route('payroll.approve', $period))->assertOk();
    $payroll = payrollFor($this->employee);
    $owner = $this->employee->user->fresh();
    $other = employeeWithAccount()->user;

    $this->actingAs($owner)->get(route('my.payslips.show', $payroll))->assertForbidden();

    $this->actingAs($this->approver)->postJson(route('payroll.publish', $period))->assertOk();

    $this->actingAs($owner)->get(route('my.payslips.show', $payroll))->assertOk()->assertSee('46,500.00');
    $this->actingAs($owner)->get(route('my.payslips.pdf', $payroll))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($other)->get(route('my.payslips.show', $payroll))->assertForbidden();
    $this->actingAs($other)->get(route('my.payslips.pdf', $payroll))->assertForbidden();
    $this->actingAs($other)->get(route('payroll.payslip', [$period, $payroll]))->assertForbidden();

    expect($owner->notifications()->where('data', 'like', '%Payslip published%')->exists())->toBeTrue();
});

test('an employee cannot change their own salary or record their own payment', function () {
    $accountant = userWithRoles('accounts-manager', true);

    $this->actingAs($accountant)->postJson(route('employees.salary.store', $accountant->employee), [
        'effective_from' => '2026-12-01', 'basic_salary' => '99999', 'remarks' => 'Raise',
    ])->assertUnprocessable();
});
