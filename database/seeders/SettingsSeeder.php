<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Services\SettingsService;
use Illuminate\Database\Seeder;

/**
 * Writes default company settings that are not yet stored. Never overwrites existing values.
 */
class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('hr.defaults') as $key => $value) {
            Setting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }

        app(SettingsService::class)->flush();
    }
}
