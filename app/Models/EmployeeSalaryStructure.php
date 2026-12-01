<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Effective-dated salary structure. Each revision creates a new structure; old ones are never changed.
 */
#[Fillable(['employee_id', 'effective_from', 'basic_salary', 'revision_type', 'remarks', 'application_id', 'created_by'])]
class EmployeeSalaryStructure extends Model
{
    use Auditable;

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'basic_salary' => 'integer',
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
     * @return HasMany<EmployeeSalaryComponent, $this>
     */
    public function components(): HasMany
    {
        return $this->hasMany(EmployeeSalaryComponent::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
