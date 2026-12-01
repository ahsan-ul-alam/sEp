<?php

namespace App\Models;

use App\Enums\ComponentType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['payroll_id', 'salary_component_id', 'code', 'name', 'type', 'source', 'amount', 'reason', 'meta', 'created_by'])]
class PayrollItem extends Model
{
    public const SOURCE_STRUCTURE = 'structure';

    public const SOURCE_ATTENDANCE = 'attendance';

    public const SOURCE_OVERTIME = 'overtime';

    public const SOURCE_ADVANCE = 'advance';

    public const SOURCE_ADJUSTMENT = 'adjustment';

    protected function casts(): array
    {
        return [
            'type' => ComponentType::class,
            'amount' => 'integer',
            'meta' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Payroll, $this>
     */
    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
