<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CalculationType;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\SalaryComponent;
use App\Services\SalaryStructureService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class EmployeeSalaryController extends Controller
{
    public function store(Request $request, Employee $employee, SalaryStructureService $structures): JsonResponse|RedirectResponse
    {
        Gate::authorize('viewSalary', $employee);

        $data = $request->validate([
            'effective_from' => ['required', 'date'],
            'basic_salary' => ['required', 'decimal:0,2', 'gt:0', 'max:99999999'],
            'revision_type' => ['nullable', Rule::in(['increment', 'promotion', 'adjustment', 'initial'])],
            'remarks' => ['required', 'string', 'max:1000'],
            'components' => ['nullable', 'array'],
            'components.*.salary_component_id' => ['required', 'integer', Rule::exists('salary_components', 'id')],
            'components.*.enabled' => ['nullable', 'boolean'],
            'components.*.calculation_type' => ['required', Rule::enum(CalculationType::class)],
            'components.*.value' => ['nullable', 'decimal:0,2', 'min:0', 'max:99999999'],
            'components.*.applies_to_period' => ['nullable', 'date_format:Y-m'],
        ]);

        $recurring = SalaryComponent::query()->pluck('is_recurring', 'id');
        $lines = [];

        foreach ($data['components'] ?? [] as $component) {
            if (empty($component['enabled']) || ($component['value'] ?? '') === '') {
                continue;
            }

            $isPercent = $component['calculation_type'] === CalculationType::PercentageOfBasic->value;
            $isRecurring = (bool) ($recurring[$component['salary_component_id']] ?? true);

            $lines[] = [
                'salary_component_id' => (int) $component['salary_component_id'],
                'calculation_type' => $component['calculation_type'],
                'amount' => $isPercent ? 0 : Money::toMinor($component['value']),
                'percentage_bps' => $isPercent ? Money::percentToBps($component['value']) : 0,
                'is_recurring' => $isRecurring,
                'applies_to_period' => $isRecurring ? null : ($component['applies_to_period'] ?? null),
            ];
        }

        $structures->create(
            $employee,
            $data['effective_from'],
            Money::toMinor($data['basic_salary']),
            $lines,
            $request->user(),
            $data['revision_type'] ?? 'revision',
            $data['remarks'],
        );

        return $this->respond($request, __('Salary structure saved.'), route('employees.show', $employee));
    }
}
