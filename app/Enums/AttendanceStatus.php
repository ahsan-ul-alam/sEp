<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum AttendanceStatus: string
{
    use HasOptions;

    case Present = 'present';
    case Late = 'late';
    case Absent = 'absent';
    case HalfDay = 'half_day';
    case OnLeave = 'on_leave';
    case WeeklyHoliday = 'weekly_holiday';
    case PublicHoliday = 'public_holiday';
    case Incomplete = 'incomplete';

    /**
     * Statuses that count as the employee having attended.
     *
     * @return array<int, self>
     */
    public static function attended(): array
    {
        return [self::Present, self::Late, self::HalfDay, self::Incomplete];
    }

    public function color(): string
    {
        return match ($this) {
            self::Present => 'green',
            self::Late => 'amber',
            self::Absent => 'red',
            self::HalfDay => 'orange',
            self::OnLeave => 'blue',
            self::WeeklyHoliday, self::PublicHoliday => 'gray',
            self::Incomplete => 'purple',
        };
    }
}
