<?php

namespace App\Http\Controllers\Self;

use App\Enums\CorrectionType;
use App\Exceptions\AttendanceDeniedException;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Services\AttendanceCorrectionService;
use App\Services\AttendanceService;
use App\Services\SettingsService;
use App\Support\AttendanceCardState;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function __construct(
        private AttendanceService $attendance,
        private AttendanceCardState $cardState,
    ) {}

    public function index(Request $request, SettingsService $settings): View
    {
        $employee = $request->user()->employee;
        abort_if($employee === null, 403, __('Your account is not linked to an employee profile.'));

        $month = $request->date('month', 'Y-m') ?? $settings->today();
        $start = CarbonImmutable::parse($month)->startOfMonth();
        $end = $start->endOfMonth();

        $records = Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereDateBetween('work_date', [$start->toDateString(), $end->toDateString()])
            ->orderByDesc('work_date')
            ->get();

        $summary = $records->countBy(fn (Attendance $a) => $a->status->value);

        $corrections = AttendanceCorrection::query()
            ->with('application')
            ->where('employee_id', $employee->id)
            ->latest()
            ->limit(10)
            ->get();

        return view('self.attendance.index', [
            'employee' => $employee,
            'records' => $records,
            'summary' => $summary,
            'month' => $start,
            'corrections' => $corrections,
            'state' => $this->cardState->for($employee, $request->ip()),
            'correctionTypes' => CorrectionType::options(),
            'totalWorked' => $records->sum('worked_minutes'),
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        $employee = $request->user()->employee;
        abort_if($employee === null, 403, __('Your account is not linked to an employee profile.'));

        return response()->json(['state' => $this->cardState->for($employee, $request->ip())]);
    }

    public function signIn(Request $request): JsonResponse
    {
        return $this->perform($request, fn () => $this->attendance->signIn($request->user(), $request->ip()), __('Signed in successfully.'));
    }

    public function signOut(Request $request): JsonResponse
    {
        return $this->perform($request, fn () => $this->attendance->signOut($request->user(), $request->ip()), __('Signed out successfully.'));
    }

    public function requestCorrection(Request $request, AttendanceCorrectionService $corrections): JsonResponse|RedirectResponse
    {
        $employee = $request->user()->employee;
        abort_if($employee === null, 403);

        $data = $request->validate([
            'work_date' => ['required', 'date', 'before_or_equal:today'],
            'type' => ['required', Rule::enum(CorrectionType::class)],
            'sign_in_time' => ['nullable', 'date_format:H:i'],
            'sign_out_time' => ['nullable', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $correction = $corrections->submit($employee, $data, $request->user());

        return $this->respond($request, __('Correction request submitted (:number).', ['number' => $correction->application->tracking_number]), route('my.attendance.index'));
    }

    /**
     * @param  callable(): Attendance  $action
     */
    private function perform(Request $request, callable $action, string $successMessage): JsonResponse
    {
        $employee = $request->user()->employee;

        try {
            $action();
        } catch (AttendanceDeniedException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'reason' => $exception->reason,
                'state' => $employee ? $this->cardState->for($employee->refresh(), $request->ip()) : null,
            ], $exception->status);
        }

        return response()->json([
            'message' => $successMessage,
            'state' => $this->cardState->for($employee->refresh(), $request->ip()),
        ]);
    }
}
