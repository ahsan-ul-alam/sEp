<?php

namespace App\Http\Controllers\Self;

use App\Enums\LeaveDayPart;
use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\LeaveCalculationService;
use App\Services\LeaveService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveController extends Controller
{
    public function index(Request $request, LeaveService $leave, SettingsService $settings): View
    {
        $employee = $request->user()->employee;
        abort_if($employee === null, 403, __('Your account is not linked to an employee profile.'));

        $year = (int) $request->integer('year', $settings->today()->year);
        $types = LeaveType::query()->where('is_active', true)->orderBy('name')->get()->filter(fn (LeaveType $t) => $t->appliesTo($employee));

        $balances = $types->map(fn (LeaveType $type) => [
            'type' => $type,
            'balance' => $leave->balanceFor($employee, $type, $year),
            'pending' => $leave->pendingDays($employee, $type, $year),
        ]);

        $requests = LeaveRequest::query()
            ->with(['leaveType', 'application'])
            ->where('employee_id', $employee->id)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('self.leave.index', [
            'employee' => $employee,
            'year' => $year,
            'balances' => $balances,
            'types' => $types,
            'requests' => $requests,
            'dayParts' => LeaveDayPart::options(),
        ]);
    }

    /**
     * Live calculation of chargeable days for the leave form (AJAX).
     */
    public function preview(Request $request, LeaveCalculationService $calculator): JsonResponse
    {
        $employee = $request->user()->employee;
        abort_if($employee === null, 403);

        $data = $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'day_part' => ['required', Rule::enum(LeaveDayPart::class)],
        ]);

        $start = CarbonImmutable::parse($data['start_date']);
        $end = CarbonImmutable::parse($data['end_date']);

        if ($start->diffInDays($end) > 366) {
            return response()->json(['days' => 0]);
        }

        return response()->json(['days' => $calculator->countDays($employee, $start, $end, LeaveDayPart::from($data['day_part']))]);
    }

    public function store(Request $request, LeaveService $leave): JsonResponse|RedirectResponse
    {
        $employee = $request->user()->employee;
        abort_if($employee === null, 403);

        $data = $request->validate([
            'leave_type_id' => ['required', 'integer', Rule::exists('leave_types', 'id')->where('is_active', true)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'day_part' => ['required', Rule::enum(LeaveDayPart::class)],
            'reason' => ['required', 'string', 'max:2000'],
            'emergency_contact' => ['nullable', 'string', 'max:255'],
            'attachment' => ['nullable', 'file', 'max:'.config('hr.uploads.max_kb'), 'mimes:'.config('hr.uploads.document_mimes')],
        ]);

        $request->validate(['end_date' => [fn ($attr, $value, $fail) => CarbonImmutable::parse($data['start_date'])->diffInDays(CarbonImmutable::parse($value)) > 366 ? $fail(__('Leave cannot exceed one year.')) : null]]);

        $leaveRequest = $leave->submit($employee, $data, $request->file('attachment'), $request->user());

        return $this->respond($request, __('Leave application submitted (:number).', ['number' => $leaveRequest->application->tracking_number]), route('my.leave.index'));
    }

    public function requestCancellation(Request $request, LeaveRequest $leaveRequest, LeaveService $leave): JsonResponse|RedirectResponse
    {
        Gate::authorize('own', $leaveRequest);

        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $leave->requestCancellation($leaveRequest, $request->user(), $data['reason']);

        return $this->respond($request, __('Cancellation request sent to HR.'), route('my.leave.index'));
    }

    public function attachment(LeaveRequest $leaveRequest): StreamedResponse
    {
        Gate::authorize('view', $leaveRequest);
        abort_unless($leaveRequest->attachment_path && Storage::disk('local')->exists($leaveRequest->attachment_path), 404);

        return Storage::disk('local')->download($leaveRequest->attachment_path, $leaveRequest->attachment_name);
    }
}
