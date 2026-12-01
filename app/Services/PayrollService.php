<?php

namespace App\Services;

use App\Enums\ComponentType;
use App\Enums\EmploymentStatus;
use App\Enums\PaymentStatus;
use App\Enums\PayrollPeriodStatus;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use App\Models\SalaryAdvance;
use App\Models\SalaryAdvanceRecovery;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Monthly payroll lifecycle: Draft → Calculated → Under Review → Approved → Paid → Closed.
 * Approved payroll is immutable: figures live in payroll rows/items and a JSON snapshot.
 */
class PayrollService
{
    public function __construct(
        private SalaryCalculationService $calculator,
        private AuditLogService $audit,
        private NotificationService $notifications,
        private SettingsService $settings,
    ) {}

    public function createPeriod(int $year, int $month, User $actor): PayrollPeriod
    {
        if (PayrollPeriod::query()->where(['year' => $year, 'month' => $month])->exists()) {
            throw ValidationException::withMessages(['month' => __('A payroll period already exists for this month.')]);
        }

        $start = CarbonImmutable::create($year, $month, 1);

        $period = PayrollPeriod::query()->create([
            'year' => $year,
            'month' => $month,
            'start_date' => $start->toDateString(),
            'end_date' => $start->endOfMonth()->toDateString(),
            'status' => PayrollPeriodStatus::Draft,
            'prepared_by' => $actor->id,
        ]);

        $this->audit->log('payroll_period.created', $period, null, ['period' => $period->periodKey()]);

        return $period;
    }

    /**
     * Generate or recalculate payroll for eligible employees (optionally limited to departments).
     *
     * @param  array<int, int>  $departmentIds
     * @return array{processed: int, skipped: array<int, string>}
     */
    public function generate(PayrollPeriod $period, User $actor, array $departmentIds = []): array
    {
        $this->assertEditable($period);

        $rules = $this->calculator->currentRules();
        $result = ['processed' => 0, 'skipped' => []];

        $employees = Employee::query()
            ->with(['department', 'designation', 'office'])
            ->employedBetween($period->start_date, $period->end_date)
            ->where(fn (Builder $q) => $q->whereIn('status', [EmploymentStatus::Active, EmploymentStatus::OnLeave, EmploymentStatus::Suspended])
                ->orWhereDateBetween('exit_date', [$period->start_date->toDateString(), $period->end_date->toDateString()]))
            ->when($departmentIds !== [], fn (Builder $q) => $q->whereIn('department_id', $departmentIds))
            ->orderBy('employee_code')
            ->get();

        DB::transaction(function () use ($period, $employees, $rules, $actor, &$result): void {
            $period = PayrollPeriod::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();
            $this->assertEditable($period);

            foreach ($employees as $employee) {
                $outcome = $this->calculateFor($period, $employee, $rules);

                if ($outcome !== null) {
                    $result['skipped'][] = $employee->employee_code.' — '.$outcome;

                    continue;
                }

                $result['processed']++;
            }

            $period->update([
                'status' => PayrollPeriodStatus::Calculated,
                'rules_snapshot' => $rules,
                'calculated_at' => now(),
                'prepared_by' => $actor->id,
            ]);
        });

        $this->audit->log('payroll.calculated', $period, null, ['processed' => $result['processed'], 'skipped' => count($result['skipped'])]);

        return $result;
    }

    public function recalculate(Payroll $payroll, User $actor): ?string
    {
        $period = $payroll->period;
        $this->assertEditable($period);

        return DB::transaction(fn () => $this->calculateFor($period, $payroll->employee, $period->rules_snapshot ?? $this->calculator->currentRules()));
    }

    /**
     * Returns null on success or a reason string when the employee was skipped.
     *
     * @param  array<string, mixed>  $rules
     */
    private function calculateFor(PayrollPeriod $period, Employee $employee, array $rules): ?string
    {
        $calculation = $this->calculator->calculate($employee, $period, $rules);

        if ($calculation['structure'] === null) {
            return $calculation['warnings'][0] ?? __('Skipped');
        }

        $employee->loadMissing(['department', 'designation', 'office']);
        $summary = $calculation['summary'];

        $payroll = Payroll::query()->firstOrNew(['payroll_period_id' => $period->id, 'employee_id' => $employee->id]);

        if (! $payroll->exists) {
            $payroll->payslip_number = sprintf('PS-%s-%s', $period->periodKey(), $employee->employee_code);
        }

        $payroll->fill([
            'employee_salary_structure_id' => $calculation['structure']->id,
            'working_days' => $summary['working_days'],
            'payable_days' => max(0, $summary['employed_days'] - $summary['absent_days'] - $summary['unpaid_leave_days']),
            'present_days' => $summary['present_days'],
            'absent_days' => $summary['absent_days'],
            'paid_leave_days' => $summary['paid_leave_days'],
            'unpaid_leave_days' => $summary['unpaid_leave_days'],
            'holiday_days' => $summary['holiday_days'],
            'late_count' => $summary['late_count'],
            'approved_overtime_minutes' => $summary['approved_overtime_minutes'],
            'snapshot' => [
                'employee' => [
                    'code' => $employee->employee_code,
                    'name' => $employee->full_name,
                    'department' => $employee->department?->name,
                    'designation' => $employee->designation?->name,
                    'office' => $employee->office?->name,
                    'joining_date' => $employee->joining_date->toDateString(),
                    'exit_date' => $employee->exit_date?->toDateString(),
                    'payment_method' => $employee->payment_method,
                    'bank_name' => $employee->bank_name,
                    'account_last4' => $employee->bank_account_number ? mb_substr($employee->bank_account_number, -4) : null,
                ],
                'structure' => [
                    'id' => $calculation['structure']->id,
                    'effective_from' => $calculation['structure']->effective_from->toDateString(),
                    'basic_salary' => $calculation['structure']->basic_salary,
                ],
                'attendance' => $summary,
                'rules' => $rules,
                'calculated_at' => now()->toIso8601String(),
            ],
        ]);
        $payroll->save();

        $payroll->items()->where('source', '!=', PayrollItem::SOURCE_ADJUSTMENT)->delete();

        foreach ($calculation['items'] as $item) {
            $payroll->items()->create($item);
        }

        $this->refreshTotals($payroll);

        return null;
    }

    public function addAdjustment(Payroll $payroll, ComponentType $type, string $name, int $amount, string $reason, User $actor): PayrollItem
    {
        $this->assertEditable($payroll->period);

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('A reason is required for payroll adjustments.')]);
        }

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('The amount must be greater than zero.')]);
        }

        if ($payroll->employee->user_id === $actor->id) {
            throw ValidationException::withMessages(['amount' => __('You cannot adjust your own payroll.')]);
        }

        return DB::transaction(function () use ($payroll, $type, $name, $amount, $reason, $actor): PayrollItem {
            $item = $payroll->items()->create([
                'code' => 'ADJ',
                'name' => $name,
                'type' => $type,
                'source' => PayrollItem::SOURCE_ADJUSTMENT,
                'amount' => $amount,
                'reason' => $reason,
                'created_by' => $actor->id,
            ]);

            $this->refreshTotals($payroll);
            $this->audit->log('payroll.adjusted', $payroll, null, ['type' => $type->value, 'name' => $name, 'amount' => $amount, 'reason' => $reason]);

            return $item;
        });
    }

    public function removeAdjustment(PayrollItem $item, User $actor): void
    {
        $payroll = $item->payroll;
        $this->assertEditable($payroll->period);

        if ($item->source !== PayrollItem::SOURCE_ADJUSTMENT) {
            throw ValidationException::withMessages(['item' => __('Only manual adjustments can be removed.')]);
        }

        DB::transaction(function () use ($item, $payroll): void {
            $this->audit->log('payroll.adjustment_removed', $payroll, ['name' => $item->name, 'amount' => $item->amount, 'reason' => $item->reason], null);
            $item->delete();
            $this->refreshTotals($payroll);
        });
    }

    public function submitForReview(PayrollPeriod $period, User $actor): void
    {
        $this->transition($period, [PayrollPeriodStatus::Calculated], PayrollPeriodStatus::UnderReview, $actor);
    }

    public function approve(PayrollPeriod $period, User $actor): void
    {
        DB::transaction(function () use ($period, $actor): void {
            $period = PayrollPeriod::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();

            if ($period->status !== PayrollPeriodStatus::UnderReview) {
                throw ValidationException::withMessages(['status' => __('Only payroll under review can be approved.')]);
            }

            if ($period->prepared_by === $actor->id && ! $this->settings->get('payroll.allow_self_approval', false)) {
                throw ValidationException::withMessages(['status' => __('Payroll must be approved by someone other than the preparer.')]);
            }

            if ($period->payrolls()->where('net_salary', '<', 0)->exists()) {
                throw ValidationException::withMessages(['status' => __('Some payrolls have a negative net salary. Adjust them before approval.')]);
            }

            if (! $period->payrolls()->exists()) {
                throw ValidationException::withMessages(['status' => __('The payroll period has no payroll records.')]);
            }

            foreach ($period->payrolls()->with('items')->get() as $payroll) {
                foreach ($payroll->items->where('source', PayrollItem::SOURCE_ADVANCE) as $item) {
                    $advance = SalaryAdvance::query()->whereKey($item->meta['salary_advance_id'] ?? 0)->lockForUpdate()->first();

                    if ($advance === null) {
                        continue;
                    }

                    $amount = min($item->amount, $advance->outstanding());
                    SalaryAdvanceRecovery::query()->create(['salary_advance_id' => $advance->id, 'payroll_id' => $payroll->id, 'amount' => $amount]);
                    $advance->recovered_amount += $amount;
                    $advance->status = $advance->outstanding() === 0 ? SalaryAdvance::STATUS_SETTLED : SalaryAdvance::STATUS_ACTIVE;
                    $advance->save();
                }
            }

            $period->update(['status' => PayrollPeriodStatus::Approved, 'approved_by' => $actor->id, 'approved_at' => now()]);
            $this->audit->log('payroll.approved', $period, ['status' => PayrollPeriodStatus::UnderReview->value], [
                'status' => PayrollPeriodStatus::Approved->value,
                'total_net' => $period->payrolls()->sum('net_salary'),
            ]);
        });
    }

    /**
     * Authorised reversal of an approval (only before any payment or publication).
     */
    public function reopen(PayrollPeriod $period, User $actor, string $reason): void
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('A reason is required.')]);
        }

        DB::transaction(function () use ($period, $actor, $reason): void {
            $period = PayrollPeriod::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();

            if ($period->status !== PayrollPeriodStatus::Approved || $period->published_at !== null) {
                throw ValidationException::withMessages(['status' => __('Only approved, unpublished payroll can be reopened.')]);
            }

            if ($period->payrolls()->where('paid_amount', '>', 0)->exists()) {
                throw ValidationException::withMessages(['status' => __('Payments have been recorded; use an adjustment in a later period instead.')]);
            }

            $payrollIds = $period->payrolls()->pluck('id');

            foreach (SalaryAdvanceRecovery::query()->whereIn('payroll_id', $payrollIds)->get() as $recovery) {
                $advance = SalaryAdvance::query()->whereKey($recovery->salary_advance_id)->lockForUpdate()->first();
                $advance->recovered_amount = max(0, $advance->recovered_amount - $recovery->amount);
                $advance->status = SalaryAdvance::STATUS_ACTIVE;
                $advance->save();
                $recovery->delete();
            }

            $period->update(['status' => PayrollPeriodStatus::UnderReview, 'approved_by' => null, 'approved_at' => null]);
            $this->audit->log('payroll.reopened', $period, ['status' => 'approved'], ['status' => 'under_review', 'reason' => $reason, 'by' => $actor->id]);
        });
    }

    public function publish(PayrollPeriod $period, User $actor): int
    {
        if (! in_array($period->status, [PayrollPeriodStatus::Approved, PayrollPeriodStatus::Paid, PayrollPeriodStatus::Closed], true)) {
            throw ValidationException::withMessages(['status' => __('Payslips can only be published for approved payroll.')]);
        }

        $payrolls = $period->payrolls()->with('employee.user')->whereNull('published_at')->get();

        DB::transaction(function () use ($period, $payrolls): void {
            Payroll::query()->whereIn('id', $payrolls->pluck('id'))->update(['published_at' => now()]);
            $period->update(['published_at' => $period->published_at ?? now()]);
        });

        foreach ($payrolls as $payroll) {
            $this->notifications->toEmployee($payroll->employee, 'payslip', __('Payslip published'),
                __('Your payslip for :month is now available.', ['month' => $period->label()]),
                route('my.payslips.show', $payroll));
        }

        $this->audit->log('payroll.published', $period, null, ['count' => $payrolls->count()]);

        return $payrolls->count();
    }

    public function close(PayrollPeriod $period, User $actor): void
    {
        $this->transition($period, [PayrollPeriodStatus::Paid], PayrollPeriodStatus::Closed, $actor, ['closed_at' => now()]);
    }

    public function refreshTotals(Payroll $payroll): void
    {
        $items = $payroll->items()->get();
        $gross = (int) $items->where('type', ComponentType::Earning)->sum('amount');
        $deductions = (int) $items->where('type', ComponentType::Deduction)->sum('amount');

        $payroll->update([
            'gross_salary' => $gross,
            'total_deductions' => $deductions,
            'net_salary' => $gross - $deductions,
            'payment_status' => $payroll->paid_amount <= 0 ? PaymentStatus::Unpaid : ($payroll->paid_amount >= $gross - $deductions ? PaymentStatus::Paid : PaymentStatus::PartiallyPaid),
        ]);
    }

    /**
     * @return array{employees: int, gross: int, deductions: int, net: int, paid: int, unpaid: int}
     */
    public function summary(PayrollPeriod $period): array
    {
        $totals = $period->payrolls()
            ->selectRaw('COUNT(*) as employees, COALESCE(SUM(gross_salary),0) as gross, COALESCE(SUM(total_deductions),0) as deductions, COALESCE(SUM(net_salary),0) as net, COALESCE(SUM(paid_amount),0) as paid')
            ->first();

        return [
            'employees' => (int) $totals->employees,
            'gross' => (int) $totals->gross,
            'deductions' => (int) $totals->deductions,
            'net' => (int) $totals->net,
            'paid' => (int) $totals->paid,
            'unpaid' => max(0, (int) $totals->net - (int) $totals->paid),
        ];
    }

    private function assertEditable(PayrollPeriod $period): void
    {
        if (! $period->status->isEditable()) {
            throw ValidationException::withMessages(['status' => __('This payroll period is :status and can no longer be changed.', ['status' => $period->status->label()])]);
        }
    }

    /**
     * @param  array<int, PayrollPeriodStatus>  $from
     * @param  array<string, mixed>  $extra
     */
    private function transition(PayrollPeriod $period, array $from, PayrollPeriodStatus $to, User $actor, array $extra = []): void
    {
        DB::transaction(function () use ($period, $from, $to, $extra): void {
            $locked = PayrollPeriod::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['status' => __('Invalid payroll status transition.')]);
            }

            $old = $locked->status;
            $locked->update(['status' => $to] + $extra);
            $this->audit->log('payroll.status_changed', $locked, ['status' => $old->value], ['status' => $to->value]);
        });

        $period->refresh();
    }
}
