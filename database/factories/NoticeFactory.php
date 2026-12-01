<?php

namespace Database\Factories;

use App\Enums\NoticePriority;
use App\Enums\NoticeStatus;
use App\Enums\NoticeType;
use App\Models\Notice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Notice>
 */
class NoticeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'body' => fake()->paragraph(),
            'type' => NoticeType::General,
            'priority' => NoticePriority::Normal,
            'status' => NoticeStatus::Published,
            'publish_at' => now()->subHour(),
            'target_all' => true,
        ];
    }
}
