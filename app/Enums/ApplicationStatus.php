<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ApplicationStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case ReturnedForRevision = 'returned_for_revision';
    case Cancelled = 'cancelled';
    case Completed = 'completed';

    /**
     * Statuses in which reviewers may still act on the application.
     *
     * @return array<int, self>
     */
    public static function open(): array
    {
        return [self::Submitted, self::UnderReview, self::PendingApproval];
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Approved, self::Rejected, self::Cancelled, self::Completed], true);
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Submitted, self::UnderReview => 'blue',
            self::PendingApproval => 'amber',
            self::Approved, self::Completed => 'green',
            self::Rejected => 'red',
            self::ReturnedForRevision => 'orange',
            self::Cancelled => 'gray',
        };
    }
}
