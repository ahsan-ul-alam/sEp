<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\EmploymentType;
use Database\Factories\LeaveTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'name', 'code', 'annual_entitlement', 'is_paid', 'carry_forward_enabled', 'max_carry_forward', 'requires_document',
    'document_required_after_days', 'min_notice_days', 'allow_half_day', 'allow_negative_balance',
    'requires_manager_approval', 'applicable_employment_types', 'applicable_gender', 'is_active',
])]
class LeaveType extends Model
{
    /** @use HasFactory<LeaveTypeFactory> */
    use Auditable, HasFactory;

    protected function casts(): array
    {
        return [
            'annual_entitlement' => 'decimal:1',
            'max_carry_forward' => 'decimal:1',
            'document_required_after_days' => 'decimal:1',
            'is_paid' => 'boolean',
            'carry_forward_enabled' => 'boolean',
            'requires_document' => 'boolean',
            'allow_half_day' => 'boolean',
            'allow_negative_balance' => 'boolean',
            'requires_manager_approval' => 'boolean',
            'applicable_employment_types' => 'array',
            'is_active' => 'boolean',
            'min_notice_days' => 'integer',
        ];
    }

    /**
     * Whether this leave type applies to the given employee's category.
     */
    public function appliesTo(Employee $employee): bool
    {
        $types = $this->applicable_employment_types ?? [];

        if ($types !== [] && ! in_array($employee->employment_type instanceof EmploymentType ? $employee->employment_type->value : $employee->employment_type, $types, true)) {
            return false;
        }

        if ($this->applicable_gender && $employee->gender && strcasecmp($this->applicable_gender, $employee->gender) !== 0) {
            return false;
        }

        return true;
    }
}
