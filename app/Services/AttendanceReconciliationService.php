<?php

namespace App\Services;

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\LeaveDayPart;
use App\Enums\LeaveRequestStatus;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use Carbon\CarbonImmutable;

/**
 * Idempotent reconciliation of daily attendance: absences, holidays, leave and missing sign-outs.
 * Never invents sign-in or sign-out timestamps.
 */
class AttendanceReconciliationService
{
    public function __construct(
        private ShiftResolutionService $shifts,
        private WorkCalendarService $calendar,
        private SettingsService $settings,
    ) {}

    /**
     * Create status rows for employees with no attendance on the date, once the cutoff has passed.
     *
     * @return array{created: int, updated: int, skipped: int}
     */
    public function reconcileDate(CarbonImmutable $date): array
    {
        $stats = ['created' => 0, 'updated' => 0, 'skipped' => 0];
        $now = CarbonImmutable::now();
        $cutoffMinutes = (int) $this->settings->get('attendance.absence_cutoff_minutes', 120);
        $day = $date->toDateString();

        Employee::query()
            ->employed()
            ->whereDate('joining_date', '<=', $day)
            ->where(fn ($q) => $q->whereNull('exit_date')->orWhereDate('exit_date', '>=', $day))
            ->chunkById(200, function ($employees) use ($date, $day, $now, $cutoffMinutes, &$stats): void {
                $existing = Attendance::query()
                    ->whereIn('employee_id', $employees->pluck('id'))
                    ->whereDate('work_date', $day)
                    ->get()
                    ->keyBy('employee_id');

                $leaves = LeaveRequest::query()
                    ->whereIn('employee_id', $employees->pluck('id'))
                    ->where('status', LeaveRequestStatus::Approved)
                    ->where('day_part', LeaveDayPart::Full)
                    ->whereDate('start_date', '<=', $day)
                    ->whereDate('end_date', '>=', $day)
                    ->pluck('employee_id')
                    ->flip();

                foreach ($employees as $employee) {
                    $attendance = $existing->get($employee->id);
                    $onLeave = $leaves->has($employee->id);

                    if ($attendance) {
                        if ($onLeave && $attendance->sign_in_at === null && $attendance->status !== AttendanceStatus::OnLeave) {
                            $attendance->update(['status' => AttendanceStatus::OnLeave]);
                            $stats['updated']++;
                        }

                        continue;
                    }

                    $shift = $this->shifts->resolve($employee, $date);
                    $nonWorking = $this->calendar->nonWorkingStatus($employee, $date);
                    $schedule = $shift ? $this->shifts->schedule($shift, $date) : null;

                    if ($nonWorking === null && ! $onLeave) {
                        $cutoff = $schedule ? $schedule['end']->addMinutes($cutoffMinutes) : $date->endOfDay();

                        if ($now->lessThan($cutoff)) {
                            $stats['skipped']++;

                            continue;
                        }
                    }

                    Attendance::query()->create([
                        'employee_id' => $employee->id,
                        'work_date' => $day,
                        'shift_id' => $shift?->id,
                        'shift_snapshot' => $shift?->snapshot(),
                        'scheduled_start_at' => $schedule['start'] ?? null,
                        'scheduled_end_at' => $schedule['end'] ?? null,
                        'status' => $onLeave ? AttendanceStatus::OnLeave : ($nonWorking ?? AttendanceStatus::Absent),
                        'sign_in_method' => AttendanceMethod::System,
                    ]);

                    $stats['created']++;
                }
            });

        return $stats;
    }

    /**
     * Flag attendance sessions whose sign-out window passed without a sign-out as Incomplete.
     */
    public function flagMissingSignOuts(): int
    {
        $windowHours = (int) $this->settings->get('attendance.sign_out_window_hours', 8);
        $count = 0;

        Attendance::query()
            ->whereNotNull('sign_in_at')
            ->whereNull('sign_out_at')
            ->where('status', '!=', AttendanceStatus::Incomplete)
            ->whereNotNull('scheduled_end_at')
            ->where('scheduled_end_at', '<', now()->subHours($windowHours))
            ->chunkById(200, function ($attendances) use (&$count): void {
                foreach ($attendances as $attendance) {
                    $attendance->update(['status' => AttendanceStatus::Incomplete]);
                    $count++;
                }
            });

        return $count;
    }
}
