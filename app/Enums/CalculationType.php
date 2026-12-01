<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum CalculationType: string
{
    use HasOptions;

    case Fixed = 'fixed';
    case PercentageOfBasic = 'percentage_of_basic';
}
