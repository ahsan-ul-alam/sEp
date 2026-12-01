<?php

namespace App\Services;

use App\Enums\CalculationType;
use App\Enums\EmploymentChangeType;
use App\Models\Employee;
use App\Models\EmployeeSalaryStructure;
use App\Models\SalaryComponent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Effective-dated salary structures. A revision never edits an existing structure; it creates a new one.
 */
class SalaryStructureService
{
    /**
     * @param  array<int, array{salary_component_id: int, calculation_type: string, amount: int, percentage_bps: int, is_recurring?: bool, applies_to_period?: string|null}>  $components
     */
    public function create(
        Employee $employee,
        string $effectiveFrom,
        int $basicSalary,
        array $components,
        User $actor,
        string $revisionType = 'revision',
        ?string $remarks = null,
        ?int $applicationId = null,
    ): EmployeeSalaryStructure {
        if ($employee->user_id === $actor->id) {
            throw ValidationException::withMessages(['basic_salary' => __('You cannot change your own salary structure.')]);
        }

        if ($basicSalary <= 0) {
            throw ValidationException::withMessages(['basic_salary' => __('Basic salary must be greater than zero.')]);
        }

        if ($employee->salaryStructures()->whereDate('effective_from', $effectiveFrom)->exists()) {
            throw ValidationException::withMessages(['effective_from' => __('A salary structure already exists for this effective date. Choose a different date.')]);
        }

        return DB::transaction(function () use ($employee, $effectiveFrom, $basicSalary, $components, $actor, $revisionType, $remarks, $applicationId): EmployeeSalaryStructure {
            $previous = $employee->salaryStructures()->whereDate('effective_from', '<', $effectiveFrom)->orderByDesc('effective_from')->first();

            $structure = $employee->salaryStructures()->create([
                'effective_from' => $effectiveFrom,
                'basic_salary' => $basicSalary,
                'revision_type' => $previous ? $revisionType : 'initial',
                'remarks' => $remarks,
                'application_id' => $applicationId,
                'created_by' => $actor->id,
            ]);

            $validComponents = SalaryComponent::query()->whereIn('id', array_column($components, 'salary_component_id'))->pluck('id')->all();

            foreach ($components as $component) {
                if (! in_array((int) $component['salary_component_id'], $validComponents, true)) {
                    continue;
                }

                $structure->components()->create([
                    'salary_component_id' => $component['salary_component_id'],
                    'calculation_type' => CalculationType::from($component['calculation_type']),
                    'amount' => max(0, (int) $component['amount']),
                    'percentage_bps' => max(0, (int) $component['percentage_bps']),
                    'is_recurring' => $component['is_recurring'] ?? true,
                    'applies_to_period' => ($component['is_recurring'] ?? true) ? null : ($component['applies_to_period'] ?? null),
                ]);
            }

            $employee->histories()->create([
                'change_type' => EmploymentChangeType::SalaryRevision,
                'old_values' => $previous ? ['basic_salary' => money($previous->basic_salary)] : null,
                'new_values' => ['basic_salary' => money($basicSalary)],
                'effective_date' => $effectiveFrom,
                'remarks' => $remarks,
                'application_id' => $applicationId,
                'created_by' => $actor->id,
            ]);

            return $structure;
        });
    }

    /**
     * Structure effective on a date.
     */
    public function effectiveOn(Employee $employee, string $date): ?EmployeeSalaryStructure
    {
        return $employee->salaryStructures()
            ->with('components.component')
            ->whereDate('effective_from', '<=', $date)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }
}
