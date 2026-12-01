<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'employee_id', 'type', 'application_id', 'amount', 'installment_amount', 'recovered_amount', 'status',
    'disbursed_on', 'recovery_start_period', 'remarks', 'approved_by',
])]
class SalaryAdvance extends Model
{
    use Auditable;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SETTLED = 'settled';

    public const STATUS_CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'installment_amount' => 'integer',
            'recovered_amount' => 'integer',
            'disbursed_on' => 'date',
        ];
    }

    public function outstanding(): int
    {
        return max(0, $this->amount - $this->recovered_amount);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return HasMany<SalaryAdvanceRecovery, $this>
     */
    public function recoveries(): HasMany
    {
        return $this->hasMany(SalaryAdvanceRecovery::class);
    }
}
