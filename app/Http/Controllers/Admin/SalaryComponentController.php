<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CalculationType;
use App\Enums\ComponentType;
use App\Http\Controllers\Controller;
use App\Models\SalaryComponent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SalaryComponentController extends Controller
{
    public function index(): View
    {
        return view('admin.salary-components.index', [
            'components' => SalaryComponent::query()->orderBy('type')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        SalaryComponent::query()->create($this->validated($request) + ['is_system' => false]);

        return $this->respond($request, __('Salary component created.'), route('salary-components.index'));
    }

    public function update(Request $request, SalaryComponent $salaryComponent): JsonResponse|RedirectResponse
    {
        $salaryComponent->update($this->validated($request, $salaryComponent));

        return $this->respond($request, __('Salary component updated. Approved payroll snapshots are not affected.'), route('salary-components.index'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?SalaryComponent $component = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:40', 'alpha_dash', Rule::notIn(['BASIC', 'ADJ', 'OVERTIME', 'ABSENCE', 'UNPAID_LEAVE', 'LATE', 'ADVANCE', 'LOAN']), Rule::unique('salary_components', 'code')->ignore($component?->id)],
            'type' => ['required', Rule::enum(ComponentType::class)],
            'calculation_type' => ['required', Rule::enum(CalculationType::class)],
        ]) + [
            'is_recurring' => $request->boolean('is_recurring'),
            'is_prorated' => $request->boolean('is_prorated'),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
