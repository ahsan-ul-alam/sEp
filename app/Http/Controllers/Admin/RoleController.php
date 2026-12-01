<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Services\AuditLogService;
use App\Services\ForceDeleteService;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function __construct(private AuditLogService $audit) {}

    public function index(): View
    {
        return view('admin.roles.index', ['roles' => Role::query()->withCount(['users', 'permissions'])->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return view('admin.roles.form', ['role' => new Role, 'permissions' => Permission::query()->orderBy('group')->orderBy('name')->get()->groupBy('group'), 'assigned' => []]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $data = $this->validated($request);
        $role = Role::query()->create(['name' => $data['name'], 'slug' => Str::slug($data['name']), 'description' => $data['description'] ?? null, 'is_system' => false]);
        $this->syncPermissions($role, $data['permissions'] ?? []);

        return $this->respond($request, __('Role created.'), route('roles.index'));
    }

    public function edit(Role $role): View
    {
        return view('admin.roles.form', [
            'role' => $role,
            'permissions' => Permission::query()->orderBy('group')->orderBy('name')->get()->groupBy('group'),
            'assigned' => $role->permissions()->pluck('permissions.id')->all(),
        ]);
    }

    public function update(Request $request, Role $role): JsonResponse|RedirectResponse
    {
        $data = $this->validated($request, $role);
        $role->update(['name' => $data['name'], 'description' => $data['description'] ?? null]);

        if ($role->slug !== Permissions::SUPER_ADMIN) {
            $this->syncPermissions($role, $data['permissions'] ?? []);
        }

        return $this->respond($request, __('Role updated.'), route('roles.index'));
    }

    public function destroy(Request $request, Role $role): JsonResponse|RedirectResponse
    {
        if ($request->user()->isSuperAdmin()) {
            app(ForceDeleteService::class)->delete($role, $request->user());

            return $this->respond($request, __('Role deleted.'), route('roles.index'));
        }

        if ($role->is_system || $role->users()->exists()) {
            throw ValidationException::withMessages(['role' => __('System roles and roles assigned to users cannot be deleted.')]);
        }

        $role->delete();

        return $this->respond($request, __('Role deleted.'), route('roles.index'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['integer', Rule::exists('permissions', 'id')],
        ]);
    }

    /**
     * @param  array<int, int|string>  $permissionIds
     */
    private function syncPermissions(Role $role, array $permissionIds): void
    {
        $before = $role->permissions()->pluck('slug')->sort()->values()->all();
        $role->permissions()->sync(array_map('intval', $permissionIds));
        $after = $role->permissions()->pluck('slug')->sort()->values()->all();

        if ($before !== $after) {
            $this->audit->log('role.permissions_changed', $role, ['permissions' => $before], ['permissions' => $after]);
        }
    }
}
