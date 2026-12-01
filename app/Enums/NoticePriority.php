<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum NoticePriority: string
{
    use HasOptions;

    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
    case Urgent = 'urgent';

    public function color(): string
    {
        return match ($this) {
            self::Low => 'gray',
            self::Normal => 'blue',
            self::High => 'amber',
            self::Urgent => 'red',
        };
    }
}
