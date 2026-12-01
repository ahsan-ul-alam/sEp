<?php

namespace App\Reports;

use App\Enums\ApplicationStatus;
use App\Enums\AttendanceStatus;
use App\Enums\EmploymentStatus;
use App\Enums\LeaveRequestStatus;
use App\Enums\PaymentStatus;
use App\Models\Application;
use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Models\EmployeeSalaryStructure;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\SalaryPayment;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every report reads real data and is scoped to the employees the user may access.
 */
class ReportCatalog
{
    /**
     * @return array<string, ReportDefinition>
     */
    public function all(): array
    {
        $reports = [
            // Attendance
            new ReportDefinition('daily-attendance', __('Daily attendance'), 'attendance', 'reports.attendance', __('Attendance status of every employee for one day.'),
                ['date', 'department', 'office', 'status'],
                [__('Employee ID'), __('Name'), __('Department'), __('Status'), __('Sign in'), __('Sign out'), __('Worked'), __('Late (min)')],
                function (array $f, User $user): iterable {
                    $date = $f['date'] ?? now()->toDateString();
                    $employees = $this->employees($user, $f)->with(['department', 'attendances' => fn ($q) => $q->whereDate('work_date', $date)])->orderBy('full_name')->get();

                    foreach ($employees as $e) {
                        $a = $e->attendances->first();

                        if (! empty($f['status']) && $a?->status->value !== $f['status']) {
                            continue;
                        }

                        yield [$e->employee_code, $e->full_name, $e->department?->name, $a?->status->label() ?? __('Not recorded'), format_time($a?->sign_in_at), format_time($a?->sign_out_at), $a?->worked_minutes ? format_minutes($a->worked_minutes) : '', $a?->late_minutes ?: ''];
                    }
                }),
            new ReportDefinition('monthly-attendance', __('Monthly attendance'), 'attendance', 'reports.attendance', __('Status totals per employee for a month.'),
                ['month', 'department', 'office'],
                [__('Employee ID'), __('Name'), __('Department'), __('Present'), __('Late'), __('Half day'), __('Absent'), __('Leave'), __('Holidays'), __('Incomplete'), __('Worked')],
                function (array $f, User $user): iterable {
                    [$start, $end] = $this->monthRange($f);
                    $employees = $this->employees($user, $f)->with(['department', 'attendances' => fn ($q) => $q->whereDateBetween('work_date', [$start, $end])])->orderBy('full_name')->get();

                    foreach ($employees as $e) {
                        $c = $e->attendances->countBy(fn ($a) => $a->status->value);
                        yield [$e->employee_code, $e->full_name, $e->department?->name, ($c['present'] ?? 0) + ($c['late'] ?? 0), $c['late'] ?? 0, $c['half_day'] ?? 0, $c['absent'] ?? 0, $c['on_leave'] ?? 0, ($c['weekly_holiday'] ?? 0) + ($c['public_holiday'] ?? 0), $c['incomplete'] ?? 0, format_minutes($e->attendances->sum('worked_minutes'))];
                    }
                }),
            new ReportDefinition('employee-attendance', __('Employee-wise attendance'), 'attendance', 'reports.attendance', __('Day-by-day attendance of one employee.'),
                ['employee', 'date_from', 'date_to'],
                [__('Date'), __('Status'), __('Sign in'), __('Sign out'), __('Worked'), __('Late (min)'), __('Early (min)'), __('OT eligible'), __('OT approved'), __('Corrected')],
                function (array $f, User $user): iterable {
                    if (empty($f['employee'])) {
                        return;
                    }

                    yield from $this->attendance($user, $f)->where('employee_id', $f['employee'])->orderBy('work_date')->get()->map(fn (Attendance $a) => [
                        format_date($a->work_date), $a->status->label(), format_time($a->sign_in_at), format_time($a->sign_out_at), format_minutes($a->worked_minutes),
                        $a->late_minutes, $a->early_departure_minutes, $a->overtime_minutes, $a->approved_overtime_minutes, $a->is_corrected ? __('Yes') : '',
                    ]);
                }),
            new ReportDefinition('department-attendance', __('Department-wise attendance'), 'attendance', 'reports.attendance', __('Attendance status totals per department.'),
                ['date_from', 'date_to', 'office'],
                [__('Department'), __('Present'), __('Late'), __('Absent'), __('On leave'), __('Half day'), __('Incomplete')],
                function (array $f, User $user): iterable {
                    $rows = $this->attendance($user, $f)->with('employee.department')->get()->groupBy(fn ($a) => $a->employee->department?->name ?? __('Unassigned'));

                    foreach ($rows->sortKeys() as $department => $items) {
                        $c = $items->countBy(fn ($a) => $a->status->value);
                        yield [$department, ($c['present'] ?? 0) + ($c['late'] ?? 0), $c['late'] ?? 0, $c['absent'] ?? 0, $c['on_leave'] ?? 0, $c['half_day'] ?? 0, $c['incomplete'] ?? 0];
                    }
                }),
            new ReportDefinition('late-arrivals', __('Late arrival report'), 'attendance', 'reports.attendance', __('Every late sign-in in the period.'),
                ['date_from', 'date_to', 'department', 'office'],
                [__('Date'), __('Employee ID'), __('Name'), __('Department'), __('Scheduled'), __('Signed in'), __('Late (min)')],
                fn (array $f, User $user) => $this->attendance($user, $f)->with('employee.department')->where('is_late', true)->orderBy('work_date')->get()->map(fn ($a) => [
                    format_date($a->work_date), $a->employee->employee_code, $a->employee->full_name, $a->employee->department?->name, format_time($a->scheduled_start_at), format_time($a->sign_in_at), $a->late_minutes,
                ])),
            new ReportDefinition('absences', __('Absence report'), 'attendance', 'reports.attendance', __('Days recorded as absent.'),
                ['date_from', 'date_to', 'department', 'office'],
                [__('Date'), __('Employee ID'), __('Name'), __('Department')],
                fn (array $f, User $user) => $this->attendance($user, $f)->with('employee.department')->where('status', AttendanceStatus::Absent)->orderBy('work_date')->get()->map(fn ($a) => [
                    format_date($a->work_date), $a->employee->employee_code, $a->employee->full_name, $a->employee->department?->name,
                ])),
            new ReportDefinition('missing-sign-out', __('Missing sign-out report'), 'attendance', 'reports.attendance', __('Sessions without a sign-out (no time is invented).'),
                ['date_from', 'date_to', 'department', 'office'],
                [__('Date'), __('Employee ID'), __('Name'), __('Signed in'), __('Scheduled end'), __('Status')],
                fn (array $f, User $user) => $this->attendance($user, $f)->with('employee')->whereNotNull('sign_in_at')->whereNull('sign_out_at')->orderBy('work_date')->get()->map(fn ($a) => [
                    format_date($a->work_date), $a->employee->employee_code, $a->employee->full_name, format_time($a->sign_in_at), format_time($a->scheduled_end_at), $a->status->label(),
                ])),
            new ReportDefinition('overtime', __('Overtime report'), 'attendance', 'reports.attendance', __('Eligible versus approved payable overtime.'),
                ['date_from', 'date_to', 'department', 'office'],
                [__('Date'), __('Employee ID'), __('Name'), __('Worked'), __('Eligible OT (min)'), __('Approved OT (min)')],
                fn (array $f, User $user) => $this->attendance($user, $f)->with('employee')->where(fn ($q) => $q->where('overtime_minutes', '>', 0)->orWhere('approved_overtime_minutes', '>', 0))->orderBy('work_date')->get()->map(fn ($a) => [
                    format_date($a->work_date), $a->employee->employee_code, $a->employee->full_name, format_minutes($a->worked_minutes), $a->overtime_minutes, $a->approved_overtime_minutes,
                ])),
            new ReportDefinition('attendance-corrections', __('Attendance correction report'), 'attendance', 'reports.attendance', __('Requested and manual corrections with original values.'),
                ['date_from', 'date_to', 'department'],
                [__('Work date'), __('Employee ID'), __('Name'), __('Type'), __('Status'), __('Reference'), __('Decided by'), __('Reason')],
                fn (array $f, User $user) => AttendanceCorrection::query()->with(['employee', 'application', 'decider'])
                    ->whereHas('employee', fn ($q) => $this->scopeEmployees($q, $user, $f))
                    ->whereDateBetween('work_date', $this->dateRange($f))->orderBy('work_date')->get()->map(fn ($c) => [
                        format_date($c->work_date), $c->employee->employee_code, $c->employee->full_name, $c->type->label(), $c->status->label(), $c->application?->tracking_number ?? __('Manual'), $c->decider?->name, $c->reason,
                    ])),

            // HR
            new ReportDefinition('employee-directory', __('Employee directory'), 'hr', 'reports.hr', __('Employees with department, designation and status.'),
                ['department', 'office', 'status_employee'],
                [__('Employee ID'), __('Name'), __('Email'), __('Phone'), __('Department'), __('Designation'), __('Office'), __('Type'), __('Status'), __('Joined')],
                fn (array $f, User $user) => $this->employees($user, $f, false)->with(['department', 'designation', 'office'])
                    ->when(! empty($f['status_employee']), fn ($q) => $q->where('status', $f['status_employee']))
                    ->orderBy('full_name')->get()->map(fn ($e) => [
                        $e->employee_code, $e->full_name, $e->email, $e->phone, $e->department?->name, $e->designation?->name, $e->office?->name, $e->employment_type->label(), $e->status->label(), format_date($e->joining_date),
                    ])),
            new ReportDefinition('leave-balances', __('Leave balance report'), 'hr', 'reports.hr', __('Entitlement, usage and availability per leave type.'),
                ['year', 'department'],
                [__('Employee ID'), __('Name'), __('Leave type'), __('Entitled'), __('Carried'), __('Adjusted'), __('Used'), __('Expired'), __('Available')],
                fn (array $f, User $user) => LeaveBalance::query()->with(['employee', 'leaveType'])->where('year', (int) ($f['year'] ?? now()->year))
                    ->whereHas('employee', fn ($q) => $this->scopeEmployees($q, $user, $f))->get()->sortBy('employee.full_name')->map(fn ($b) => [
                        $b->employee->employee_code, $b->employee->full_name, $b->leaveType->name, format_days($b->entitled), format_days($b->carried_forward), format_days($b->adjusted), format_days($b->used), format_days($b->expired), format_days($b->available()),
                    ])),
            new ReportDefinition('leave-history', __('Leave history'), 'hr', 'reports.hr', __('Leave requests overlapping the period.'),
                ['date_from', 'date_to', 'department', 'status_leave'],
                [__('Employee ID'), __('Name'), __('Leave type'), __('From'), __('To'), __('Days'), __('Status'), __('Paid')],
                function (array $f, User $user): iterable {
                    [$from, $to] = $this->dateRange($f);

                    return LeaveRequest::query()->with(['employee', 'leaveType'])
                        ->whereHas('employee', fn ($q) => $this->scopeEmployees($q, $user, $f))
                        ->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)
                        ->when(! empty($f['status_leave']), fn ($q) => $q->where('status', $f['status_leave']))
                        ->orderBy('start_date')->get()->map(fn ($l) => [
                            $l->employee->employee_code, $l->employee->full_name, $l->leaveType->name, format_date($l->start_date), format_date($l->end_date), format_days($l->days), $l->status->label(), $l->leaveType->is_paid ? __('Yes') : __('No'),
                        ]);
                }),
            new ReportDefinition('application-status', __('Application status report'), 'hr', 'reports.hr', __('Applications submitted in the period (confidential types excluded unless permitted).'),
                ['date_from', 'date_to', 'department', 'status_application'],
                [__('Tracking #'), __('Employee'), __('Type'), __('Subject'), __('Status'), __('Submitted'), __('Decided')],
                fn (array $f, User $user) => Application::query()->with(['employee', 'type'])
                    ->visibleToReviewer($user)
                    ->whereHas('employee', fn ($q) => $this->scopeEmployees($q, $user, $f))
                    ->whereBetween('submitted_at', $this->dateTimeRange($f))
                    ->when(! empty($f['status_application']), fn ($q) => $q->where('status', $f['status_application']))
                    ->orderBy('submitted_at')->get()->map(fn ($a) => [
                        $a->tracking_number, $a->employee->full_name, $a->type->name, $a->subject, $a->status->label(), format_datetime($a->submitted_at), format_datetime($a->decided_at),
                    ])),
            new ReportDefinition('joining-exit', __('Employee joining and exit report'), 'hr', 'reports.hr', __('Employees who joined or exited in the period.'),
                ['date_from', 'date_to', 'department'],
                [__('Employee ID'), __('Name'), __('Department'), __('Event'), __('Date'), __('Status')],
                function (array $f, User $user): iterable {
                    [$from, $to] = $this->dateRange($f);
                    $employees = $this->employees($user, $f, false)->with('department')
                        ->where(fn ($q) => $q->whereDateBetween('joining_date', [$from, $to])->orWhereDateBetween('exit_date', [$from, $to]))->get();

                    foreach ($employees as $e) {
                        if ($e->joining_date->toDateString() >= $from && $e->joining_date->toDateString() <= $to) {
                            yield [$e->employee_code, $e->full_name, $e->department?->name, __('Joined'), format_date($e->joining_date), $e->status->label()];
                        }

                        if ($e->exit_date && $e->exit_date->toDateString() >= $from && $e->exit_date->toDateString() <= $to) {
                            yield [$e->employee_code, $e->full_name, $e->department?->name, __('Exited'), format_date($e->exit_date), $e->status->label()];
                        }
                    }
                }),

            // Payroll
            new ReportDefinition('monthly-payroll', __('Monthly payroll'), 'payroll', 'reports.payroll', __('Payroll figures for a salary month.'),
                ['month', 'department'],
                [__('Payslip'), __('Employee ID'), __('Name'), __('Department'), __('Gross'), __('Deductions'), __('Net'), __('Paid'), __('Payment status')],
                fn (array $f, User $user) => $this->payrolls($user, $f)->get()->map(fn ($p) => [
                    $p->payslip_number, $p->employee->employee_code, $p->employee->full_name, $p->employee->department?->name,
                    Money::toDecimal($p->gross_salary), Money::toDecimal($p->total_deductions), Money::toDecimal($p->net_salary), Money::toDecimal($p->paid_amount), $p->payment_status->label(),
                ])),
            new ReportDefinition('salary-history', __('Employee salary history'), 'payroll', 'reports.payroll', __('Salary structures and revisions of an employee.'),
                ['employee'],
                [__('Effective from'), __('Revision'), __('Basic salary'), __('Components'), __('Remarks')],
                function (array $f, User $user): iterable {
                    if (empty($f['employee']) || ! $this->employees($user, [], false)->whereKey($f['employee'])->exists()) {
                        return;
                    }

                    yield from EmployeeSalaryStructure::query()->with('components.component')->where('employee_id', $f['employee'])->orderBy('effective_from')->get()->map(fn ($s) => [
                        format_date($s->effective_from), $s->revision_type, Money::toDecimal($s->basic_salary),
                        $s->components->map(fn ($c) => $c->component->name.': '.$c->describe())->implode('; '), $s->remarks,
                    ]);
                }),
            new ReportDefinition('salary-payments', __('Salary payment report'), 'payroll', 'reports.payroll', __('Payments recorded in the period.'),
                ['date_from', 'date_to', 'department'],
                [__('Date'), __('Employee ID'), __('Name'), __('Period'), __('Amount'), __('Method'), __('Reference'), __('Recorded by')],
                fn (array $f, User $user) => SalaryPayment::query()->with(['payroll.employee', 'payroll.period', 'recorder'])
                    ->whereHas('payroll.employee', fn ($q) => $this->scopeEmployees($q, $user, $f))
                    ->whereDateBetween('paid_on', $this->dateRange($f))->orderBy('paid_on')->get()->map(fn ($p) => [
                        format_date($p->paid_on), $p->payroll->employee->employee_code, $p->payroll->employee->full_name, $p->payroll->period->label(), Money::toDecimal($p->amount), $p->method->label(), $p->transaction_reference, $p->recorder?->name,
                    ])),
            new ReportDefinition('unpaid-salary', __('Unpaid salary report'), 'payroll', 'reports.payroll', __('Approved payroll with an outstanding balance.'),
                ['department'],
                [__('Period'), __('Employee ID'), __('Name'), __('Net'), __('Paid'), __('Outstanding'), __('Status')],
                fn (array $f, User $user) => Payroll::query()->with(['employee', 'period'])
                    ->whereHas('employee', fn ($q) => $this->scopeEmployees($q, $user, $f))
                    ->whereHas('period', fn ($q) => $q->whereIn('status', ['approved', 'paid', 'closed']))
                    ->where('payment_status', '!=', PaymentStatus::Paid)->where('net_salary', '>', 0)->get()
                    ->sortBy(fn ($p) => $p->period->periodKey())->map(fn ($p) => [
                        $p->period->label(), $p->employee->employee_code, $p->employee->full_name, Money::toDecimal($p->net_salary), Money::toDecimal($p->paid_amount), Money::toDecimal($p->outstanding()), $p->payment_status->label(),
                    ])),
            new ReportDefinition('earnings-deductions', __('Earnings and deduction report'), 'payroll', 'reports.payroll', __('Totals per payroll component for a month.'),
                ['month', 'department'],
                [__('Type'), __('Component'), __('Employees'), __('Total amount')],
                function (array $f, User $user): iterable {
                    $ids = $this->payrolls($user, $f)->pluck('payrolls.id');

                    return PayrollItem::query()->whereIn('payroll_id', $ids)->get()->groupBy(fn ($i) => $i->type->value.'|'.$i->name)->map(fn ($items, $key) => [
                        $items->first()->type->label(), $items->first()->name, $items->pluck('payroll_id')->unique()->count(), Money::toDecimal((int) $items->sum('amount')),
                    ])->sortKeys()->values();
                }),
        ];

        return collect($reports)->keyBy('key')->all();
    }

    public function find(string $key): ?ReportDefinition
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * @param  array<string, mixed>  $f
     * @return Builder<Employee>
     */
    private function employees(User $user, array $f, bool $employedOnly = true): Builder
    {
        return $this->scopeEmployees(Employee::query(), $user, $f)->when($employedOnly, fn ($q) => $q->employed());
    }

    /**
     * @param  Builder<Employee>  $query
     * @param  array<string, mixed>  $f
     * @return Builder<Employee>
     */
    private function scopeEmployees(Builder $query, User $user, array $f): Builder
    {
        return $query->accessibleBy($user)
            ->when(! empty($f['department']), fn ($q) => $q->where('department_id', $f['department']))
            ->when(! empty($f['office']), fn ($q) => $q->where('office_id', $f['office']));
    }

    /**
     * @param  array<string, mixed>  $f
     * @return Builder<Attendance>
     */
    private function attendance(User $user, array $f): Builder
    {
        return Attendance::query()
            ->whereHas('employee', fn ($q) => $this->scopeEmployees($q, $user, $f))
            ->whereDateBetween('work_date', $this->dateRange($f));
    }

    /**
     * @param  array<string, mixed>  $f
     * @return Builder<Payroll>
     */
    private function payrolls(User $user, array $f): Builder
    {
        [$year, $month] = array_map('intval', explode('-', $f['month'] ?? now()->subMonthNoOverflow()->format('Y-m')));

        return Payroll::query()->with('employee.department')
            ->whereHas('employee', fn ($q) => $this->scopeEmployees($q, $user, $f))
            ->whereHas('period', fn ($q) => $q->where('year', $year)->where('month', $month))
            ->orderBy('payslip_number');
    }

    /**
     * @param  array<string, mixed>  $f
     * @return array{0: string, 1: string}
     */
    private function dateRange(array $f): array
    {
        $from = $f['date_from'] ?? now()->startOfMonth()->toDateString();
        $to = $f['date_to'] ?? now()->toDateString();

        return [$from, $to];
    }

    /**
     * @param  array<string, mixed>  $f
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function dateTimeRange(array $f): array
    {
        [$from, $to] = $this->dateRange($f);
        $tz = (string) setting('company.timezone');

        return [CarbonImmutable::parse($from, $tz)->startOfDay()->utc(), CarbonImmutable::parse($to, $tz)->endOfDay()->utc()];
    }

    /**
     * @param  array<string, mixed>  $f
     * @return array{0: string, 1: string}
     */
    private function monthRange(array $f): array
    {
        $month = CarbonImmutable::parse(($f['month'] ?? now()->format('Y-m')).'-01');

        return [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()];
    }

    /**
     * Options for status-type filters.
     *
     * @return array<string, array<string, string>>
     */
    public function statusOptions(): array
    {
        return [
            'status' => AttendanceStatus::options(),
            'status_employee' => EmploymentStatus::options(),
            'status_leave' => LeaveRequestStatus::options(),
            'status_application' => ApplicationStatus::options(),
        ];
    }
}
