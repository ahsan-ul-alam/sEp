<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum CustomFieldType: string
{
    use HasOptions;

    case Text = 'text';
    case Textarea = 'textarea';
    case Number = 'number';
    case Date = 'date';
    case Select = 'select';
    case File = 'file';
}
