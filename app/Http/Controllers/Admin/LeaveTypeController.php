<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EmploymentType;
use App\Http\Controllers\Controller;
use App\Models\LeaveType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LeaveTypeController extends Controller
{
    public function index(): View
    {
        return view('admin.leave-types.index', [
            'types' => LeaveType::query()->orderBy('name')->get(),
            'employmentTypes' => EmploymentType::options(),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        LeaveType::query()->create($this->validated($request));

        return $this->respond($request, __('Leave type created.'), route('leave-types.index'));
    }

    public function update(Request $request, LeaveType $leaveType): JsonResponse|RedirectResponse
    {
        $leaveType->update($this->validated($request, $leaveType));

        return $this->respond($request, __('Leave type updated. Existing balances are not changed retroactively.'), route('leave-types.index'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?LeaveType $type = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:30', 'alpha_dash', Rule::unique('leave_types', 'code')->ignore($type?->id)],
            'annual_entitlement' => ['required', 'numeric', 'min:0', 'max:366', 'multiple_of:0.5'],
            'max_carry_forward' => ['nullable', 'numeric', 'min:0', 'max:366', 'multiple_of:0.5'],
            'document_required_after_days' => ['nullable', 'numeric', 'min:0', 'max:366'],
            'min_notice_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'applicable_employment_types' => ['nullable', 'array'],
            'applicable_employment_types.*' => [Rule::enum(EmploymentType::class)],
            'applicable_gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
        ]);

        return array_merge($data, [
            'max_carry_forward' => $data['max_carry_forward'] ?? 0,
            'min_notice_days' => (int) ($data['min_notice_days'] ?? 0),
            'applicable_employment_types' => $data['applicable_employment_types'] ?? null,
            'is_paid' => $request->boolean('is_paid'),
            'carry_forward_enabled' => $request->boolean('carry_forward_enabled'),
            'requires_document' => $request->boolean('requires_document'),
            'allow_half_day' => $request->boolean('allow_half_day'),
            'allow_negative_balance' => $request->boolean('allow_negative_balance'),
            'requires_manager_approval' => $request->boolean('requires_manager_approval'),
            'is_active' => $request->boolean('is_active'),
        ]);
    }
}
