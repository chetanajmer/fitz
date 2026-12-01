<?php

namespace App\Services;

use App\Models\AppVersion;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Tells a mobile app (member "Fitnix" or staff "Fitnix Admin") whether it should update.
 *  - version below the minimum            → force_update (the app blocks until updated)
 *  - version below the latest             → update_available (optional prompt)
 *  - "force update" switched on + behind  → force_update
 * Builds (Android versionCode) only count when the app sends one and the versions are equal.
 *
 * A broken or missing settings row must never lock users out: it falls back to the old
 * platform_settings values (member app) or to "no update, no maintenance".
 */
class AppVersionService
{
    public const PLATFORMS = ['android', 'ios'];

    /** Which app is asking: `app` if valid, else the package name, else the member app (what the live member app sends). */
    public function resolveApp(?string $app, ?string $package): string
    {
        if ($app !== null && array_key_exists($app, AppVersion::APPS)) {
            return $app;
        }

        return AppVersion::PACKAGES[strtolower(trim((string) $package))] ?? 'member';
    }

    /**
     * @return array{platform:string, current_version:string, latest_version:string, min_supported_version:string, update_available:bool, force_update:bool, store_url:?string, release_notes:?string, maintenance:array{enabled:bool, message:?string}, min_version:string, app:string, current_build:?int, latest_build:?int, min_supported_build:?int}
     */
    public function check(string $app, string $platform, string $currentVersion, ?int $currentBuild = null): array
    {
        $settings = $this->settings($app, $platform) ?? $this->safeSettings($currentVersion);

        $updateAvailable = $this->isBelow($currentVersion, $currentBuild, $settings['latest_version'], $settings['latest_build']);
        $belowMinimum = $this->isBelow($currentVersion, $currentBuild, $settings['min_supported_version'], $settings['min_supported_build']);

        // The first nine keys are what the endpoint always returned; keep their names, types and order.
        return [
            'platform' => $platform,
            'current_version' => $currentVersion,
            'latest_version' => $settings['latest_version'],
            'min_supported_version' => $settings['min_supported_version'],
            'update_available' => $updateAvailable,
            'force_update' => ($settings['force_update'] && $updateAvailable) || $belowMinimum,
            'store_url' => $settings['store_url'],
            'release_notes' => $settings['release_notes'],
            'maintenance' => [
                'enabled' => $settings['maintenance_enabled'],
                'message' => $settings['maintenance_message'],
            ],
            'min_version' => $settings['min_supported_version'],
            'app' => $app,
            'current_build' => $currentBuild,
            'latest_build' => $settings['latest_build'],
            'min_supported_build' => $settings['min_supported_build'],
        ];
    }

    /** True when version (and build, only if both sides have one and the versions are equal) is lower than the target. */
    public function isBelow(string $version, ?int $build, string $targetVersion, ?int $targetBuild): bool
    {
        $comparison = version_compare($version, $targetVersion);

        if ($comparison !== 0) {
            return $comparison < 0;
        }

        return $build !== null && $targetBuild !== null && $build < $targetBuild;
    }

    /** @return array<string, mixed>|null the app's settings, or null when nothing usable is stored */
    protected function settings(string $app, string $platform): ?array
    {
        try {
            $row = Cache::remember(AppVersion::cacheKey($app, $platform), now()->addMinutes(AppVersion::CACHE_MINUTES), fn () => AppVersion::where('app', $app)
                ->where('platform', $platform)
                ->first()
                ?->only(['latest_version', 'latest_build', 'min_supported_version', 'min_supported_build', 'force_update', 'store_url', 'release_notes', 'maintenance_enabled', 'maintenance_message']));

            if ($row) {
                return $row;
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $app === 'member' ? $this->legacySettings($platform) : null;
    }

    /** What the member app was served before the app_versions table existed. */
    protected function legacySettings(string $platform): ?array
    {
        try {
            return [
                'latest_version' => (string) PlatformSetting::get("{$platform}_latest_version", '1.0.0'),
                'latest_build' => null,
                'min_supported_version' => (string) PlatformSetting::get("{$platform}_min_version", '1.0.0'),
                'min_supported_build' => null,
                'force_update' => false,
                'store_url' => PlatformSetting::get("{$platform}_store_url"),
                'release_notes' => PlatformSetting::get("{$platform}_release_notes"),
                'maintenance_enabled' => PlatformSetting::get('app_maintenance_mode', '0') === '1',
                'maintenance_message' => PlatformSetting::get('app_maintenance_message'),
            ];
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** No update, no maintenance: the app keeps working. */
    protected function safeSettings(string $currentVersion): array
    {
        return [
            'latest_version' => $currentVersion,
            'latest_build' => null,
            'min_supported_version' => $currentVersion,
            'min_supported_build' => null,
            'force_update' => false,
            'store_url' => null,
            'release_notes' => null,
            'maintenance_enabled' => false,
            'maintenance_message' => null,
        ];
    }
}
