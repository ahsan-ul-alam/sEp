<?php

namespace Database\Factories;

use App\Enums\ApplicationHandler;
use App\Models\ApplicationType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ApplicationType>
 */
class ApplicationTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Custom Request '.fake()->unique()->numberBetween(1, 99999),
            'code' => 'custom_'.fake()->unique()->numerify('#####'),
            'handler' => ApplicationHandler::General,
            'requires_manager_approval' => false,
            'is_active' => true,
        ];
    }
}
