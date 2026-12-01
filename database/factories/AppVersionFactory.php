<?php

namespace Database\Factories;

use App\Models\AppVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AppVersion>
 */
class AppVersionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'app' => 'member',
            'platform' => 'android',
            'latest_version' => '1.0.0',
            'latest_build' => null,
            'min_supported_version' => '1.0.0',
            'min_supported_build' => null,
            'force_update' => false,
            'store_url' => 'https://play.google.com/store/apps/details?id=in.fitnix.app',
            'release_notes' => null,
            'maintenance_enabled' => false,
            'maintenance_message' => null,
        ];
    }
}
