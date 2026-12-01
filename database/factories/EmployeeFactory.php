<?php

namespace Database\Factories;

use App\Enums\EmploymentStatus;
use App\Enums\EmploymentType;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Office;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_code' => 'EMP-'.fake()->unique()->numerify('#####'),
            'full_name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('01#########'),
            'department_id' => Department::factory(),
            'office_id' => Office::factory(),
            'employment_type' => EmploymentType::Permanent,
            'joining_date' => now()->subYears(2)->toDateString(),
            'probation_months' => 0,
            'status' => EmploymentStatus::Active,
        ];
    }

    /**
     * Attach a login account with the Employee role.
     */
    public function withUser(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => User::factory()->state(['email' => $attributes['email'], 'name' => $attributes['full_name']]),
        ])->afterCreating(function (Employee $employee): void {
            $role = Role::query()->where('slug', 'employee')->first();

            if ($role) {
                $employee->user->roles()->syncWithoutDetaching([$role->id]);
            }
        });
    }
}
