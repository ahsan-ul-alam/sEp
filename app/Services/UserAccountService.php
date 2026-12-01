<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserAccountService
{
    public function __construct(private AuditLogService $audit) {}

    public function generateTemporaryPassword(): string
    {
        return Str::password(12, symbols: false);
    }

    public function deactivate(User $user, User $actor): void
    {
        if ($user->id === $actor->id) {
            throw ValidationException::withMessages(['user' => __('You cannot deactivate your own account.')]);
        }

        $user->forceFill(['is_active' => false, 'remember_token' => Str::random(60)])->save();
        $this->invalidateSessions($user);
        $this->audit->log('user.deactivated', $user, ['is_active' => true], ['is_active' => false]);
    }

    public function activate(User $user): void
    {
        $user->forceFill(['is_active' => true])->save();
        $this->audit->log('user.activated', $user, ['is_active' => false], ['is_active' => true]);
    }

    /**
     * Issue a new temporary password that must be changed at next login.
     */
    public function resetToTemporaryPassword(User $user): string
    {
        $password = $this->generateTemporaryPassword();

        $user->forceFill([
            'password' => Hash::make($password),
            'must_change_password' => true,
            'remember_token' => Str::random(60),
        ])->save();

        $this->invalidateSessions($user);
        $this->audit->log('user.password_reset_by_admin', $user);

        return $password;
    }

    /**
     * @param  array<int, int>  $roleIds
     */
    public function syncRoles(User $user, array $roleIds, User $actor): void
    {
        $before = $user->roles()->pluck('slug')->sort()->values()->all();
        $superAdminId = Role::query()->where('slug', 'super-admin')->value('id');

        if ($user->id === $actor->id && in_array($superAdminId, $user->roles()->pluck('roles.id')->all(), true) && ! in_array($superAdminId, $roleIds, true)) {
            throw ValidationException::withMessages(['roles' => __('You cannot remove the Super Admin role from yourself.')]);
        }

        if (! $actor->isSuperAdmin() && in_array($superAdminId, $roleIds, true) && ! in_array('super-admin', $before, true)) {
            throw ValidationException::withMessages(['roles' => __('Only a Super Admin can grant the Super Admin role.')]);
        }

        $user->roles()->sync($roleIds);
        $user->flushAuthorizationCache();
        $after = $user->roles()->pluck('slug')->sort()->values()->all();

        if ($before !== $after) {
            $this->audit->log('user.roles_changed', $user, ['roles' => $before], ['roles' => $after]);
        }
    }

    public function invalidateSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }
}
