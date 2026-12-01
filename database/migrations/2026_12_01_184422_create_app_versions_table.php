<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Update and maintenance settings per mobile app (member "Fitnix", staff "Fitnix Admin") and platform,
 * served by GET /api/v1/app/version.
 *
 * The member rows copy the values the endpoint served from platform_settings until now, so the live
 * member app behaves exactly the same after deploy. Only the Android store link changes: the old default
 * pointed to com.gymai.member, the published app is in.fitnix.app.
 */
return new class extends Migration
{
    /** The values platform_settings fell back to (PlatformSetting::DEFAULTS at the time of this migration). */
    protected const LEGACY_DEFAULTS = [
        'android_latest_version' => '1.0.0',
        'android_min_version' => '1.0.0',
        'android_release_notes' => null,
        'ios_latest_version' => '1.0.0',
        'ios_min_version' => '1.0.0',
        'ios_store_url' => null,
        'ios_release_notes' => null,
        'app_maintenance_mode' => '0',
        'app_maintenance_message' => null,
    ];

    public function up(): void
    {
        Schema::create('app_versions', function (Blueprint $table) {
            $table->id();
            $table->string('app', 20); // member | admin
            $table->string('platform', 20); // android | ios
            $table->string('latest_version', 20);
            $table->unsignedInteger('latest_build')->nullable(); // Android versionCode, yyMMddHH
            $table->string('min_supported_version', 20);
            $table->unsignedInteger('min_supported_build')->nullable();
            $table->boolean('force_update')->default(false);
            $table->string('store_url')->nullable();
            $table->text('release_notes')->nullable();
            $table->boolean('maintenance_enabled')->default(false);
            $table->string('maintenance_message')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['app', 'platform']);
        });

        $legacy = $this->legacySettings();
        $now = now();

        $rows = [];
        foreach (['android', 'ios'] as $platform) {
            $rows[] = [
                'app' => 'member',
                'platform' => $platform,
                'latest_version' => (string) $legacy["{$platform}_latest_version"],
                'min_supported_version' => (string) $legacy["{$platform}_min_version"],
                'store_url' => $platform === 'android' ? 'https://play.google.com/store/apps/details?id=in.fitnix.app' : $legacy['ios_store_url'],
                'release_notes' => $legacy["{$platform}_release_notes"],
                'maintenance_enabled' => $legacy['app_maintenance_mode'] === '1',
                'maintenance_message' => $legacy['app_maintenance_message'],
            ];
        }

        $rows[] = ['app' => 'admin', 'platform' => 'android', 'latest_version' => '1.0.0', 'min_supported_version' => '1.0.0', 'store_url' => 'https://play.google.com/store/apps/details?id=in.fitnix.admin', 'release_notes' => null, 'maintenance_enabled' => false, 'maintenance_message' => null];
        $rows[] = ['app' => 'admin', 'platform' => 'ios', 'latest_version' => '1.0.0', 'min_supported_version' => '1.0.0', 'store_url' => null, 'release_notes' => null, 'maintenance_enabled' => false, 'maintenance_message' => null];

        DB::table('app_versions')->insert(array_map(fn (array $row) => $row + [
            'latest_build' => null,
            'min_supported_build' => null,
            'force_update' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ], $rows));
    }

    public function down(): void
    {
        Schema::dropIfExists('app_versions');
    }

    /** @return array<string, ?string> today's member app values: stored settings over the defaults */
    protected function legacySettings(): array
    {
        $stored = Schema::hasTable('platform_settings')
            ? DB::table('platform_settings')->whereIn('key', array_keys(self::LEGACY_DEFAULTS))->pluck('value', 'key')->all()
            : [];

        return array_merge(self::LEGACY_DEFAULTS, array_filter($stored, fn ($value) => $value !== null));
    }
};
