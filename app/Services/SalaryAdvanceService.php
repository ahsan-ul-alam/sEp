<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Employee;
use App\Models\SalaryAdvance;
use App\Models\User;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

class SalaryAdvanceService
{
    public function __construct(private SettingsService $settings) {}

    public function createFromApplication(Application $application, User $actor): SalaryAdvance
    {
        $amount = $application->fieldValue('amount');
        $installments = max(1, (int) ($application->fieldValue('installments') ?: 1));

        if (! $amount || ! is_numeric($amount)) {
            throw ValidationException::withMessages(['status' => __('The application does not contain a valid amount.')]);
        }

        return $this->create($application->employee, Money::toMinor(number_format((float) $amount, 2, '.', '')), $installments, $actor, 'advance', $application->id, $application->description);
    }

    /**
     * @param  int  $amount  Minor units.
     */
    public function create(Employee $employee, int $amount, int $installments, User $actor, string $type = 'advance', ?int $applicationId = null, ?string $remarks = null, ?string $recoveryStart = null): SalaryAdvance
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('The amount must be greater than zero.')]);
        }

        if ($employee->user_id === $actor->id) {
            throw ValidationException::withMessages(['employee_id' => __('You cannot approve an advance for yourself.')]);
        }

        $installmentAmount = intdiv($amount + $installments - 1, $installments);

        return SalaryAdvance::query()->create([
            'employee_id' => $employee->id,
            'type' => $type,
            'application_id' => $applicationId,
            'amount' => $amount,
            'installment_amount' => $installmentAmount,
            'recovered_amount' => 0,
            'status' => SalaryAdvance::STATUS_ACTIVE,
            'recovery_start_period' => $recoveryStart ?? $this->settings->today()->addMonthNoOverflow()->format('Y-m'),
            'remarks' => $remarks,
            'approved_by' => $actor->id,
        ]);
    }
}
