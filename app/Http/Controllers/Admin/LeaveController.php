<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LeaveRequestStatus;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\LeaveService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveController extends Controller
{
    public function requests(Request $request): View|string
    {
        $user = $request->user();
        abort_unless($user->can('leave.manage') || $user->can('leave.approve'), 403);

        $requests = LeaveRequest::query()
            ->with(['employee.department', 'leaveType', 'application'])
            ->whereHas('employee', fn ($q) => $q->accessibleBy($user))
            ->when($request->query('status') === 'cancellation_requested', fn ($q) => $q->where('status', LeaveRequestStatus::Approved)->whereNotNull('cancellation_requested_at'))
            ->when($request->filled('status') && $request->query('status') !== 'cancellation_requested', fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('leave_type_id', $request->integer('type')))
            ->when($request->filled('search'), fn ($q) => $q->whereHas('employee', fn ($e) => $e->search($request->string('search')->toString())))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $view = view('admin.leave.requests', [
            'requests' => $requests,
            'types' => LeaveType::query()->orderBy('name')->pluck('name', 'id'),
        ]);

        return $request->hasHeader('X-Partial') ? $view->fragment('table') : $view;
    }

    public function cancel(Request $request, LeaveRequest $leaveRequest, LeaveService $leave): JsonResponse|RedirectResponse
    {
        Gate::authorize('manage', $leaveRequest);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $leave->cancelApproved($leaveRequest, $request->user(), $data['reason']);

        return $this->respond($request, __('Leave cancelled and balance restored.'));
    }

    public function attachment(LeaveRequest $leaveRequest): StreamedResponse
    {
        Gate::authorize('view', $leaveRequest);
        abort_unless($leaveRequest->attachment_path && Storage::disk('local')->exists($leaveRequest->attachment_path), 404);

        return Storage::disk('local')->download($leaveRequest->attachment_path, $leaveRequest->attachment_name);
    }

    public function balances(Request $request, SettingsService $settings): View|string
    {
        $user = $request->user();
        $year = (int) $request->integer('year', $settings->today()->year);

        $balances = LeaveBalance::query()
            ->with(['employee.department', 'leaveType', 'transactions' => fn ($q) => $q->with('creator')->latest('id')->limit(5)])
            ->where('year', $year)
            ->whereHas('employee', fn ($q) => $q->accessibleBy($user)->search($request->string('search')->toString())
                ->when($request->filled('department'), fn ($d) => $d->where('department_id', $request->integer('department'))))
            ->when($request->filled('type'), fn ($q) => $q->where('leave_type_id', $request->integer('type')))
            ->join('employees', 'employees.id', '=', 'leave_balances.employee_id')
            ->orderBy('employees.full_name')
            ->select('leave_balances.*')
            ->paginate(25)
            ->withQueryString();

        $view = view('admin.leave.balances', [
            'balances' => $balances,
            'year' => $year,
            'types' => LeaveType::query()->orderBy('name')->pluck('name', 'id'),
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id'),
        ]);

        return $request->hasHeader('X-Partial') ? $view->fragment('table') : $view;
    }

    public function adjust(Request $request, LeaveBalance $balance, LeaveService $leave): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->canAccessEmployee($balance->employee), 403);
        abort_if($balance->employee->user_id === $request->user()->id, 403, __('You cannot adjust your own leave balance.'));

        $data = $request->validate([
            'days' => ['required', 'numeric', 'between:-365,365', 'not_in:0', 'multiple_of:0.5'],
            'remarks' => ['required', 'string', 'max:500'],
        ]);

        $leave->adjust($balance, (float) $data['days'], $data['remarks'], $request->user());

        return $this->respond($request, __('Leave balance adjusted.'));
    }

    public function allocate(Request $request, LeaveService $leave): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['year' => ['required', 'integer', 'between:2000,2100']]);
        $stats = $leave->allocateYear((int) $data['year']);

        return $this->respond($request, __('Allocation complete: :a new balances, :c carried forward, :e expired.', ['a' => $stats['allocated'], 'c' => $stats['carried'], 'e' => $stats['expired']]), route('leave.balances.index', ['year' => $data['year']]));
    }

    public function calendar(Request $request, SettingsService $settings): View
    {
        $user = $request->user();
        abort_unless($user->can('leave.manage') || $user->can('leave.approve'), 403);

        $month = $request->date('month', 'Y-m') ? CarbonImmutable::parse($request->date('month', 'Y-m')) : $settings->today();
        $start = $month->startOfMonth();
        $end = $month->endOfMonth();

        $leaves = LeaveRequest::query()
            ->with(['employee', 'leaveType'])
            ->whereIn('status', [LeaveRequestStatus::Approved, LeaveRequestStatus::Pending])
            ->whereHas('employee', fn ($q) => $q->accessibleBy($user))
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->get();

        $days = [];

        for ($date = $start; $date->lessThanOrEqualTo($end); $date = $date->addDay()) {
            $days[$date->toDateString()] = $leaves->filter(fn (LeaveRequest $l) => $l->start_date->toDateString() <= $date->toDateString() && $l->end_date->toDateString() >= $date->toDateString())->values();
        }

        return view('admin.leave.calendar', ['month' => $start, 'days' => $days]);
    }
}
