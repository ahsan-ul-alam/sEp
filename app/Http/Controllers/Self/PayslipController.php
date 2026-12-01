<?php

namespace App\Http\Controllers\Self;

use App\Http\Controllers\Controller;
use App\Models\Payroll;
use App\Services\PayslipService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PayslipController extends Controller
{
    public function index(Request $request): View
    {
        $employee = $request->user()->employee;
        abort_if($employee === null, 403, __('Your account is not linked to an employee profile.'));

        $payslips = Payroll::query()
            ->with('period')
            ->where('payrolls.employee_id', $employee->id)
            ->whereNotNull('payrolls.published_at')
            ->when($request->filled('year'), fn ($q) => $q->whereHas('period', fn ($p) => $p->where('year', $request->integer('year'))))
            ->when($request->filled('month'), fn ($q) => $q->whereHas('period', fn ($p) => $p->where('month', $request->integer('month'))))
            ->join('payroll_periods', 'payroll_periods.id', '=', 'payrolls.payroll_period_id')
            ->orderByDesc('payroll_periods.year')
            ->orderByDesc('payroll_periods.month')
            ->select('payrolls.*')
            ->paginate(12)
            ->withQueryString();

        return view('self.payslips.index', ['payslips' => $payslips]);
    }

    public function show(Payroll $payroll): View
    {
        Gate::authorize('viewOwn', $payroll);

        $payroll->load(['items', 'period', 'payments']);

        return view('self.payslips.show', ['payroll' => $payroll, 'backRoute' => route('my.payslips.index'), 'pdfRoute' => route('my.payslips.pdf', $payroll)]);
    }

    public function pdf(Payroll $payroll, PayslipService $payslips): Response
    {
        Gate::authorize('viewOwn', $payroll);

        return $payslips->download($payroll);
    }
}
