<?php

namespace Database\Factories;

use App\Enums\HolidayType;
use App\Models\Holiday;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Holiday>
 */
class HolidayFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $date = now()->addDays(10)->toDateString();

        return [
            'name' => 'Holiday',
            'start_date' => $date,
            'end_date' => $date,
            'type' => HolidayType::Public,
        ];
    }
}
