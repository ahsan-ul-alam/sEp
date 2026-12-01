<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PayrollPeriodStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Calculated = 'calculated';
    case UnderReview = 'under_review';
    case Approved = 'approved';
    case Paid = 'paid';
    case Closed = 'closed';

    /**
     * Whether payroll figures may still be (re)calculated or adjusted.
     */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Calculated, self::UnderReview], true);
    }

    /**
     * Whether salary payments may be recorded against this period.
     */
    public function acceptsPayments(): bool
    {
        return in_array($this, [self::Approved, self::Paid], true);
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Calculated => 'blue',
            self::UnderReview => 'amber',
            self::Approved => 'purple',
            self::Paid => 'green',
            self::Closed => 'gray',
        };
    }
}
