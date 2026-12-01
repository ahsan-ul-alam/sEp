<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\ForceDeleteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function index(): View
    {
        return view('admin.departments.index', [
            'departments' => Department::query()->withCount('employees')->with('managers')->orderBy('name')->get(),
            'users' => User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, AuditLogService $audit): JsonResponse|RedirectResponse
    {
        $data = $this->validated($request);
        $department = Department::query()->create($data);
        $this->syncManagers($department, $request, $audit);

        return $this->respond($request, __('Department created.'), route('departments.index'));
    }

    public function update(Request $request, Department $department, AuditLogService $audit): JsonResponse|RedirectResponse
    {
        $department->update($this->validated($request, $department));
        $this->syncManagers($department, $request, $audit);

        return $this->respond($request, __('Department updated.'), route('departments.index'));
    }

    public function destroy(Request $request, Department $department): JsonResponse|RedirectResponse
    {
        if ($request->user()->isSuperAdmin()) {
            app(ForceDeleteService::class)->delete($department, $request->user());

            return $this->respond($request, __('Department deleted; its employees are now unassigned.'), route('departments.index'));
        }

        if ($department->employees()->exists()) {
            throw ValidationException::withMessages(['department' => __('Departments with employees cannot be deleted. Deactivate it instead.')]);
        }

        $department->delete();

        return $this->respond($request, __('Department deleted.'), route('departments.index'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Department $department = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:30', 'alpha_dash', Rule::unique('departments', 'code')->ignore($department?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'managers' => ['nullable', 'array'],
            'managers.*' => ['integer', Rule::exists('users', 'id')],
        ]);

        unset($data['managers']);

        return ['is_active' => $request->boolean('is_active', true)] + $data;
    }

    private function syncManagers(Department $department, Request $request, AuditLogService $audit): void
    {
        $before = $department->managers()->pluck('users.id')->sort()->values()->all();
        $department->managers()->sync($request->input('managers', []));
        $after = $department->managers()->pluck('users.id')->sort()->values()->all();

        if ($before !== $after) {
            $audit->log('department.managers_changed', $department, ['managers' => $before], ['managers' => $after]);
        }
    }
}
