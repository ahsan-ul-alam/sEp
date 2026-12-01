<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum EmploymentStatus: string
{
    use HasOptions;

    case Active = 'active';
    case OnLeave = 'on_leave';
    case Suspended = 'suspended';
    case Resigned = 'resigned';
    case Terminated = 'terminated';
    case Inactive = 'inactive';

    /**
     * Whether an employee with this status may record attendance.
     */
    public function canRecordAttendance(): bool
    {
        return in_array($this, [self::Active, self::OnLeave], true);
    }

    /**
     * Whether employees with this status are counted in payroll and attendance reconciliation.
     */
    public function isEmployed(): bool
    {
        return in_array($this, [self::Active, self::OnLeave, self::Suspended], true);
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'green',
            self::OnLeave => 'blue',
            self::Suspended => 'amber',
            self::Resigned, self::Inactive => 'gray',
            self::Terminated => 'red',
        };
    }
}
