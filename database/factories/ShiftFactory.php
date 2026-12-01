<?php

namespace Database\Factories;

use App\Models\Shift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shift>
 */
class ShiftFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Day Shift',
            'start_time' => '09:00',
            'end_time' => '18:00',
            'grace_minutes' => 15,
            'expected_minutes' => 540,
            'break_minutes' => 60,
            'min_work_minutes' => 420,
            'half_day_minutes' => 240,
            'overtime_threshold_minutes' => 30,
            'weekly_off_days' => [5, 6],
            'is_overnight' => false,
            'is_default' => false,
            'is_active' => true,
        ];
    }

    public function overnight(): static
    {
        return $this->state(fn () => [
            'name' => 'Night Shift',
            'start_time' => '22:00',
            'end_time' => '06:00',
            'expected_minutes' => 480,
            'is_overnight' => true,
            'weekly_off_days' => [],
        ]);
    }
}
