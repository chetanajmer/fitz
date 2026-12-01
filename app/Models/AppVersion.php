<?php

namespace App\Models;

use Database\Factories\AppVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

/**
 * Update and maintenance settings of one mobile app on one platform (GET /api/v1/app/version).
 * Not tenant scoped: these are platform-wide, edited by the Super Admin.
 */
class AppVersion extends Model
{
    /** @use HasFactory<AppVersionFactory> */
    use HasFactory;

    public const APPS = ['member' => 'Fitnix (member app)', 'admin' => 'Fitnix Admin'];

    public const PLATFORMS = ['android' => 'Android', 'ios' => 'iOS'];

    /** Package names the apps may send instead of `app`. */
    public const PACKAGES = [
        'in.fitnix.admin' => 'admin',
        'in.fitnix.app' => 'member',
        'com.gymai.member' => 'member',
    ];

    public const CACHE_MINUTES = 10;

    protected $fillable = [
        'latest_version', 'latest_build', 'min_supported_version', 'min_supported_build', 'force_update',
        'store_url', 'release_notes', 'maintenance_enabled', 'maintenance_message',
    ];

    protected function casts(): array
    {
        return [
            'latest_build' => 'integer',
            'min_supported_build' => 'integer',
            'force_update' => 'boolean',
            'maintenance_enabled' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (AppVersion $row) => Cache::forget(self::cacheKey($row->app, $row->platform)));
        static::deleted(fn (AppVersion $row) => Cache::forget(self::cacheKey($row->app, $row->platform)));
    }

    public static function cacheKey(string $app, string $platform): string
    {
        return "app_version:{$app}:{$platform}";
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
