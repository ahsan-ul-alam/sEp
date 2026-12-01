<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum HolidayType: string
{
    use HasOptions;

    case Public = 'public';
    case Religious = 'religious';
    case Company = 'company';
    case Optional = 'optional';
}
