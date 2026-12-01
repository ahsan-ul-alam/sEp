<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum NoticeType: string
{
    use HasOptions;

    case General = 'general';
    case Holiday = 'holiday';
    case PolicyUpdate = 'policy_update';
    case Meeting = 'meeting';
    case Salary = 'salary';
    case Emergency = 'emergency';
}
