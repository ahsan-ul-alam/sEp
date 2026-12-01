<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\SalaryAdvance;
use App\Services\SalaryAdvanceService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SalaryAdvanceController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('admin.salary-advances.index', [
            'advances' => SalaryAdvance::query()->with(['employee', 'recoveries'])
                ->whereHas('employee', fn ($q) => $q->accessibleBy($user))
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
                ->latest()->paginate(20)->withQueryString(),
            'employees' => Employee::query()->accessibleBy($user)->employed()->orderBy('full_name')->get()->mapWithKeys(fn ($e) => [$e->id => $e->full_name.' ('.$e->employee_code.')']),
        ]);
    }

    public function store(Request $request, SalaryAdvanceService $advances): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', Rule::exists('employees', 'id')],
            'type' => ['required', Rule::in(['advance', 'loan'])],
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:99999999'],
            'installments' => ['required', 'integer', 'min:1', 'max:120'],
            'recovery_start_period' => ['required', 'date_format:Y-m'],
            'remarks' => ['required', 'string', 'max:1000'],
        ]);

        $employee = Employee::query()->findOrFail($data['employee_id']);
        abort_unless($request->user()->canAccessEmployee($employee), 403);

        $advances->create($employee, Money::toMinor($data['amount']), (int) $data['installments'], $request->user(), $data['type'], null, $data['remarks'], $data['recovery_start_period']);

        return $this->respond($request, __('Advance recorded.'), route('salary-advances.index'));
    }

    public function disburse(Request $request, SalaryAdvance $advance): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->canAccessEmployee($advance->employee), 403);
        $data = $request->validate(['disbursed_on' => ['required', 'date']]);

        if ($advance->disbursed_on) {
            throw ValidationException::withMessages(['disbursed_on' => __('Disbursement has already been recorded.')]);
        }

        $advance->update(['disbursed_on' => $data['disbursed_on']]);

        return $this->respond($request, __('Disbursement recorded.'));
    }

    public function cancel(Request $request, SalaryAdvance $advance): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->canAccessEmployee($advance->employee), 403);

        if ($advance->recovered_amount > 0) {
            throw ValidationException::withMessages(['advance' => __('Advances with recoveries cannot be cancelled.')]);
        }

        $advance->update(['status' => SalaryAdvance::STATUS_CANCELLED]);

        return $this->respond($request, __('Advance cancelled.'));
    }
}
