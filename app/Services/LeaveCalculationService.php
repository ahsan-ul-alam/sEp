<?php

namespace App\Services;

use App\Enums\LeaveDayPart;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;

/**
 * Counts chargeable leave days, excluding the employee's weekly off days and applicable holidays.
 */
class LeaveCalculationService
{
    public function __construct(private WorkCalendarService $calendar) {}

    public function countDays(Employee $employee, CarbonInterface $start, CarbonInterface $end, LeaveDayPart $dayPart = LeaveDayPart::Full): float
    {
        if ($end->lessThan($start)) {
            return 0.0;
        }

        if ($dayPart->isHalf()) {
            if (! $start->isSameDay($end)) {
                return 0.0;
            }

            return $this->calendar->nonWorkingStatus($employee, $start) === null ? 0.5 : 0.0;
        }

        return (float) count($this->chargeableDates($employee, $start, $end));
    }

    /**
     * Working dates (Y-m-d) inside the range.
     *
     * @return array<int, string>
     */
    public function chargeableDates(Employee $employee, CarbonInterface $start, CarbonInterface $end): array
    {
        $dates = [];

        foreach (CarbonPeriod::create($start->toDateString(), $end->toDateString()) as $date) {
            $date = CarbonImmutable::instance($date);

            if ($this->calendar->nonWorkingStatus($employee, $date) === null) {
                $dates[] = $date->toDateString();
            }
        }

        return $dates;
    }
}
