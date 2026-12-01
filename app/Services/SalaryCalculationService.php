<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\ComponentType;
use App\Enums\LeaveDayPart;
use App\Enums\LeaveRequestStatus;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeSalaryComponent;
use App\Models\EmployeeSalaryStructure;
use App\Models\LeaveRequest;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use App\Models\SalaryAdvance;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;

/**
 * Computes one employee's payroll for a period. Pure calculation: persists nothing.
 *
 * Money is integer minor units; day counts use half-day units (x2) internally to stay exact.
 */
class SalaryCalculationService
{
    public function __construct(
        private SalaryStructureService $structures,
        private WorkCalendarService $calendar,
        private LeaveCalculationService $leaveCalculator,
        private SettingsService $settings,
    ) {}

    /**
     * Current payroll rules, snapshotted onto each payroll period.
     *
     * @return array<string, mixed>
     */
    public function currentRules(): array
    {
        return [
            'proration_method' => (string) $this->settings->get('payroll.proration_method', 'calendar_days'),
            'deduction_base' => (string) $this->settings->get('payroll.deduction_base', 'gross'),
            'deduct_absence' => (bool) $this->settings->get('payroll.deduct_absence', true),
            'half_day_as_half_absence' => (bool) $this->settings->get('payroll.half_day_as_half_absence', true),
            'late_deduction_enabled' => (bool) $this->settings->get('payroll.late_deduction_enabled', false),
            'lates_per_day_deduction' => max(1, (int) $this->settings->get('payroll.lates_per_day_deduction', 3)),
            'standard_daily_hours' => max(1, (int) $this->settings->get('payroll.standard_daily_hours', 8)),
            'overtime_rate_percent' => max(0, (int) $this->settings->get('payroll.overtime_rate_percent', 100)),
            'currency' => (string) $this->settings->get('company.currency', 'BDT'),
        ];
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array{structure: EmployeeSalaryStructure|null, summary: array<string, mixed>, items: array<int, array<string, mixed>>, warnings: array<int, string>}
     */
    public function calculate(Employee $employee, PayrollPeriod $period, array $rules): array
    {
        $periodStart = CarbonImmutable::parse($period->start_date->toDateString());
        $periodEnd = CarbonImmutable::parse($period->end_date->toDateString());
        $structure = $this->structures->effectiveOn($employee, $periodEnd->toDateString());
        $warnings = [];

        if ($structure === null) {
            return ['structure' => null, 'summary' => [], 'items' => [], 'warnings' => [__('No salary structure is effective for this period.')]];
        }

        $windowStart = $employee->joining_date->greaterThan($periodStart) ? CarbonImmutable::parse($employee->joining_date->toDateString()) : $periodStart;
        $windowEnd = ($employee->exit_date && $employee->exit_date->lessThan($periodEnd)) ? CarbonImmutable::parse($employee->exit_date->toDateString()) : $periodEnd;
        $fullPeriod = $windowStart->equalTo($periodStart) && $windowEnd->equalTo($periodEnd);

        [$basisDays, $employedDays] = $this->prorationDays($employee, $rules['proration_method'], $periodStart, $periodEnd, $windowStart, $windowEnd, $fullPeriod);

        $summary = $this->attendanceSummary($employee, $windowStart, $windowEnd);
        $summary['basis_days'] = $basisDays;
        $summary['employed_days'] = $employedDays;
        $summary['proration_method'] = $rules['proration_method'];

        $items = [];
        $basic = $structure->basic_salary;
        $items[] = $this->item('BASIC', __('Basic Salary'), ComponentType::Earning, PayrollItem::SOURCE_STRUCTURE, Money::mulDiv($basic, $employedDays, $basisDays), null, ['monthly' => $basic]);

        $monthlyGross = $basic;

        /** @var EmployeeSalaryComponent $line */
        foreach ($structure->components as $line) {
            if (! $line->is_recurring && $line->applies_to_period !== $period->periodKey()) {
                continue;
            }

            $component = $line->component;
            $monthly = $line->monthlyAmount($basic);
            $amount = ($component->is_prorated && $line->is_recurring) ? Money::mulDiv($monthly, $employedDays, $basisDays) : $monthly;

            if ($component->type === ComponentType::Earning && $line->is_recurring) {
                $monthlyGross += $monthly;
            }

            if ($amount !== 0) {
                $items[] = $this->item($component->code, $component->name, $component->type, PayrollItem::SOURCE_STRUCTURE, $amount, $component->id, [
                    'monthly' => $monthly, 'basis' => $line->describe(),
                ]);
            }
        }

        $deductionBase = $rules['deduction_base'] === 'basic' ? $basic : $monthlyGross;

        if ($summary['unpaid_leave_half_days'] > 0) {
            $items[] = $this->item('UNPAID_LEAVE', __('Unpaid Leave Deduction'), ComponentType::Deduction, PayrollItem::SOURCE_ATTENDANCE,
                Money::mulDiv($deductionBase, $summary['unpaid_leave_half_days'], $basisDays * 2), null, ['days' => $summary['unpaid_leave_days']]);
        }

        $absentHalfDays = $summary['absent_half_days'] + ($rules['half_day_as_half_absence'] ? $summary['half_day_count'] : 0);

        if ($rules['deduct_absence'] && $absentHalfDays > 0) {
            $items[] = $this->item('ABSENCE', __('Absence Deduction'), ComponentType::Deduction, PayrollItem::SOURCE_ATTENDANCE,
                Money::mulDiv($deductionBase, $absentHalfDays, $basisDays * 2), null, ['days' => $absentHalfDays / 2]);
        }

        if ($rules['late_deduction_enabled'] && $summary['late_count'] >= $rules['lates_per_day_deduction']) {
            $lateDays = intdiv($summary['late_count'], $rules['lates_per_day_deduction']);
            $items[] = $this->item('LATE', __('Late Attendance Deduction'), ComponentType::Deduction, PayrollItem::SOURCE_ATTENDANCE,
                Money::mulDiv($deductionBase, $lateDays, $basisDays), null, ['late_count' => $summary['late_count'], 'days' => $lateDays]);
        }

        if ($summary['approved_overtime_minutes'] > 0 && $rules['overtime_rate_percent'] > 0) {
            $amount = Money::mulDiv($basic * $rules['overtime_rate_percent'], $summary['approved_overtime_minutes'], $basisDays * $rules['standard_daily_hours'] * 60 * 100);
            $items[] = $this->item('OVERTIME', __('Overtime Payment'), ComponentType::Earning, PayrollItem::SOURCE_OVERTIME, $amount, null, [
                'minutes' => $summary['approved_overtime_minutes'], 'rate_percent' => $rules['overtime_rate_percent'],
            ]);
        }

        $advances = SalaryAdvance::query()
            ->where('employee_id', $employee->id)
            ->where('status', SalaryAdvance::STATUS_ACTIVE)
            ->where('recovery_start_period', '<=', $period->periodKey())
            ->get();

        foreach ($advances as $advance) {
            $recover = min($advance->installment_amount, $advance->outstanding());

            if ($recover > 0) {
                $items[] = $this->item($advance->type === 'loan' ? 'LOAN' : 'ADVANCE', $advance->type === 'loan' ? __('Loan Installment') : __('Salary Advance Adjustment'),
                    ComponentType::Deduction, PayrollItem::SOURCE_ADVANCE, $recover, null, ['salary_advance_id' => $advance->id, 'outstanding_before' => $advance->outstanding()]);
            }
        }

        return [
            'structure' => $structure,
            'summary' => $summary,
            'items' => $items,
            'warnings' => $warnings,
        ];
    }

    /**
     * Build day counts for proration: [basis days, employed days] using the configured method.
     *
     * @return array{0: int, 1: int}
     */
    private function prorationDays(Employee $employee, string $method, CarbonImmutable $periodStart, CarbonImmutable $periodEnd, CarbonImmutable $windowStart, CarbonImmutable $windowEnd, bool $fullPeriod): array
    {
        $calendarDays = (int) $periodStart->diffInDays($periodEnd) + 1;
        $windowDays = $windowEnd->lessThan($windowStart) ? 0 : (int) $windowStart->diffInDays($windowEnd) + 1;

        return match ($method) {
            'working_days' => (function () use ($employee, $periodStart, $periodEnd, $windowStart, $windowEnd, $fullPeriod): array {
                $basis = max(1, $this->calendar->workingDays($employee, $periodStart, $periodEnd));

                return [$basis, $fullPeriod ? $basis : ($windowEnd->lessThan($windowStart) ? 0 : $this->calendar->workingDays($employee, $windowStart, $windowEnd))];
            })(),
            'fixed_30' => [30, $fullPeriod ? 30 : min(30, $windowDays)],
            default => [$calendarDays, $fullPeriod ? $calendarDays : $windowDays],
        };
    }

    /**
     * Day-by-day attendance summary inside the employment window.
     *
     * @return array<string, mixed>
     */
    public function attendanceSummary(Employee $employee, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $today = $this->settings->today()->toDateString();
        $attendances = Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereDateBetween('work_date', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->keyBy(fn (Attendance $a) => $a->work_date->toDateString());

        $leaveHalfDays = $this->leaveHalfDays($employee, $start, $end);

        $summary = [
            'working_days' => 0, 'present_half_days' => 0, 'absent_half_days' => 0, 'half_day_count' => 0,
            'holiday_days' => 0, 'late_count' => 0, 'approved_overtime_minutes' => 0, 'incomplete_days' => 0,
            'paid_leave_half_days' => $leaveHalfDays['paid'], 'unpaid_leave_half_days' => $leaveHalfDays['unpaid'],
        ];

        if ($end->lessThan($start)) {
            return $this->finaliseSummary($summary);
        }

        foreach (CarbonPeriod::create($start->toDateString(), $end->toDateString()) as $date) {
            $date = CarbonImmutable::instance($date);
            $day = $date->toDateString();
            $attendance = $attendances->get($day);
            $nonWorking = $this->calendar->nonWorkingStatus($employee, $date);

            if ($nonWorking === null) {
                $summary['working_days']++;
            }

            if ($attendance) {
                $summary['late_count'] += $attendance->is_late ? 1 : 0;
                $summary['approved_overtime_minutes'] += $attendance->approved_overtime_minutes;

                switch ($attendance->status) {
                    case AttendanceStatus::Present:
                    case AttendanceStatus::Late:
                        $summary['present_half_days'] += 2;
                        break;
                    case AttendanceStatus::Incomplete:
                        $summary['present_half_days'] += 2;
                        $summary['incomplete_days']++;
                        break;
                    case AttendanceStatus::HalfDay:
                        $summary['present_half_days'] += 1;
                        $summary['half_day_count']++;
                        break;
                    case AttendanceStatus::Absent:
                        if (! isset($leaveHalfDays['dates'][$day])) {
                            $summary['absent_half_days'] += 2;
                        }
                        break;
                    case AttendanceStatus::WeeklyHoliday:
                    case AttendanceStatus::PublicHoliday:
                        $summary['holiday_days']++;
                        break;
                    case AttendanceStatus::OnLeave:
                        break;
                }

                continue;
            }

            if ($nonWorking !== null) {
                $summary['holiday_days']++;
            } elseif ($day <= $today && ! isset($leaveHalfDays['dates'][$day])) {
                $summary['absent_half_days'] += 2;
            }
        }

        return $this->finaliseSummary($summary);
    }

    /**
     * Approved leave inside the window, split into paid/unpaid half-day units.
     *
     * @return array{paid: int, unpaid: int, dates: array<string, bool>}
     */
    private function leaveHalfDays(Employee $employee, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $result = ['paid' => 0, 'unpaid' => 0, 'dates' => []];

        $requests = LeaveRequest::query()
            ->with('leaveType')
            ->where('employee_id', $employee->id)
            ->where('status', LeaveRequestStatus::Approved)
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->get();

        foreach ($requests as $request) {
            $from = $request->start_date->greaterThan($start) ? CarbonImmutable::parse($request->start_date->toDateString()) : $start;
            $to = $request->end_date->lessThan($end) ? CarbonImmutable::parse($request->end_date->toDateString()) : $end;
            $dates = $this->leaveCalculator->chargeableDates($employee, $from, $to);
            $units = $request->day_part === LeaveDayPart::Full ? count($dates) * 2 : min(1, count($dates));

            $result[$request->leaveType->is_paid ? 'paid' : 'unpaid'] += $units;

            if ($request->day_part === LeaveDayPart::Full) {
                foreach ($dates as $date) {
                    $result['dates'][$date] = true;
                }
            }
        }

        return $result;
    }

    /**
     * @param  array<string, int>  $summary
     * @return array<string, mixed>
     */
    private function finaliseSummary(array $summary): array
    {
        return $summary + [
            'present_days' => $summary['present_half_days'] / 2,
            'absent_days' => $summary['absent_half_days'] / 2,
            'paid_leave_days' => $summary['paid_leave_half_days'] / 2,
            'unpaid_leave_days' => $summary['unpaid_leave_half_days'] / 2,
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function item(string $code, string $name, ComponentType $type, string $source, int $amount, ?int $componentId = null, array $meta = []): array
    {
        return [
            'code' => $code,
            'name' => $name,
            'type' => $type,
            'source' => $source,
            'amount' => $amount,
            'salary_component_id' => $componentId,
            'meta' => $meta,
        ];
    }
}
