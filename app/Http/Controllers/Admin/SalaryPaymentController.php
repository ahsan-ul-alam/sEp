<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\SalaryPayment;
use App\Services\SalaryPaymentService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalaryPaymentController extends Controller
{
    public function store(Request $request, PayrollPeriod $period, Payroll $payroll, SalaryPaymentService $payments): JsonResponse|RedirectResponse
    {
        abort_unless($payroll->payroll_period_id === $period->id, 404);
        Gate::authorize('viewPayslip', $payroll);

        $data = $request->validate([
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:99999999'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'transaction_reference' => ['nullable', 'string', 'max:120', Rule::requiredIf(fn () => in_array($request->input('method'), [PaymentMethod::BankTransfer->value, PaymentMethod::MobileFinancialService->value], true))],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'document' => ['nullable', 'file', 'max:'.config('hr.uploads.max_kb'), 'mimes:'.config('hr.uploads.document_mimes')],
        ]);

        $payments->record($payroll, ['amount' => Money::toMinor($data['amount'])] + $data, $request->file('document'), $request->user());

        return $this->respond($request, __('Payment recorded.'), route('payroll.payroll', [$period, $payroll]));
    }

    public function document(SalaryPayment $payment): StreamedResponse
    {
        Gate::authorize('viewPayslip', $payment->payroll);
        abort_unless($payment->document_path && Storage::disk('local')->exists($payment->document_path), 404);

        return Storage::disk('local')->download($payment->document_path);
    }
}
