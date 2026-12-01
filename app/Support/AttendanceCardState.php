<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\Employee;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;

/**
 * Serialises the attendance context into the JSON shape consumed by the attendance card.
 */
class AttendanceCardState
{
    public function __construct(private AttendanceService $attendance) {}

    /**
     * @return array<string, mixed>
     */
    public function for(Employee $employee, ?string $ip): array
    {
        $employee->loadMissing('office');
        $context = $this->attendance->context($employee, $ip);

        /** @var Attendance|null $record */
        $record = $context['attendance'];
        $worked = $record?->worked_minutes ?? 0;

        if ($record && $record->isOpen()) {
            $worked = (int) floor($record->sign_in_at->diffInSeconds(CarbonImmutable::now()) / 60);
        }

        return [
            'work_date' => format_date($context['work_date']),
            'office' => $employee->office?->name,
            'shift' => $context['shift'] ? [
                'name' => $context['shift']['name'],
                'start' => $context['schedule'] ? format_time($context['schedule']['start']) : $context['shift']['start_time'],
                'end' => $context['schedule'] ? format_time($context['schedule']['end']) : $context['shift']['end_time'],
            ] : null,
            'network' => [
                'status' => $context['network_status']->value,
                'label' => $context['network_status']->label(),
                'color' => $context['network_status']->color(),
                'name' => $context['network']?->name,
            ],
            'exception' => $context['exception'] ? __('Approved :type until :date', [
                'type' => $context['exception']->type === 'remote_work' ? __('remote work') : __('outside duty'),
                'date' => format_date($context['exception']->end_date),
            ]) : null,
            'attendance' => $record ? [
                'status' => $record->status->label(),
                'status_color' => $record->status->color(),
                'sign_in' => format_time($record->sign_in_at),
                'sign_out' => format_time($record->sign_out_at),
                'worked' => format_minutes($worked),
                'is_open' => $record->isOpen(),
                'is_late' => $record->is_late,
                'late_minutes' => $record->late_minutes,
                'early_minutes' => $record->early_departure_minutes,
                'overtime_minutes' => $record->overtime_minutes,
            ] : null,
            'can_sign_in' => $context['can_sign_in'],
            'can_sign_out' => $context['can_sign_out'],
            'employment_ok' => $employee->status->canRecordAttendance(),
        ];
    }
}
