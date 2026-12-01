<?php

namespace App\Services;

use App\Enums\ApplicationHandler;
use App\Models\Application;
use App\Models\AttendanceException;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Remote-work / official outside duty exceptions. Always explicitly approved and audited.
 */
class AttendanceExceptionService
{
    public function createFromApplication(Application $application, User $actor): AttendanceException
    {
        $start = $application->fieldValue('start_date');
        $end = $application->fieldValue('end_date') ?: $start;

        if (! $start) {
            throw ValidationException::withMessages(['status' => __('The application does not specify a start date.')]);
        }

        return $this->create(
            $application->employee,
            $application->type->handler === ApplicationHandler::RemoteWork ? AttendanceException::TYPE_REMOTE : AttendanceException::TYPE_OUTSIDE_DUTY,
            $start,
            $end,
            $application->description,
            $actor,
            $application->id,
        );
    }

    public function create(Employee $employee, string $type, string $start, string $end, ?string $reason, User $actor, ?int $applicationId = null): AttendanceException
    {
        $startDate = CarbonImmutable::parse($start);
        $endDate = CarbonImmutable::parse($end);

        if ($endDate->lessThan($startDate)) {
            throw ValidationException::withMessages(['end_date' => __('The end date must be on or after the start date.')]);
        }

        if ($employee->user_id === $actor->id) {
            throw ValidationException::withMessages(['employee_id' => __('You cannot approve an exception for yourself.')]);
        }

        return AttendanceException::query()->create([
            'employee_id' => $employee->id,
            'type' => $type,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'reason' => $reason,
            'application_id' => $applicationId,
            'approved_by' => $actor->id,
        ]);
    }

    public function revoke(AttendanceException $exception): void
    {
        $exception->update(['revoked_at' => now()]);
    }
}
