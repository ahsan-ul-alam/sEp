<?php

namespace App\Models;

use App\Enums\EmploymentChangeType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'change_type', 'old_values', 'new_values', 'effective_date', 'remarks', 'application_id', 'created_by'])]
class EmploymentHistory extends Model
{
    protected function casts(): array
    {
        return [
            'change_type' => EmploymentChangeType::class,
            'old_values' => 'array',
            'new_values' => 'array',
            'effective_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
