<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ComponentType;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use App\Services\PayrollService;
use App\Services\PayslipService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollController extends Controller
{
    public function __construct(private PayrollService $payroll) {}

    public function index(): View
    {
        $periods = PayrollPeriod::query()->withCount('payrolls')->orderByDesc('year')->orderByDesc('month')->paginate(12);

        return view('admin.payroll.index', [
            'periods' => $periods,
            'summaries' => $periods->getCollection()->mapWithKeys(fn (PayrollPeriod $p) => [$p->id => $this->payroll->summary($p)]),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        [$year, $month] = array_map('intval', explode('-', $data['month']));

        $period = $this->payroll->createPeriod($year, $month, $request->user());

        return $this->respond($request, __('Payroll period created.'), route('payroll.show', $period));
    }

    public function show(Request $request, PayrollPeriod $period): View|string
    {
        $user = $request->user();

        $payrolls = $period->payrolls()
            ->with('employee.department')
            ->whereHas('employee', fn ($q) => $q->accessibleBy($user)->search($request->string('search')->toString())
                ->when($request->filled('department'), fn ($d) => $d->where('department_id', $request->integer('department'))))
            ->when($request->filled('payment_status'), fn ($q) => $q->where('payment_status', $request->string('payment_status')))
            ->orderBy('payslip_number')
            ->paginate(25)
            ->withQueryString();

        $view = view('admin.payroll.show', [
            'period' => $period->load(['preparer', 'approver']),
            'payrolls' => $payrolls,
            'summary' => $this->payroll->summary($period),
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id'),
            'generateResult' => session('generate_result'),
        ]);

        return $request->hasHeader('X-Partial') ? $view->fragment('table') : $view;
    }

    public function generate(Request $request, PayrollPeriod $period): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'departments' => ['nullable', 'array'],
            'departments.*' => ['integer', Rule::exists('departments', 'id')],
        ]);

        $result = $this->payroll->generate($period, $request->user(), $data['departments'] ?? []);
        session()->flash('generate_result', $result);

        return $this->respond($request, __(':n payroll records calculated, :s skipped.', ['n' => $result['processed'], 's' => count($result['skipped'])]), route('payroll.show', $period));
    }

    public function submit(Request $request, PayrollPeriod $period): JsonResponse|RedirectResponse
    {
        $this->payroll->submitForReview($period, $request->user());

        return $this->respond($request, __('Payroll submitted for review.'), route('payroll.show', $period));
    }

    public function approve(Request $request, PayrollPeriod $period): JsonResponse|RedirectResponse
    {
        $this->payroll->approve($period, $request->user());

        return $this->respond($request, __('Payroll approved. Figures are now locked.'), route('payroll.show', $period));
    }

    public function reopen(Request $request, PayrollPeriod $period): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->payroll->reopen($period, $request->user(), $data['reason']);

        return $this->respond($request, __('Approval reversed; payroll is back under review.'), route('payroll.show', $period));
    }

    public function publish(Request $request, PayrollPeriod $period): JsonResponse|RedirectResponse
    {
        $count = $this->payroll->publish($period, $request->user());

        return $this->respond($request, __(':n payslips published and employees notified.', ['n' => $count]), route('payroll.show', $period));
    }

    public function close(Request $request, PayrollPeriod $period): JsonResponse|RedirectResponse
    {
        $this->payroll->close($period, $request->user());

        return $this->respond($request, __('Payroll period closed.'), route('payroll.show', $period));
    }

    public function payroll(Request $request, PayrollPeriod $period, Payroll $payroll): View
    {
        abort_unless($payroll->payroll_period_id === $period->id, 404);
        Gate::authorize('viewPayslip', $payroll);

        $payroll->load(['items.creator', 'payments.recorder', 'employee.department', 'period']);

        return view('admin.payroll.payroll', [
            'period' => $period,
            'payroll' => $payroll,
            'methods' => PaymentMethod::options(),
        ]);
    }

    public function payslip(PayrollPeriod $period, Payroll $payroll, PayslipService $payslips): Response
    {
        abort_unless($payroll->payroll_period_id === $period->id, 404);
        Gate::authorize('viewPayslip', $payroll);

        return $payslips->download($payroll);
    }

    public function recalculate(Request $request, PayrollPeriod $period, Payroll $payroll): JsonResponse|RedirectResponse
    {
        abort_unless($payroll->payroll_period_id === $period->id, 404);
        Gate::authorize('viewPayslip', $payroll);

        $skipped = $this->payroll->recalculate($payroll, $request->user());

        return $this->respond($request, $skipped ?? __('Payroll recalculated.'), route('payroll.payroll', [$period, $payroll]));
    }

    public function addAdjustment(Request $request, PayrollPeriod $period, Payroll $payroll): JsonResponse|RedirectResponse
    {
        abort_unless($payroll->payroll_period_id === $period->id, 404);
        Gate::authorize('viewPayslip', $payroll);

        $data = $request->validate([
            'type' => ['required', Rule::enum(ComponentType::class)],
            'name' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:99999999'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $this->payroll->addAdjustment($payroll, ComponentType::from($data['type']), $data['name'], Money::toMinor($data['amount']), $data['reason'], $request->user());

        return $this->respond($request, __('Adjustment added.'), route('payroll.payroll', [$period, $payroll]));
    }

    public function removeAdjustment(Request $request, PayrollPeriod $period, Payroll $payroll, PayrollItem $item): JsonResponse|RedirectResponse
    {
        abort_unless($payroll->payroll_period_id === $period->id && $item->payroll_id === $payroll->id, 404);
        Gate::authorize('viewPayslip', $payroll);

        $this->payroll->removeAdjustment($item, $request->user());

        return $this->respond($request, __('Adjustment removed.'), route('payroll.payroll', [$period, $payroll]));
    }

    public function export(Request $request, PayrollPeriod $period): StreamedResponse
    {
        $user = $request->user();
        $filename = 'payroll-'.$period->periodKey().'.csv';

        return response()->streamDownload(function () use ($period, $user): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Payslip', 'Employee ID', 'Name', 'Department', 'Working days', 'Present', 'Absent', 'Paid leave', 'Unpaid leave', 'Gross', 'Deductions', 'Net', 'Paid', 'Payment status']);

            $period->payrolls()->with('employee.department')->whereHas('employee', fn ($q) => $q->accessibleBy($user))
                ->orderBy('payslip_number')->chunk(200, function ($rows) use ($out): void {
                    foreach ($rows as $p) {
                        fputcsv($out, [
                            $p->payslip_number, $p->employee->employee_code, $p->employee->full_name, $p->employee->department?->name,
                            $p->working_days, $p->present_days, $p->absent_days, $p->paid_leave_days, $p->unpaid_leave_days,
                            Money::toDecimal($p->gross_salary), Money::toDecimal($p->total_deductions), Money::toDecimal($p->net_salary),
                            Money::toDecimal($p->paid_amount), $p->payment_status->label(),
                        ]);
                    }
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
