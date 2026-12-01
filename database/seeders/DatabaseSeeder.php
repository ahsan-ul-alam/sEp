<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Production-safe initial configuration. Creates no users, employees, payroll or office networks.
 * Create the first Super Admin with: php artisan app:create-super-admin
 * Optional demo data: php artisan db:seed --class=DemoSeeder
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            SettingsSeeder::class,
            LeaveTypeSeeder::class,
            ApplicationTypeSeeder::class,
            SalaryComponentSeeder::class,
            ShiftSeeder::class,
        ]);
    }
}
