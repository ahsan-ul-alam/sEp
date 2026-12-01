<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\Notice;
use App\Models\Payroll;
use App\Services\LeaveService;
use App\Services\SettingsService;
use App\Support\AttendanceCardState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Employee self-service dashboard; users without an employee profile go to the management overview.
     */
    public function index(Request $request, AttendanceCardState $cardState, SettingsService $settings, LeaveService $leave): View|RedirectResponse
    {
        $user = $request->user();
        $employee = $user->employee;

        if ($employee === null) {
            return $user->can('dashboard.admin')
                ? redirect()->route('admin.dashboard')
                : redirect()->route('profile.edit');
        }

        $employee->load(['department', 'designation', 'office']);
        $today = $settings->today();
        $monthStart = $today->startOfMonth();

        $monthly = Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereDateBetween('work_date', [$monthStart->toDateString(), $today->toDateString()])
            ->get();

        $balances = LeaveType::query()->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (LeaveType $type) => $type->appliesTo($employee) && (float) $type->annual_entitlement > 0)
            ->map(fn (LeaveType $type) => [
                'type' => $type,
                'balance' => $leave->balanceFor($employee, $type, $today->year),
            ]);

        return view('self.dashboard', [
            'employee' => $employee,
            'state' => $cardState->for($employee, $request->ip()),
            'monthly' => [
                'present' => $monthly->whereIn('status.value', ['present', 'late'])->count(),
                'late' => $monthly->where('is_late', true)->count(),
                'absent' => $monthly->where('status.value', 'absent')->count(),
                'leave' => $monthly->where('status.value', 'on_leave')->count(),
                'worked' => $monthly->sum('worked_minutes'),
            ],
            'balances' => $balances,
            'payslip' => Payroll::query()->with('period')->where('employee_id', $employee->id)->whereNotNull('published_at')->latest('published_at')->first(),
            'applications' => Application::query()->with('type')->where('employee_id', $employee->id)->latest()->limit(5)->get(),
            'notifications' => $user->notifications()->latest()->limit(5)->get(),
            'holidays' => Holiday::query()->forOffice($employee->office_id)->whereDate('end_date', '>=', $today->toDateString())->orderBy('start_date')->limit(5)->get(),
            'notices' => Notice::query()->live()->visibleTo($employee)->orderByDesc('priority')->latest('publish_at')->limit(4)->get(),
            'greeting' => $settings->now()->hour < 12 ? __('Good morning') : ($settings->now()->hour < 17 ? __('Good afternoon') : __('Good evening')),
        ]);
    }
}
