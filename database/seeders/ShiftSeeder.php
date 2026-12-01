<?php

namespace Database\Seeders;

use App\Models\Shift;
use Illuminate\Database\Seeder;

class ShiftSeeder extends Seeder
{
    public function run(): void
    {
        if (Shift::query()->where('is_default', true)->exists()) {
            return;
        }

        Shift::query()->create([
            'name' => 'General Shift',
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
            'is_default' => true,
            'is_active' => true,
        ]);
    }
}
