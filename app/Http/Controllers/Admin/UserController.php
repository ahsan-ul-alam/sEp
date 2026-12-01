<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\UserAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(private UserAccountService $accounts) {}

    public function index(Request $request): View
    {
        $users = User::query()
            ->with(['roles', 'employee'])
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($s) => $s->where('name', 'like', '%'.$request->string('search').'%')->orWhere('email', 'like', '%'.$request->string('search').'%')))
            ->when($request->filled('role'), fn ($q) => $q->whereHas('roles', fn ($r) => $r->whereKey($request->integer('role'))))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('admin.users.index', ['users' => $users, 'roles' => Role::query()->orderBy('name')->pluck('name', 'id')]);
    }

    public function edit(User $user): View
    {
        return view('admin.users.edit', [
            'user' => $user->load(['roles', 'managedDepartments', 'employee']),
            'roles' => Role::query()->orderBy('name')->get(),
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function update(Request $request, User $user, AuditLogService $audit): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'roles' => ['nullable', 'array'],
            'roles.*' => ['integer', Rule::exists('roles', 'id')],
            'managed_departments' => ['nullable', 'array'],
            'managed_departments.*' => ['integer', Rule::exists('departments', 'id')],
        ]);

        $this->accounts->syncRoles($user, array_map('intval', $data['roles'] ?? []), $request->user());

        $before = $user->managedDepartments()->pluck('departments.id')->sort()->values()->all();
        $user->managedDepartments()->sync($data['managed_departments'] ?? []);
        $after = $user->managedDepartments()->pluck('departments.id')->sort()->values()->all();

        if ($before !== $after) {
            $audit->log('user.managed_departments_changed', $user, ['departments' => $before], ['departments' => $after]);
        }

        return $this->respond($request, __('User access updated.'), route('users.edit', $user));
    }

    public function status(Request $request, User $user): JsonResponse|RedirectResponse
    {
        if ($user->is_active) {
            $this->accounts->deactivate($user, $request->user());
            $message = __('Account deactivated and all sessions ended.');
        } else {
            $this->accounts->activate($user);
            $message = __('Account activated.');
        }

        return $this->respond($request, $message, route('users.edit', $user));
    }

    public function resetPassword(Request $request, User $user): JsonResponse|RedirectResponse
    {
        abort_if($user->id === $request->user()->id, 422, __('Use Change Password for your own account.'));

        session()->flash('temporary_password', $this->accounts->resetToTemporaryPassword($user));

        return $this->respond($request, __('Temporary password generated.'), route('users.edit', $user));
    }
}
