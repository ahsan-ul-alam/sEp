<?php

namespace App\Models;

use App\Enums\CalculationType;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_salary_structure_id', 'salary_component_id', 'calculation_type', 'amount', 'percentage_bps', 'is_recurring', 'applies_to_period'])]
class EmployeeSalaryComponent extends Model
{
    protected function casts(): array
    {
        return [
            'calculation_type' => CalculationType::class,
            'amount' => 'integer',
            'percentage_bps' => 'integer',
            'is_recurring' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<SalaryComponent, $this>
     */
    public function component(): BelongsTo
    {
        return $this->belongsTo(SalaryComponent::class, 'salary_component_id');
    }

    /**
     * @return BelongsTo<EmployeeSalaryStructure, $this>
     */
    public function structure(): BelongsTo
    {
        return $this->belongsTo(EmployeeSalaryStructure::class, 'employee_salary_structure_id');
    }

    /**
     * Full monthly amount before proration.
     */
    public function monthlyAmount(int $basicSalary): int
    {
        return $this->calculation_type === CalculationType::PercentageOfBasic
            ? Money::percentage($basicSalary, $this->percentage_bps)
            : $this->amount;
    }

    public function describe(): string
    {
        return $this->calculation_type === CalculationType::PercentageOfBasic
            ? Money::bpsToPercent($this->percentage_bps).'% '.__('of basic')
            : money($this->amount);
    }
}
