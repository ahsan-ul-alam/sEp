<?php

namespace Database\Factories;

use App\Models\Office;
use App\Models\OfficeNetwork;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OfficeNetwork>
 */
class OfficeNetworkFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'office_id' => Office::factory(),
            'name' => 'Office ISP',
            'cidr' => '203.0.113.10/32',
            'ip_version' => 4,
            'is_active' => true,
        ];
    }
}
