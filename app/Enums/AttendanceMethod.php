<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum AttendanceMethod: string
{
    use HasOptions;

    case OfficeNetwork = 'office_network';
    case RemoteException = 'remote_exception';
    case Manual = 'manual';
    case Correction = 'correction';
    case System = 'system';
}
