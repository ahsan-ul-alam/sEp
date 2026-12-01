<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum CorrectionType: string
{
    use HasOptions;

    case ForgotSignIn = 'forgot_sign_in';
    case ForgotSignOut = 'forgot_sign_out';
    case IncorrectTime = 'incorrect_time';
    case NetworkIssue = 'network_issue';
    case OutsideDuty = 'outside_duty';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::ForgotSignIn => __('Forgot Sign In'),
            self::ForgotSignOut => __('Forgot Sign Out'),
            self::IncorrectTime => __('Incorrect Attendance Time'),
            self::NetworkIssue => __('Office Network Issue'),
            self::OutsideDuty => __('Official Outside Duty'),
            self::Other => __('Other Reasons'),
        };
    }
}
