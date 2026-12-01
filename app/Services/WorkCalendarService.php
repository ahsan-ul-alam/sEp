<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Shift;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Answers "is this date a working day for this employee?" using shifts, weekly offs and holidays.
 */
class WorkCalendarService
{
    /**
     * @var array<string, Collection<int, Holiday>>
     */
    private array $holidayCache = [];

    public function __construct(
        private ShiftResolutionService $shifts,
        private SettingsService $settings,
    ) {}

    public function holidayOn(?int $officeId, CarbonInterface $date): ?Holiday
    {
        $year = $date->year;
        $key = ($officeId ?? 0).'|'.$year;

        $this->holidayCache[$key] ??= Holiday::query()
            ->forOffice($officeId)
            ->overlapping(CarbonImmutable::create($year, 1, 1), CarbonImmutable::create($year, 12, 31))
            ->get();

        $day = $date->toDateString();

        return $this->holidayCache[$key]->first(
            fn (Holiday $h) => $h->start_date->toDateString() <= $day && $h->end_date->toDateString() >= $day,
        );
    }

    public function isWeeklyOff(?Shift $shift, CarbonInterface $date): bool
    {
        if ($shift) {
            return $shift->isWeeklyOff($date->dayOfWeek);
        }

        return in_array($date->dayOfWeek, array_map('intval', (array) $this->settings->get('office.weekly_holidays', [])), true);
    }

    /**
     * Non-working status for the date, or null when it is a scheduled working day.
     */
    public function nonWorkingStatus(Employee $employee, CarbonInterface $date): ?AttendanceStatus
    {
        if ($this->holidayOn($employee->office_id, $date)) {
            return AttendanceStatus::PublicHoliday;
        }

        if ($this->isWeeklyOff($this->shifts->resolve($employee, $date), $date)) {
            return AttendanceStatus::WeeklyHoliday;
        }

        return null;
    }

    /**
     * Count working days for the employee in the inclusive range.
     */
    public function workingDays(Employee $employee, CarbonInterface $start, CarbonInterface $end): int
    {
        $count = 0;

        foreach (CarbonPeriod::create($start->toDateString(), $end->toDateString()) as $date) {
            if ($this->nonWorkingStatus($employee, CarbonImmutable::instance($date)) === null) {
                $count++;
            }
        }

        return $count;
    }
}
