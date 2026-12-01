<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use Carbon\CarbonInterface;

/**
 * Pure attendance rules: lateness, early departure, worked duration, overtime eligibility and status.
 * Rules are read from the shift snapshot stored on the attendance so history never changes retroactively.
 */
class AttendanceCalculationService
{
    public function __construct(private SettingsService $settings) {}

    /**
     * Late when signing in strictly after scheduled start + grace. Late minutes count from scheduled start.
     *
     * @return array{is_late: bool, late_minutes: int}
     */
    public function arrival(CarbonInterface $scheduledStart, int $graceMinutes, CarbonInterface $signIn): array
    {
        $threshold = $scheduledStart->copy()->addMinutes($graceMinutes);

        if ($signIn->lessThanOrEqualTo($threshold)) {
            return ['is_late' => false, 'late_minutes' => 0];
        }

        return ['is_late' => true, 'late_minutes' => (int) floor($scheduledStart->diffInSeconds($signIn) / 60)];
    }

    /**
     * Recalculate every derived field of an attendance from its sign-in/out and shift snapshot.
     */
    public function evaluate(Attendance $attendance, bool $isWorkingDay): Attendance
    {
        $snapshot = $attendance->shift_snapshot ?? [];

        if ($attendance->sign_in_at === null) {
            return $attendance;
        }

        if ($isWorkingDay && $attendance->scheduled_start_at) {
            $arrival = $this->arrival($attendance->scheduled_start_at, (int) ($snapshot['grace_minutes'] ?? 0), $attendance->sign_in_at);
        } else {
            $arrival = ['is_late' => false, 'late_minutes' => 0];
        }

        $attendance->is_late = $arrival['is_late'];
        $attendance->late_minutes = $arrival['late_minutes'];

        if ($attendance->sign_out_at === null) {
            $attendance->worked_minutes = 0;
            $attendance->overtime_minutes = 0;
            $attendance->is_early_departure = false;
            $attendance->early_departure_minutes = 0;
            $attendance->status = $isWorkingDay
                ? ($arrival['is_late'] ? AttendanceStatus::Late : AttendanceStatus::Present)
                : AttendanceStatus::Present;

            return $attendance;
        }

        $gross = max(0, (int) floor($attendance->sign_in_at->diffInSeconds($attendance->sign_out_at) / 60));
        $worked = $this->settings->get('attendance.deduct_break')
            ? max(0, $gross - (int) ($snapshot['break_minutes'] ?? 0))
            : $gross;

        $attendance->worked_minutes = min($worked, 65535);

        $early = 0;

        if ($isWorkingDay && $attendance->scheduled_end_at && $attendance->sign_out_at->lessThan($attendance->scheduled_end_at)) {
            $early = (int) floor($attendance->sign_out_at->diffInSeconds($attendance->scheduled_end_at) / 60);
        }

        $attendance->is_early_departure = $early > 0;
        $attendance->early_departure_minutes = $early;

        $expected = (int) ($snapshot['expected_minutes'] ?? 0);
        $threshold = (int) ($snapshot['overtime_threshold_minutes'] ?? 0);

        if (! $isWorkingDay) {
            $attendance->overtime_minutes = $attendance->worked_minutes;
        } elseif ($expected > 0 && $worked > $expected + $threshold) {
            $attendance->overtime_minutes = $worked - $expected;
        } else {
            $attendance->overtime_minutes = 0;
        }

        $attendance->status = $this->statusFor($worked, $arrival['is_late'], $isWorkingDay, $snapshot);

        return $attendance;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function statusFor(int $workedMinutes, bool $isLate, bool $isWorkingDay, array $snapshot): AttendanceStatus
    {
        if (! $isWorkingDay) {
            return AttendanceStatus::Present;
        }

        $minimum = (int) ($snapshot['min_work_minutes'] ?? 0);
        $halfDay = (int) ($snapshot['half_day_minutes'] ?? 0);

        if ($halfDay > 0 && $workedMinutes < $halfDay && $this->settings->get('attendance.mark_absent_below_half_day')) {
            return AttendanceStatus::Absent;
        }

        if ($minimum > 0 && $workedMinutes < $minimum) {
            return AttendanceStatus::HalfDay;
        }

        return $isLate ? AttendanceStatus::Late : AttendanceStatus::Present;
    }
}
