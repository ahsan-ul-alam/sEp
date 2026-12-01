<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\Permissions;
use Illuminate\Database\Seeder;

/**
 * Idempotent: creates missing permissions/roles. Existing custom role assignments are preserved,
 * except Super Admin which always receives every permission.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Permissions::all() as $slug => $definition) {
            Permission::query()->updateOrCreate(['slug' => $slug], $definition);
        }

        $permissionIds = Permission::query()->pluck('id', 'slug');

        foreach (Permissions::defaultRoles() as $slug => $definition) {
            $role = Role::query()->firstOrCreate(['slug' => $slug], [
                'name' => $definition['name'],
                'description' => $definition['description'],
                'is_system' => true,
            ]);

            if ($role->wasRecentlyCreated || $slug === Permissions::SUPER_ADMIN) {
                $role->permissions()->syncWithoutDetaching(
                    collect($definition['permissions'])->map(fn (string $p) => $permissionIds[$p])->all(),
                );
            }
        }
    }
}
