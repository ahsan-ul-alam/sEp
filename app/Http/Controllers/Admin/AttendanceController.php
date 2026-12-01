<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttendanceStatus;
use App\Enums\CorrectionType;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceAttempt;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceException;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Office;
use App\Services\AttendanceCorrectionService;
use App\Services\AttendanceExceptionService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function index(Request $request, SettingsService $settings): View|string
    {
        $user = $request->user();
        $date = $request->date('date') ? CarbonImmutable::parse($request->date('date')->toDateString()) : $settings->today();

        $employees = Employee::query()
            ->with(['department', 'office', 'attendances' => fn ($q) => $q->whereDate('work_date', $date->toDateString())])
            ->accessibleBy($user)
            ->employed()
            ->whereDate('joining_date', '<=', $date->toDateString())
            ->search($request->string('search')->toString())
            ->when($request->filled('department'), fn ($q) => $q->where('department_id', $request->integer('department')))
            ->when($request->filled('office'), fn ($q) => $q->where('office_id', $request->integer('office')))
            ->when($request->filled('status'), function ($q) use ($request, $date): void {
                $status = $request->string('status')->toString();
                $status === 'not_recorded'
                    ? $q->whereDoesntHave('attendances', fn ($a) => $a->whereDate('work_date', $date->toDateString()))
                    : $q->whereHas('attendances', fn ($a) => $a->whereDate('work_date', $date->toDateString())->where('status', $status));
            })
            ->orderBy('full_name')
            ->paginate(25)
            ->withQueryString();

        $counts = Attendance::query()
            ->whereDate('work_date', $date->toDateString())
            ->whereHas('employee', fn ($q) => $q->accessibleBy($user))
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $view = view('admin.attendance.index', [
            'date' => $date,
            'employees' => $employees,
            'counts' => $counts,
            'signedIn' => Attendance::query()->whereDate('work_date', $date->toDateString())->whereNotNull('sign_in_at')->whereNull('sign_out_at')
                ->whereHas('employee', fn ($q) => $q->accessibleBy($user))->count(),
            'departments' => Department::query()->when(! $user->hasAllDepartmentAccess(), fn ($q) => $q->whereIn('id', $user->managedDepartmentIds() ?: [0]))->orderBy('name')->pluck('name', 'id'),
            'offices' => Office::query()->orderBy('name')->pluck('name', 'id'),
            'statuses' => ['not_recorded' => __('Not recorded')] + AttendanceStatus::options(),
        ]);

        return $request->hasHeader('X-Partial') ? $view->fragment('table') : $view;
    }

    public function employee(Request $request, Employee $employee, SettingsService $settings): View
    {
        Gate::authorize('viewAttendance', $employee);

        $month = $request->date('month', 'Y-m') ?? $settings->today();
        $start = CarbonImmutable::parse($month)->startOfMonth();

        return view('admin.attendance.employee', [
            'employee' => $employee->load(['department', 'office']),
            'month' => $start,
            'records' => Attendance::query()->with('signInNetwork')->where('employee_id', $employee->id)
                ->whereDateBetween('work_date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
                ->orderByDesc('work_date')->get(),
            'corrections' => AttendanceCorrection::query()->with(['application', 'decider'])->where('employee_id', $employee->id)->latest()->limit(15)->get(),
            'correctionTypes' => CorrectionType::options(),
        ]);
    }

    public function adjust(Request $request, Employee $employee, AttendanceCorrectionService $corrections): JsonResponse|RedirectResponse
    {
        Gate::authorize('viewAttendance', $employee);
        abort_unless($request->user()->canAccessEmployee($employee), 403);

        $data = $request->validate([
            'work_date' => ['required', 'date', 'before_or_equal:today'],
            'type' => ['required', Rule::enum(CorrectionType::class)],
            'sign_in_time' => ['nullable', 'date_format:H:i'],
            'sign_out_time' => ['nullable', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $corrections->manualAdjust($employee, $data, $request->user());

        return $this->respond($request, __('Attendance adjusted. The original record is preserved in the correction history.'), route('attendance.employee', $employee));
    }

    public function attempts(Request $request): View
    {
        $user = $request->user();

        return view('admin.attendance.attempts', [
            'attempts' => AttendanceAttempt::query()
                ->with('employee')
                ->whereHas('employee', fn ($q) => $q->accessibleBy($user))
                ->when($request->filled('result'), fn ($q) => $q->where('result', $request->string('result')))
                ->latest('id')
                ->paginate(30)
                ->withQueryString(),
        ]);
    }

    public function exceptions(Request $request): View
    {
        $user = $request->user();

        return view('admin.attendance.exceptions', [
            'exceptions' => AttendanceException::query()->with(['employee', 'approver', 'application'])
                ->whereHas('employee', fn ($q) => $q->accessibleBy($user))
                ->latest()->paginate(20),
            'employees' => Employee::query()->accessibleBy($user)->employed()->orderBy('full_name')->get()->mapWithKeys(fn ($e) => [$e->id => $e->full_name.' ('.$e->employee_code.')']),
        ]);
    }

    public function storeException(Request $request, AttendanceExceptionService $service): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', Rule::exists('employees', 'id')],
            'type' => ['required', Rule::in([AttendanceException::TYPE_REMOTE, AttendanceException::TYPE_OUTSIDE_DUTY])],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $employee = Employee::query()->findOrFail($data['employee_id']);
        abort_unless($request->user()->canAccessEmployee($employee), 403);

        $service->create($employee, $data['type'], $data['start_date'], $data['end_date'], $data['reason'], $request->user());

        return $this->respond($request, __('Attendance exception approved.'), route('attendance.exceptions'));
    }

    public function revokeException(Request $request, AttendanceException $exception, AttendanceExceptionService $service): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->canAccessEmployee($exception->employee), 403);
        $service->revoke($exception);

        return $this->respond($request, __('Exception revoked.'), route('attendance.exceptions'));
    }
}
