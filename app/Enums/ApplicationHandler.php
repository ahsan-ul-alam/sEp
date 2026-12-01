<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Identifies the business behaviour attached to an application type once it is finally approved.
 */
enum ApplicationHandler: string
{
    use HasOptions;

    case General = 'general';
    case Leave = 'leave';
    case AttendanceCorrection = 'attendance_correction';
    case RemoteWork = 'remote_work';
    case OutsideDuty = 'outside_duty';
    case Overtime = 'overtime';
    case SalaryAdvance = 'salary_advance';
    case Promotion = 'promotion';
    case SalaryIncrement = 'salary_increment';
    case ShiftChange = 'shift_change';
    case Resignation = 'resignation';

    /**
     * Handlers whose submission happens through a dedicated screen instead of the generic form.
     */
    public function hasDedicatedForm(): bool
    {
        return in_array($this, [self::Leave, self::AttendanceCorrection], true);
    }

    /**
     * Handlers that require a separate, authorised execution step after approval.
     */
    public function requiresExecution(): bool
    {
        return in_array($this, [self::Promotion, self::SalaryIncrement, self::ShiftChange, self::Resignation], true);
    }
}
