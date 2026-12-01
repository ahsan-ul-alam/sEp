<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum NoticeStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Published = 'published';
    case Expired = 'expired';
}
