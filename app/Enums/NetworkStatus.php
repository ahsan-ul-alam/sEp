<?php

namespace App\Enums;

enum NetworkStatus: string
{
    case Authorized = 'authorized';
    case Unauthorized = 'unauthorized';
    case Unverifiable = 'unverifiable';

    public function label(): string
    {
        return match ($this) {
            self::Authorized => __('Authorized Office Network'),
            self::Unauthorized => __('Unauthorized Network'),
            self::Unverifiable => __('Unable to Verify Network'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Authorized => 'green',
            self::Unauthorized => 'red',
            self::Unverifiable => 'amber',
        };
    }
}
