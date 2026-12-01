<?php

namespace Database\Factories;

use App\Models\Office;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Office>
 */
class OfficeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->city().' Office',
            'code' => strtoupper(fake()->unique()->bothify('OF-???##')),
            'address' => fake()->address(),
            'is_active' => true,
        ];
    }
}
