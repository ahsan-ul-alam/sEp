<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum EmploymentChangeType: string
{
    use HasOptions;

    case Joined = 'joined';
    case DepartmentTransfer = 'department_transfer';
    case DesignationChange = 'designation_change';
    case Promotion = 'promotion';
    case OfficeTransfer = 'office_transfer';
    case StatusChange = 'status_change';
    case SalaryRevision = 'salary_revision';
    case Confirmation = 'confirmation';
}
