<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationStatus;
use App\Enums\AttendanceStatus;
use App\Enums\EmploymentStatus;
use App\Enums\LeaveRequestStatus;
use App\Enums\PayrollPeriodStatus;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Services\ApplicationWorkflowService;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, SettingsService $settings, ApplicationWorkflowService $workflow): View
    {
        $user = $request->user();
        $today = $settings->today();
        $day = $today->toDateString();
        $scope = fn (Builder $q) => $q->accessibleBy($user);

        $employees = Employee::query()->accessibleBy($user);
        $todayCounts = Attendance::query()->whereDate('work_date', $day)->whereHas('employee', $scope)
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $activeCount = (clone $employees)->where('status', EmploymentStatus::Active)->count();
        $recordedToday = (int) $todayCounts->sum();

        $stats = [
            'total' => (clone $employees)->count(),
            'active' => $activeCount,
            'present' => (int) (($todayCounts['present'] ?? 0) + ($todayCounts['late'] ?? 0) + ($todayCounts['half_day'] ?? 0) + ($todayCounts['incomplete'] ?? 0)),
            'absent' => (int) ($todayCounts['absent'] ?? 0),
            'not_signed_in' => max(0, $activeCount - $recordedToday),
            'late' => Attendance::query()->whereDate('work_date', $day)->where('is_late', true)->whereHas('employee', $scope)->count(),
            'on_leave' => (int) ($todayCounts['on_leave'] ?? 0),
            'signed_in' => Attendance::query()->whereNotNull('sign_in_at')->whereNull('sign_out_at')
                ->whereDate('work_date', '>=', $today->subDay()->toDateString())->whereHas('employee', $scope)->count(),
            'pending_corrections' => AttendanceCorrection::query()->where('status', LeaveRequestStatus::Pending)->whereHas('employee', $scope)->count(),
        ];

        $openApplications = Application::query()->with(['type', 'employee', 'approvals'])->visibleToReviewer($user)
            ->whereIn('status', ApplicationStatus::open())->latest('submitted_at')->limit(100)->get();
        $pendingApprovals = $openApplications->filter(fn (Application $a) => $workflow->canAct($user, $a))->values();
        $stats['pending_applications'] = $pendingApprovals->count();

        $trendStart = $today->subDays(13);
        $trendRaw = Attendance::query()->whereHas('employee', $scope)
            ->whereDateBetween('work_date', [$trendStart->toDateString(), $day])
            ->whereIn('status', [AttendanceStatus::Present, AttendanceStatus::Late, AttendanceStatus::HalfDay, AttendanceStatus::Incomplete])
            ->selectRaw('work_date, COUNT(*) as total')->groupBy('work_date')->pluck('total', 'work_date')
            ->mapWithKeys(fn ($total, $date) => [substr((string) $date, 0, 10) => (int) $total]);
        $trend = [];

        for ($d = $trendStart; $d->lessThanOrEqualTo($today); $d = $d->addDay()) {
            $trend[$d->format('d M')] = $trendRaw[$d->toDateString()] ?? 0;
        }

        $monthCounts = Attendance::query()->whereHas('employee', $scope)
            ->whereDateBetween('work_date', [$today->startOfMonth()->toDateString(), $day])
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $monthOverview = collect(AttendanceStatus::cases())
            ->mapWithKeys(fn (AttendanceStatus $s) => [$s->label() => (int) ($monthCounts[$s->value] ?? 0)])
            ->filter()->all();

        $departmentAttendance = Employee::query()->accessibleBy($user)->where('status', EmploymentStatus::Active)
            ->with(['department', 'attendances' => fn ($q) => $q->whereDate('work_date', $day)])
            ->get()->groupBy(fn ($e) => $e->department?->name ?? __('Unassigned'))
            ->map(fn ($group) => round($group->filter(fn ($e) => $e->attendances->first()?->sign_in_at !== null)->count() / max(1, $group->count()) * 100))
            ->sortDesc()->take(8)->all();

        $leaveDistribution = LeaveRequest::query()->with('leaveType')->where('status', LeaveRequestStatus::Approved)
            ->whereYear('start_date', $today->year)->whereHas('employee', $scope)->get()
            ->groupBy(fn ($l) => $l->leaveType->name)->map(fn ($g) => (float) $g->sum('days'))->sortDesc()->all();

        $payroll = null;

        if ($user->can('payroll.view')) {
            $periods = PayrollPeriod::query()->orderByDesc('year')->orderByDesc('month')->limit(6)->get()->reverse();
            $latest = $periods->last();
            $payroll = [
                'trend' => $periods->mapWithKeys(fn ($p) => [$p->label() => (int) $p->payrolls()->whereHas('employee', $scope)->sum('net_salary') / 100])->all(),
                'monthly' => $latest ? (int) $latest->payrolls()->whereHas('employee', $scope)->sum('net_salary') : 0,
                'latest_label' => $latest?->label(),
                'unpaid' => (int) Payroll::query()->whereHas('employee', $scope)
                    ->whereHas('period', fn ($q) => $q->whereIn('status', [PayrollPeriodStatus::Approved, PayrollPeriodStatus::Paid, PayrollPeriodStatus::Closed]))
                    ->selectRaw('COALESCE(SUM(net_salary - paid_amount), 0) as unpaid')->value('unpaid'),
            ];
        }

        return view('admin.dashboard', [
            'stats' => $stats,
            'trend' => $trend,
            'monthOverview' => $monthOverview,
            'departmentAttendance' => $departmentAttendance,
            'leaveDistribution' => $leaveDistribution,
            'payroll' => $payroll,
            'feed' => Attendance::query()->with('employee')->whereDate('work_date', $day)->whereNotNull('sign_in_at')->whereHas('employee', $scope)
                ->orderByDesc('updated_at')->limit(8)->get(),
            'recentApplications' => $openApplications->take(6),
            'pendingApprovals' => $pendingApprovals->take(6),
            'holidays' => Holiday::query()->whereDate('end_date', '>=', $day)->orderBy('start_date')->limit(5)->get(),
            'recentEmployees' => Employee::query()->accessibleBy($user)->with('department')->latest()->limit(5)->get(),
            'activities' => $user->can('audit.view') ? AuditLog::query()->with('user')->latest('id')->limit(8)->get() : collect(),
            'today' => $today,
        ]);
    }
}
