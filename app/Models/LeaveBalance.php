<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['employee_id', 'leave_type_id', 'year', 'entitled', 'carried_forward', 'adjusted', 'used', 'expired', 'carried_out'])]
class LeaveBalance extends Model
{
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'entitled' => 'decimal:1',
            'carried_forward' => 'decimal:1',
            'adjusted' => 'decimal:1',
            'used' => 'decimal:1',
            'expired' => 'decimal:1',
            'carried_out' => 'decimal:1',
        ];
    }

    /**
     * Days still available (half-day precision is exactly representable).
     */
    public function available(): float
    {
        return (float) $this->entitled + (float) $this->carried_forward + (float) $this->adjusted
            - (float) $this->used - (float) $this->expired - (float) $this->carried_out;
    }

    public function total(): float
    {
        return (float) $this->entitled + (float) $this->carried_forward + (float) $this->adjusted;
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<LeaveType, $this>
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    /**
     * @return HasMany<LeaveBalanceTransaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(LeaveBalanceTransaction::class);
    }
}
