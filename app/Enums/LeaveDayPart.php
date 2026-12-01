<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum LeaveDayPart: string
{
    use HasOptions;

    case Full = 'full';
    case FirstHalf = 'first_half';
    case SecondHalf = 'second_half';

    public function isHalf(): bool
    {
        return $this !== self::Full;
    }
}
