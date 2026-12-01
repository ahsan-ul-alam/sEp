<?php

namespace Database\Factories;

use App\Models\LeaveType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeaveType>
 */
class LeaveTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Test Leave '.fake()->unique()->numberBetween(1, 99999),
            'code' => strtoupper(fake()->unique()->bothify('LT??##')),
            'annual_entitlement' => 10,
            'is_paid' => true,
            'allow_half_day' => true,
            'requires_manager_approval' => false,
            'is_active' => true,
        ];
    }
}
