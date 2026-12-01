<?php

namespace Database\Factories;

use App\Enums\CalculationType;
use App\Enums\ComponentType;
use App\Models\SalaryComponent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalaryComponent>
 */
class SalaryComponentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Component '.fake()->unique()->numberBetween(1, 99999),
            'code' => 'C'.fake()->unique()->numerify('#####'),
            'type' => ComponentType::Earning,
            'calculation_type' => CalculationType::Fixed,
            'is_recurring' => true,
            'is_prorated' => true,
            'is_active' => true,
        ];
    }
}
