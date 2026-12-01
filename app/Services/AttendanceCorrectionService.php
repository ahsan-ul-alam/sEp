<?php

namespace App\Services;

use App\Enums\ApplicationHandler;
use App\Enums\AttendanceMethod;
use App\Enums\CorrectionType;
use App\Enums\LeaveRequestStatus;
use App\Enums\PayrollPeriodStatus;
use App\Models\Application;
use App\Models\ApplicationType;
use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Attendance corrections (employee requests and HR manual adjustments) and overtime approval.
 * Original values are always preserved on the correction record and in the audit log.
 */
class AttendanceCorrectionService
{
    public function __construct(
        private ApplicationWorkflowService $workflow,
        private ShiftResolutionService $shifts,
        private WorkCalendarService $calendar,
        private AttendanceCalculationService $calculator,
        private SettingsService $settings,
        private AuditLogService $audit,
    ) {}

    /**
     * @param  array{work_date: string, type: string, sign_in_time?: string|null, sign_out_time?: string|null, reason: string}  $data
     */
    public function submit(Employee $employee, array $data, User $actor): AttendanceCorrection
    {
        [$workDate, $signIn, $signOut, $type] = $this->validateRequest($employee, $data);

        $pending = AttendanceCorrection::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $workDate->toDateString())
            ->where('status', LeaveRequestStatus::Pending)
            ->exists();

        if ($pending) {
            throw ValidationException::withMessages(['work_date' => __('A correction request for this date is already pending.')]);
        }

        $applicationType = ApplicationType::query()->where('handler', ApplicationHandler::AttendanceCorrection)->where('is_active', true)->first();

        if ($applicationType === null) {
            throw ValidationException::withMessages(['type' => __('Attendance corrections are not configured. Please contact HR.')]);
        }

        return DB::transaction(function () use ($employee, $workDate, $signIn, $signOut, $type, $data, $actor, $applicationType): AttendanceCorrection {
            $application = $this->workflow->submit($employee, $applicationType, [
                'subject' => __(':type for :date', ['type' => $type->label(), 'date' => format_date($workDate)]),
                'description' => $data['reason'],
            ], [], [], $actor);

            return AttendanceCorrection::query()->create([
                'employee_id' => $employee->id,
                'application_id' => $application->id,
                'attendance_id' => Attendance::query()->where('employee_id', $employee->id)->whereDate('work_date', $workDate->toDateString())->value('id'),
                'work_date' => $workDate->toDateString(),
                'type' => $type,
                'requested_sign_in_at' => $signIn,
                'requested_sign_out_at' => $signOut,
                'reason' => $data['reason'],
                'status' => LeaveRequestStatus::Pending,
            ]);
        });
    }

    /**
     * HR manual adjustment: recorded as an already-approved correction with a mandatory reason.
     *
     * @param  array{work_date: string, type: string, sign_in_time?: string|null, sign_out_time?: string|null, reason: string}  $data
     */
    public function manualAdjust(Employee $employee, array $data, User $actor): AttendanceCorrection
    {
        if ($employee->user_id === $actor->id) {
            throw ValidationException::withMessages(['work_date' => __('You cannot adjust your own attendance.')]);
        }

        [$workDate, $signIn, $signOut, $type] = $this->validateRequest($employee, $data);

        return DB::transaction(function () use ($employee, $workDate, $signIn, $signOut, $type, $data, $actor): AttendanceCorrection {
            $correction = AttendanceCorrection::query()->create([
                'employee_id' => $employee->id,
                'work_date' => $workDate->toDateString(),
                'type' => $type,
                'requested_sign_in_at' => $signIn,
                'requested_sign_out_at' => $signOut,
                'reason' => $data['reason'],
                'status' => LeaveRequestStatus::Pending,
            ]);

            $this->apply($correction, $actor);

            return $correction->refresh();
        });
    }

    public function applyApproval(Application $application, User $actor): void
    {
        $correction = AttendanceCorrection::query()->where('application_id', $application->id)->lockForUpdate()->first();

        if ($correction === null || $correction->status !== LeaveRequestStatus::Pending) {
            throw ValidationException::withMessages(['status' => __('The correction request is not pending.')]);
        }

        $this->apply($correction, $actor);
    }

    public function applyTermination(Application $application, User $actor, string $outcome): void
    {
        AttendanceCorrection::query()
            ->where('application_id', $application->id)
            ->where('status', LeaveRequestStatus::Pending)
            ->update([
                'status' => $outcome === 'rejected' ? LeaveRequestStatus::Rejected : LeaveRequestStatus::Cancelled,
                'decided_by' => $actor->id,
                'decided_at' => now(),
            ]);
    }

    /**
     * Apply an approved correction to the attendance record without discarding the original values.
     */
    public function apply(AttendanceCorrection $correction, User $actor): Attendance
    {
        $employee = $correction->employee;
        $workDate = CarbonImmutable::parse($correction->work_date->toDateString());

        $this->assertPayrollOpen($employee, $workDate);

        $attendance = Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $workDate->toDateString())
            ->lockForUpdate()
            ->first();

        $original = $attendance ? [
            'sign_in_at' => $attendance->sign_in_at?->toIso8601String(),
            'sign_out_at' => $attendance->sign_out_at?->toIso8601String(),
            'status' => $attendance->status->value,
            'worked_minutes' => $attendance->worked_minutes,
        ] : null;

        if ($attendance === null || $attendance->shift_snapshot === null) {
            $shift = $this->shifts->resolve($employee, $workDate);

            if ($shift === null) {
                throw ValidationException::withMessages(['work_date' => __('No shift applies to this date.')]);
            }

            $schedule = $this->shifts->schedule($shift, $workDate);
            $attendance ??= new Attendance(['employee_id' => $employee->id, 'work_date' => $workDate->toDateString()]);
            $attendance->fill([
                'shift_id' => $shift->id,
                'shift_snapshot' => $shift->snapshot(),
                'scheduled_start_at' => $schedule['start'],
                'scheduled_end_at' => $schedule['end'],
            ]);
        }

        if ($correction->requested_sign_in_at) {
            $attendance->sign_in_at = $correction->requested_sign_in_at;
            $attendance->sign_in_method = AttendanceMethod::Correction;
        }

        if ($correction->requested_sign_out_at) {
            $attendance->sign_out_at = $correction->requested_sign_out_at;
            $attendance->sign_out_method = AttendanceMethod::Correction;
        }

        if ($attendance->sign_in_at === null) {
            throw ValidationException::withMessages(['sign_in_time' => __('A sign-in time is required because no sign-in exists for this date.')]);
        }

        if ($attendance->sign_out_at && $attendance->sign_out_at->lessThanOrEqualTo($attendance->sign_in_at)) {
            throw ValidationException::withMessages(['sign_out_time' => __('Sign-out must be after sign-in.')]);
        }

        $attendance->is_corrected = true;
        $this->calculator->evaluate($attendance, $this->calendar->nonWorkingStatus($employee, $workDate) === null);
        $attendance->save();

        $applied = [
            'sign_in_at' => $attendance->sign_in_at?->toIso8601String(),
            'sign_out_at' => $attendance->sign_out_at?->toIso8601String(),
            'status' => $attendance->status->value,
            'worked_minutes' => $attendance->worked_minutes,
        ];

        $correction->update([
            'attendance_id' => $attendance->id,
            'status' => LeaveRequestStatus::Approved,
            'original_values' => $original,
            'applied_values' => $applied,
            'decided_by' => $actor->id,
            'decided_at' => now(),
        ]);

        $this->audit->log('attendance.corrected', $attendance, $original, $applied + ['correction_id' => $correction->id, 'reason' => $correction->reason]);

        return $attendance;
    }

    /**
     * Approve payable overtime (capped at the eligible overtime recorded on the attendance).
     */
    public function approveOvertime(Application $application, User $actor): void
    {
        $date = $application->fieldValue('work_date');
        $minutes = (int) $application->fieldValue('minutes');

        $attendance = $date ? Attendance::query()
            ->where('employee_id', $application->employee_id)
            ->whereDate('work_date', CarbonImmutable::parse($date)->toDateString())
            ->lockForUpdate()
            ->first() : null;

        if ($attendance === null || $attendance->sign_out_at === null) {
            throw ValidationException::withMessages(['status' => __('No completed attendance exists for the requested overtime date.')]);
        }

        if ($attendance->overtime_minutes <= 0) {
            throw ValidationException::withMessages(['status' => __('No eligible overtime was recorded for this date.')]);
        }

        $this->assertPayrollOpen($application->employee, CarbonImmutable::parse($attendance->work_date->toDateString()));

        $old = $attendance->approved_overtime_minutes;
        $approved = min(max(0, $minutes), $attendance->overtime_minutes);
        $attendance->update(['approved_overtime_minutes' => $approved]);

        $this->audit->log('attendance.overtime_approved', $attendance, ['approved_overtime_minutes' => $old], [
            'approved_overtime_minutes' => $approved, 'requested' => $minutes, 'application' => $application->tracking_number,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: CarbonImmutable, 1: CarbonImmutable|null, 2: CarbonImmutable|null, 3: CorrectionType}
     */
    private function validateRequest(Employee $employee, array $data): array
    {
        $timezone = $this->settings->timezone();
        $workDate = CarbonImmutable::parse($data['work_date'], $timezone)->startOfDay();
        $type = CorrectionType::from($data['type']);

        if ($workDate->greaterThan($this->settings->today())) {
            throw ValidationException::withMessages(['work_date' => __('Corrections cannot be requested for future dates.')]);
        }

        if ($workDate->lessThan(CarbonImmutable::parse($employee->joining_date->toDateString(), $timezone))) {
            throw ValidationException::withMessages(['work_date' => __('The date is before your joining date.')]);
        }

        $signIn = ! empty($data['sign_in_time']) ? CarbonImmutable::parse($workDate->toDateString().' '.$data['sign_in_time'], $timezone) : null;
        $signOut = ! empty($data['sign_out_time']) ? CarbonImmutable::parse($workDate->toDateString().' '.$data['sign_out_time'], $timezone) : null;

        if ($signIn && $signOut && $signOut->lessThanOrEqualTo($signIn)) {
            $signOut = $signOut->addDay();
        }

        if ($type === CorrectionType::ForgotSignIn && $signIn === null) {
            throw ValidationException::withMessages(['sign_in_time' => __('Please provide the sign-in time.')]);
        }

        if ($type === CorrectionType::ForgotSignOut && $signOut === null) {
            throw ValidationException::withMessages(['sign_out_time' => __('Please provide the sign-out time.')]);
        }

        if ($signIn === null && $signOut === null) {
            throw ValidationException::withMessages(['sign_in_time' => __('Please provide at least one corrected time.')]);
        }

        if (($signIn && $signIn->isFuture()) || ($signOut && $signOut->isFuture())) {
            throw ValidationException::withMessages(['sign_out_time' => __('Corrected times cannot be in the future.')]);
        }

        $this->assertPayrollOpen($employee, $workDate);

        return [$workDate, $signIn?->utc(), $signOut?->utc(), $type];
    }

    private function assertPayrollOpen(Employee $employee, CarbonImmutable $date): void
    {
        $locked = Payroll::query()
            ->where('employee_id', $employee->id)
            ->whereHas('period', fn ($q) => $q
                ->whereDate('start_date', '<=', $date->toDateString())
                ->whereDate('end_date', '>=', $date->toDateString())
                ->whereNotIn('status', [PayrollPeriodStatus::Draft, PayrollPeriodStatus::Calculated, PayrollPeriodStatus::UnderReview]))
            ->exists();

        if ($locked) {
            throw ValidationException::withMessages(['work_date' => __('Payroll for this date has been approved; attendance can no longer be changed. Use a payroll adjustment instead.')]);
        }
    }
}
