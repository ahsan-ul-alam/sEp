<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Designation;
use App\Services\ForceDeleteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DesignationController extends Controller
{
    public function index(): View
    {
        return view('admin.designations.index', [
            'designations' => Designation::query()->with('department')->withCount('employees')->orderBy('name')->get(),
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Designation::query()->create($this->validated($request));

        return $this->respond($request, __('Designation created.'), route('designations.index'));
    }

    public function update(Request $request, Designation $designation): JsonResponse|RedirectResponse
    {
        $designation->update($this->validated($request, $designation));

        return $this->respond($request, __('Designation updated.'), route('designations.index'));
    }

    public function destroy(Request $request, Designation $designation): JsonResponse|RedirectResponse
    {
        if ($request->user()->isSuperAdmin()) {
            app(ForceDeleteService::class)->delete($designation, $request->user());

            return $this->respond($request, __('Designation deleted.'), route('designations.index'));
        }

        if ($designation->employees()->exists()) {
            throw ValidationException::withMessages(['designation' => __('Designations assigned to employees cannot be deleted.')]);
        }

        $designation->delete();

        return $this->respond($request, __('Designation deleted.'), route('designations.index'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Designation $designation = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('designations')->where('department_id', $request->input('department_id'))->ignore($designation?->id)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'grade' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]) + ['is_active' => $request->boolean('is_active', true)];
    }
}
