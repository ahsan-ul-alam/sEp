<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PayrollPeriodStatus;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\SalaryPayment;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalaryPaymentService
{
    public function __construct(
        private SettingsService $settings,
        private AuditLogService $audit,
        private NotificationService $notifications,
    ) {}

    /**
     * Record a manual salary payment, preventing overpayment and duplicate transaction references.
     *
     * @param  array{amount: int, paid_on: string, method: string, transaction_reference?: string|null, remarks?: string|null}  $data
     */
    public function record(Payroll $payroll, array $data, ?UploadedFile $document, User $actor): SalaryPayment
    {
        if ($payroll->employee->user_id === $actor->id) {
            throw ValidationException::withMessages(['amount' => __('You cannot record a salary payment to yourself.')]);
        }

        $reference = isset($data['transaction_reference']) && trim((string) $data['transaction_reference']) !== '' ? trim((string) $data['transaction_reference']) : null;
        $method = PaymentMethod::from($data['method']);

        try {
            $payment = DB::transaction(function () use ($payroll, $data, $document, $actor, $reference, $method): SalaryPayment {
                $payroll = Payroll::query()->with('period')->whereKey($payroll->id)->lockForUpdate()->firstOrFail();

                if (! $payroll->period->status->acceptsPayments()) {
                    throw ValidationException::withMessages(['amount' => __('Payments can only be recorded for approved payroll.')]);
                }

                $amount = (int) $data['amount'];
                $outstanding = $payroll->outstanding();

                if ($amount <= 0) {
                    throw ValidationException::withMessages(['amount' => __('The amount must be greater than zero.')]);
                }

                if ($amount > $outstanding) {
                    throw ValidationException::withMessages(['amount' => __('The amount exceeds the outstanding balance of :amount.', ['amount' => money($outstanding)])]);
                }

                if ($amount < $outstanding && ! $this->settings->get('payroll.allow_partial_payments', true)) {
                    throw ValidationException::withMessages(['amount' => __('Partial payments are disabled by company policy.')]);
                }

                if ($reference !== null && SalaryPayment::query()->where('method', $method)->where('transaction_reference', $reference)->exists()) {
                    throw ValidationException::withMessages(['transaction_reference' => __('This transaction reference has already been recorded.')]);
                }

                $payment = $payroll->payments()->create([
                    'amount' => $amount,
                    'paid_on' => $data['paid_on'],
                    'method' => $method,
                    'transaction_reference' => $reference,
                    'remarks' => $data['remarks'] ?? null,
                    'document_path' => $document?->store('payments/'.$payroll->id, 'local'),
                    'recorded_by' => $actor->id,
                ]);

                $payroll->paid_amount += $amount;
                $payroll->payment_status = $payroll->paid_amount >= $payroll->net_salary ? PaymentStatus::Paid : PaymentStatus::PartiallyPaid;
                $payroll->save();

                $this->syncPeriodStatus($payroll->period);
                $this->audit->log('salary_payment.recorded', $payment, null, [
                    'payroll_id' => $payroll->id, 'amount' => $amount, 'method' => $method->value, 'reference' => $reference,
                ]);

                return $payment;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['transaction_reference' => __('This transaction reference has already been recorded.')]);
        }

        $payroll->loadMissing(['period', 'employee']);

        $this->notifications->toEmployee($payroll->employee, 'salary', __('Salary payment recorded'),
            __('A payment of :amount was recorded for :month.', ['amount' => money($payment->amount), 'month' => $payroll->period->label()]),
            $payroll->published_at ? route('my.payslips.show', $payroll) : null);

        return $payment;
    }

    private function syncPeriodStatus(PayrollPeriod $period): void
    {
        $unpaid = $period->payrolls()->where('payment_status', '!=', PaymentStatus::Paid)->where('net_salary', '>', 0)->exists();

        if (! $unpaid && $period->status === PayrollPeriodStatus::Approved) {
            $period->update(['status' => PayrollPeriodStatus::Paid]);
        }
    }
}
