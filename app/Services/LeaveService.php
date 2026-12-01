<?php

namespace App\Services;

use App\Enums\ApplicationHandler;
use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\LeaveDayPart;
use App\Enums\LeaveRequestStatus;
use App\Models\Application;
use App\Models\ApplicationType;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveService
{
    public function __construct(
        private LeaveCalculationService $calculator,
        private ApplicationWorkflowService $workflow,
        private SettingsService $settings,
        private AuditLogService $audit,
        private NotificationService $notifications,
        private WorkCalendarService $calendar,
        private ShiftResolutionService $shifts,
    ) {}

    /**
     * Get (creating and allocating if needed) the balance for an employee/type/year.
     */
    public function balanceFor(Employee $employee, LeaveType $type, int $year, ?User $actor = null): LeaveBalance
    {
        $balance = LeaveBalance::query()->firstOrCreate(
            ['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year],
            ['entitled' => $type->annual_entitlement],
        );

        if ($balance->wasRecentlyCreated && (float) $type->annual_entitlement > 0) {
            $balance->transactions()->create([
                'type' => 'allocation',
                'days' => $type->annual_entitlement,
                'remarks' => __('Annual allocation for :year', ['year' => $year]),
                'created_by' => $actor?->id,
                'created_at' => now(),
            ]);
        }

        return $balance;
    }

    /**
     * Days pending approval for an employee/type in a year (reserved against the balance).
     */
    public function pendingDays(Employee $employee, LeaveType $type, int $year, ?int $exceptRequestId = null): float
    {
        return (float) LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('leave_type_id', $type->id)
            ->where('status', LeaveRequestStatus::Pending)
            ->whereYear('start_date', $year)
            ->when($exceptRequestId, fn ($q) => $q->whereKeyNot($exceptRequestId))
            ->sum('days');
    }

    /**
     * Submit a leave application through the shared workflow.
     *
     * @param  array{leave_type_id: int, start_date: string, end_date: string, day_part: string, reason: string, emergency_contact?: string|null}  $data
     */
    public function submit(Employee $employee, array $data, ?UploadedFile $attachment, User $actor): LeaveRequest
    {
        $type = LeaveType::query()->findOrFail($data['leave_type_id']);
        $start = CarbonImmutable::parse($data['start_date']);
        $end = CarbonImmutable::parse($data['end_date']);
        $dayPart = LeaveDayPart::from($data['day_part']);
        $today = $this->settings->today();

        if (! $type->is_active || ! $type->appliesTo($employee)) {
            throw ValidationException::withMessages(['leave_type_id' => __('This leave type is not available to you.')]);
        }

        if ($dayPart->isHalf() && (! $type->allow_half_day || ! $start->isSameDay($end))) {
            throw ValidationException::withMessages(['day_part' => __('Half-day leave must be a single day and allowed for this leave type.')]);
        }

        if (! $this->settings->get('leave.allow_backdated_requests', true) && $start->lessThan($today)) {
            throw ValidationException::withMessages(['start_date' => __('Backdated leave requests are not allowed.')]);
        }

        if ($type->min_notice_days > 0 && $start->greaterThanOrEqualTo($today) && $today->diffInDays($start) < $type->min_notice_days) {
            throw ValidationException::withMessages(['start_date' => __('This leave type requires at least :days days of notice.', ['days' => $type->min_notice_days])]);
        }

        $overlap = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', [LeaveRequestStatus::Pending, LeaveRequestStatus::Approved])
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages(['start_date' => __('You already have a pending or approved leave overlapping these dates.')]);
        }

        $days = $this->calculator->countDays($employee, $start, $end, $dayPart);

        if ($days <= 0) {
            throw ValidationException::withMessages(['start_date' => __('The selected dates do not include any working days.')]);
        }

        $threshold = $type->document_required_after_days !== null ? (float) $type->document_required_after_days : 0.0;

        if ($type->requires_document && $days > $threshold && $attachment === null) {
            throw ValidationException::withMessages(['attachment' => __('A supporting document is required for this leave.')]);
        }

        $balance = $this->balanceFor($employee, $type, $start->year);
        $available = $balance->available() - $this->pendingDays($employee, $type, $start->year);

        if (! $type->allow_negative_balance && $days > $available) {
            throw ValidationException::withMessages(['leave_type_id' => __('Insufficient leave balance. Available: :days day(s).', ['days' => format_days($available)])]);
        }

        $applicationType = ApplicationType::query()->where('handler', ApplicationHandler::Leave)->where('is_active', true)->first();

        if ($applicationType === null) {
            throw ValidationException::withMessages(['leave_type_id' => __('Leave applications are not configured. Please contact HR.')]);
        }

        if (! $type->requires_manager_approval) {
            $applicationType = clone $applicationType;
            $applicationType->requires_manager_approval = false;
        }

        return DB::transaction(function () use ($employee, $type, $start, $end, $dayPart, $days, $data, $attachment, $actor, $applicationType): LeaveRequest {
            $application = $this->workflow->submit($employee, $applicationType, [
                'subject' => __(':type: :start to :end', ['type' => $type->name, 'start' => format_date($start), 'end' => format_date($end)]),
                'description' => $data['reason'],
            ], [], [], $actor);

            $path = $attachment?->store('leave/'.$employee->id, 'local');

            return LeaveRequest::query()->create([
                'employee_id' => $employee->id,
                'leave_type_id' => $type->id,
                'application_id' => $application->id,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'day_part' => $dayPart,
                'days' => $days,
                'reason' => $data['reason'],
                'emergency_contact' => $data['emergency_contact'] ?? null,
                'attachment_path' => $path,
                'attachment_name' => $attachment ? mb_substr($attachment->getClientOriginalName(), 0, 200) : null,
                'status' => LeaveRequestStatus::Pending,
            ]);
        });
    }

    /**
     * Final approval: consume balance and reflect the leave in attendance.
     */
    public function applyApproval(Application $application, User $actor): void
    {
        $request = LeaveRequest::query()->where('application_id', $application->id)->lockForUpdate()->first();

        if ($request === null || $request->status !== LeaveRequestStatus::Pending) {
            throw ValidationException::withMessages(['status' => __('The leave request is not pending.')]);
        }

        $type = $request->leaveType;
        $employee = $request->employee;
        $balance = LeaveBalance::query()->whereKey($this->balanceFor($employee, $type, $request->start_date->year)->id)->lockForUpdate()->first();

        if (! $type->allow_negative_balance && (float) $request->days > $balance->available()) {
            throw ValidationException::withMessages(['status' => __('Insufficient leave balance to approve this request.')]);
        }

        $request->update(['status' => LeaveRequestStatus::Approved]);
        $balance->update(['used' => (float) $balance->used + (float) $request->days]);
        $balance->transactions()->create([
            'type' => 'usage',
            'days' => -1 * (float) $request->days,
            'leave_request_id' => $request->id,
            'remarks' => $application->tracking_number,
            'created_by' => $actor->id,
            'created_at' => now(),
        ]);

        if ($request->day_part === LeaveDayPart::Full) {
            $this->markAttendanceOnLeave($request);
        }
    }

    public function applyTermination(Application $application, string $outcome): void
    {
        LeaveRequest::query()
            ->where('application_id', $application->id)
            ->where('status', LeaveRequestStatus::Pending)
            ->update([
                'status' => $outcome === 'rejected' ? LeaveRequestStatus::Rejected : LeaveRequestStatus::Cancelled,
                'cancelled_at' => $outcome === 'cancelled' ? now() : null,
            ]);
    }

    /**
     * Employee asks to cancel an approved leave that has not started yet.
     */
    public function requestCancellation(LeaveRequest $request, User $actor, string $reason): void
    {
        if ($request->status !== LeaveRequestStatus::Approved || $request->cancellation_requested_at !== null) {
            throw ValidationException::withMessages(['reason' => __('Cancellation cannot be requested for this leave.')]);
        }

        if ($request->start_date->lessThanOrEqualTo($this->settings->today())) {
            throw ValidationException::withMessages(['reason' => __('Leave that has already started cannot be cancelled by request. Please contact HR.')]);
        }

        $request->update(['cancellation_requested_at' => now(), 'cancellation_reason' => $reason]);

        $this->notifications->send(
            $this->notifications->usersWithPermission('leave.manage')->reject(fn (User $u) => $u->id === $actor->id),
            'leave', __('Leave cancellation requested'),
            __(':employee requested cancellation of approved leave (:start – :end).', [
                'employee' => $request->employee->full_name,
                'start' => format_date($request->start_date),
                'end' => format_date($request->end_date),
            ]),
            route('leave.requests.index', ['status' => 'cancellation_requested']),
        );
    }

    /**
     * Authorised cancellation of an approved leave: restores the balance and reverts attendance.
     */
    public function cancelApproved(LeaveRequest $request, User $actor, string $reason): void
    {
        if ($request->employee->user_id === $actor->id) {
            throw ValidationException::withMessages(['reason' => __('You cannot process your own leave cancellation.')]);
        }

        DB::transaction(function () use ($request, $actor, $reason): void {
            $request = LeaveRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($request->status !== LeaveRequestStatus::Approved) {
                throw ValidationException::withMessages(['reason' => __('Only approved leave can be cancelled.')]);
            }

            $balance = $this->balanceFor($request->employee, $request->leaveType, $request->start_date->year);
            $balance->update(['used' => max(0, (float) $balance->used - (float) $request->days)]);
            $balance->transactions()->create([
                'type' => 'reversal',
                'days' => (float) $request->days,
                'leave_request_id' => $request->id,
                'remarks' => $reason,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);

            $request->update(['status' => LeaveRequestStatus::Cancelled, 'cancelled_at' => now()]);

            Attendance::query()
                ->where('employee_id', $request->employee_id)
                ->whereDateBetween('work_date', [$request->start_date->toDateString(), $request->end_date->toDateString()])
                ->where('status', AttendanceStatus::OnLeave)
                ->whereNull('sign_in_at')
                ->delete();

            $this->audit->log('leave.cancelled', $request, ['status' => 'approved'], ['status' => 'cancelled', 'reason' => $reason]);
        });

        $this->notifications->toEmployee($request->employee, 'leave', __('Leave cancelled'),
            __('Your leave from :start to :end has been cancelled and the balance restored.', ['start' => format_date($request->start_date), 'end' => format_date($request->end_date)]),
            route('my.leave.index'));
    }

    public function adjust(LeaveBalance $balance, float $days, string $remarks, User $actor): void
    {
        DB::transaction(function () use ($balance, $days, $remarks, $actor): void {
            $old = (float) $balance->adjusted;
            $balance->update(['adjusted' => $old + $days]);
            $balance->transactions()->create([
                'type' => 'adjustment',
                'days' => $days,
                'remarks' => $remarks,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);

            $this->audit->log('leave_balance.adjusted', $balance, ['adjusted' => $old], ['adjusted' => $old + $days, 'remarks' => $remarks]);
        });
    }

    /**
     * Idempotently allocate balances for a year, carrying forward and expiring the previous year.
     *
     * @return array{allocated: int, carried: int, expired: int}
     */
    public function allocateYear(int $year): array
    {
        $stats = ['allocated' => 0, 'carried' => 0, 'expired' => 0];
        $types = LeaveType::query()->where('is_active', true)->get();

        Employee::query()->employed()->chunkById(200, function ($employees) use ($types, $year, &$stats): void {
            foreach ($employees as $employee) {
                $result = $this->allocateYearFor($employee, $year, $types);

                foreach ($result as $key => $value) {
                    $stats[$key] += $value;
                }
            }
        });

        return $stats;
    }

    /**
     * Idempotently allocate one employee's balances for a year (with carry-forward and expiry).
     *
     * @param  Collection<int, LeaveType>|null  $types
     * @return array{allocated: int, carried: int, expired: int}
     */
    public function allocateYearFor(Employee $employee, int $year, ?Collection $types = null): array
    {
        $stats = ['allocated' => 0, 'carried' => 0, 'expired' => 0];
        $types ??= LeaveType::query()->where('is_active', true)->get();

        foreach ($types as $type) {
            if (! $type->appliesTo($employee)) {
                continue;
            }

            DB::transaction(function () use ($employee, $type, $year, &$stats): void {
                $balance = $this->balanceFor($employee, $type, $year);
                $stats['allocated'] += $balance->wasRecentlyCreated ? 1 : 0;

                $previous = LeaveBalance::query()->where([
                    'employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year - 1,
                ])->lockForUpdate()->first();

                if ($previous === null || $previous->transactions()->where('type', 'expiry')->exists()) {
                    return;
                }

                $remaining = max(0.0, $previous->available());
                $carry = $type->carry_forward_enabled ? min($remaining, (float) $type->max_carry_forward) : 0.0;

                if ($carry > 0) {
                    $balance->update(['carried_forward' => (float) $balance->carried_forward + $carry]);
                    $balance->transactions()->create([
                        'type' => 'carry_forward', 'days' => $carry,
                        'remarks' => __('Carried forward from :year', ['year' => $year - 1]), 'created_at' => now(),
                    ]);
                    $stats['carried']++;
                }

                if ($carry > 0) {
                    $previous->transactions()->create([
                        'type' => 'carry_forward_out', 'days' => -1 * $carry,
                        'remarks' => __('Carried to :year', ['year' => $year]), 'created_at' => now(),
                    ]);
                }

                $expire = $remaining - $carry;
                $previous->update([
                    'expired' => (float) $previous->expired + $expire,
                    'carried_out' => (float) $previous->carried_out + $carry,
                ]);
                $previous->transactions()->create([
                    'type' => 'expiry', 'days' => -1 * $expire,
                    'remarks' => __('Year-end expiry'), 'created_at' => now(),
                ]);
                $stats['expired'] += $expire > 0 ? 1 : 0;
            });
        }

        return $stats;
    }

    /**
     * Reflect approved full-day leave in attendance for dates up to today.
     */
    public function markAttendanceOnLeave(LeaveRequest $request): void
    {
        $today = $this->settings->today()->toDateString();
        $employee = $request->employee;
        $overridePresence = (bool) $this->settings->get('attendance.leave_overrides_presence', false);

        foreach ($this->calculator->chargeableDates($employee, $request->start_date, $request->end_date) as $date) {
            if ($date > $today) {
                continue;
            }

            $attendance = Attendance::query()->where('employee_id', $employee->id)->whereDate('work_date', $date)->first();

            if ($attendance === null) {
                $shift = $this->shifts->resolve($employee, CarbonImmutable::parse($date));

                Attendance::query()->create([
                    'employee_id' => $employee->id,
                    'work_date' => $date,
                    'shift_id' => $shift?->id,
                    'shift_snapshot' => $shift?->snapshot(),
                    'status' => AttendanceStatus::OnLeave,
                    'sign_in_method' => AttendanceMethod::System,
                ]);

                continue;
            }

            if ($attendance->sign_in_at === null || $overridePresence) {
                $attendance->update(['status' => AttendanceStatus::OnLeave]);
            }
        }
    }
}
