<?php

namespace App\Models;

use App\Enums\GymStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Gym extends Model
{
    public const DEFAULT_SETTINGS = [
        'primary_color' => '#ff6b00',
        'secondary_color' => '#111111',
        'tagline' => null,
        'opening_hours' => [
            'monday' => ['open' => '06:00', 'close' => '22:00', 'closed' => false],
            'tuesday' => ['open' => '06:00', 'close' => '22:00', 'closed' => false],
            'wednesday' => ['open' => '06:00', 'close' => '22:00', 'closed' => false],
            'thursday' => ['open' => '06:00', 'close' => '22:00', 'closed' => false],
            'friday' => ['open' => '06:00', 'close' => '22:00', 'closed' => false],
            'saturday' => ['open' => '07:00', 'close' => '20:00', 'closed' => false],
            'sunday' => ['open' => '08:00', 'close' => '12:00', 'closed' => true],
        ],
        'facilities' => [],
        'social' => [
            'website' => null, 'instagram' => null, 'facebook' => null, 'youtube' => null, 'whatsapp' => null,
        ],
        'attendance' => [
            'member_self_checkin' => true, // members may check in from the portal / mobile app
            'qr_checkin' => true,          // members may check in by scanning the gym's QR in the app
            'checkin_hours_only' => false, // app check-ins only while the gym is open (opening hours)
        ],
        // Attendance streak rules (see StreakService).
        'streak' => [
            'grace_days' => 1,           // rest days allowed between two visits without breaking the streak
            'skip_closed_days' => true,   // days the gym is closed (opening hours) never break a streak
            'milestones' => [7, 14, 30, 60, 100],
        ],
        // Weight tracking: how often members are asked for a weigh-in (see WeightTrackingService).
        'progress' => [
            'weigh_in_every_days' => 15,
        ],
    ];

    /** Dashboard theme colours (Fitnix black + electric orange): primary accent and navigation background. */
    public const DASHBOARD_THEME_DEFAULTS = ['primary' => '#ff6b00', 'secondary' => '#0d0d0d'];

    /** Dashboards whose colours a gym can change. */
    public const DASHBOARD_AREAS = ['admin' => 'Admin dashboard', 'member' => 'Member dashboard'];

    // owner_id, slug, join_token, register_token, checkin_token, city_id and status are set by services only.
    protected $fillable = ['name', 'phone', 'email', 'address', 'map_url', 'city', 'logo_path', 'description'];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'is_active' => 'boolean',
            'status' => GymStatus::class,
            'status_changed_at' => 'datetime',
            'monthly_fee' => 'decimal:2',
            'trial_months' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Referral partner who onboarded the gym. */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** The managed city (the `city` text column mirrors its name for display). */
    public function cityRecord(): BelongsTo
    {
        return $this->belongsTo(City::class, 'city_id');
    }

    public function locality(): BelongsTo
    {
        return $this->belongsTo(Locality::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class)->withoutGlobalScopes([Scopes\GymScope::class]);
    }

    public function plans(): HasMany
    {
        return $this->hasMany(MembershipPlan::class)->withoutGlobalScopes([Scopes\GymScope::class]);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(GymPhoto::class)->withoutGlobalScopes([Scopes\GymScope::class])->orderBy('sort_order');
    }

    public function saasInvoices(): HasMany
    {
        return $this->hasMany(SaasInvoice::class);
    }

    /**
     * How complete the public profile is (shown to members choosing a gym), and what is missing.
     *
     * @return array{percent: int, missing: list<string>}
     */
    public function profileCompleteness(): array
    {
        $checks = [
            'Logo' => (bool) $this->logo_path,
            'Banner image' => (bool) $this->banner_path,
            'Description' => filled($this->description),
            'Phone' => filled($this->phone),
            'Address' => filled($this->address),
            'Google Maps link' => filled($this->map_url),
            'Locality' => (bool) $this->locality_id,
            'Opening hours' => ! empty($this->settings['opening_hours'] ?? null),
            'Gym photos' => $this->photos()->exists(),
            'A public membership plan' => $this->plans()->where('is_active', true)->where('is_public', true)->exists(),
        ];

        return [
            'percent' => (int) round(count(array_filter($checks)) / count($checks) * 100),
            'missing' => array_keys(array_filter($checks, fn (bool $done) => ! $done)),
        ];
    }

    // ---- Settings -------------------------------------------------------

    public function setting(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->allSettings(), $key, $default);
    }

    public function allSettings(): array
    {
        return array_replace_recursive(self::DEFAULT_SETTINGS, $this->settings ?? []);
    }

    /**
     * Streak rules with defaults. Read directly (not via allSettings) so a custom milestone
     * list replaces the default list instead of being merged into it index by index.
     *
     * @return array{grace_days:int, skip_closed_days:bool, milestones:list<int>}
     */
    public function streakRules(): array
    {
        $defaults = self::DEFAULT_SETTINGS['streak'];
        $custom = $this->settings['streak'] ?? [];
        $milestones = collect($custom['milestones'] ?? $defaults['milestones'])->map(fn ($m) => (int) $m)->filter(fn ($m) => $m > 0)->unique()->sort()->values()->all();

        return [
            'grace_days' => max(0, min(7, (int) ($custom['grace_days'] ?? $defaults['grace_days']))),
            'skip_closed_days' => (bool) ($custom['skip_closed_days'] ?? $defaults['skip_closed_days']),
            'milestones' => $milestones,
        ];
    }

    /** Days between weigh-in reminders for members (7, 15 or 30). */
    /** Whether the gym is open on that day of the week (opening hours). */
    public function isOpenOn(Carbon $date): bool
    {
        $day = $this->allSettings()['opening_hours'][strtolower($date->format('l'))] ?? null;

        return ! ($day['closed'] ?? false);
    }

    public function weighInEveryDays(): int
    {
        $days = (int) ($this->settings['progress']['weigh_in_every_days'] ?? self::DEFAULT_SETTINGS['progress']['weigh_in_every_days']);

        return in_array($days, [7, 15, 30], true) ? $days : 15;
    }

    public function allowsSelfCheckIn(): bool
    {
        return (bool) ($this->settings['attendance']['member_self_checkin'] ?? self::DEFAULT_SETTINGS['attendance']['member_self_checkin']);
    }

    /** Members may check in by scanning the gym's QR code in the mobile app. */
    public function allowsQrCheckIn(): bool
    {
        return (bool) ($this->settings['attendance']['qr_checkin'] ?? self::DEFAULT_SETTINGS['attendance']['qr_checkin']);
    }

    /** App check-ins are refused outside opening hours. */
    public function limitsCheckInToOpeningHours(): bool
    {
        return (bool) ($this->settings['attendance']['checkin_hours_only'] ?? self::DEFAULT_SETTINGS['attendance']['checkin_hours_only']);
    }

    /** Whether the gym is open at that moment, from its opening hours (a closing time before opening runs past midnight). */
    public function isOpenAt(Carbon $moment): bool
    {
        $hours = $this->allSettings()['opening_hours'];
        $time = $moment->format('H:i');
        $today = $hours[strtolower($moment->format('l'))] ?? null;
        $yesterday = $hours[strtolower($moment->copy()->subDay()->format('l'))] ?? null;

        $within = function (?array $day, bool $afterMidnight) use ($time): bool {
            if (! $day || ! empty($day['closed'])) {
                return false;
            }
            $open = $day['open'] ?? null;
            $close = $day['close'] ?? null;
            if (! $open || ! $close) {
                return ! $afterMidnight;
            }
            if ($close > $open) {
                return ! $afterMidnight && $time >= $open && $time < $close;
            }

            return $afterMidnight ? $time < $close : $time >= $open;
        };

        return $within($today, false) || $within($yesterday, true);
    }

    /** Lower-case weekday names the gym is closed on, from opening hours. */
    public function closedWeekdays(): array
    {
        return collect($this->setting('opening_hours', []))->filter(fn ($h) => ! empty($h['closed']))->keys()->all();
    }

    public function primaryColor(): string
    {
        return $this->safeColor($this->setting('primary_color'), '#ff6b00');
    }

    public function secondaryColor(): string
    {
        return $this->safeColor($this->setting('secondary_color'), '#111111');
    }

    /**
     * The colours a gym picked for one of its dashboards ('admin' panel or 'member' app), falling back to
     * the Fitnix theme. `custom` is false while the gym uses the default theme.
     *
     * @return array{primary: string, secondary: string, custom: bool}
     */
    public function dashboardColors(string $area): array
    {
        $chosen = $this->settings['dashboard_theme'][$area] ?? [];
        $primary = $this->safeColor($chosen['primary'] ?? null, self::DASHBOARD_THEME_DEFAULTS['primary']);
        $secondary = $this->safeColor($chosen['secondary'] ?? null, self::DASHBOARD_THEME_DEFAULTS['secondary']);

        return [
            'primary' => $primary,
            'secondary' => $secondary,
            'custom' => strcasecmp($primary, self::DASHBOARD_THEME_DEFAULTS['primary']) !== 0
                || strcasecmp($secondary, self::DASHBOARD_THEME_DEFAULTS['secondary']) !== 0,
        ];
    }

    protected function safeColor(?string $value, string $fallback): string
    {
        // Only allow hex colours: values are injected into inline CSS on the public page.
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : $fallback;
    }

    // ---- URLs -----------------------------------------------------------

    public function publicUrl(): string
    {
        return route('gym.public', $this->slug);
    }

    /** The gym's own Google Maps link, or a Google Maps search for its name and address. */
    public function directionsUrl(): string
    {
        return $this->map_url ?: 'https://www.google.com/maps/search/?api=1&query='
            .rawurlencode(collect([$this->name, $this->address, $this->locality?->name, $this->city])->filter()->unique()->implode(', '));
    }

    public function joinUrl(): string
    {
        return route('gym.join', $this->join_token);
    }

    /** Self-registration form that creates a member (encoded in the attendance-desk QR). */
    public function registerUrl(): string
    {
        return route('gym.register', $this->register_token);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    public function bannerUrl(): ?string
    {
        return $this->banner_path ? Storage::disk('public')->url($this->banner_path) : null;
    }

    public function initials(): string
    {
        return Str::of($this->name)->explode(' ')->filter()->take(2)->map(fn ($w) => Str::upper(Str::substr($w, 0, 1)))->implode('');
    }

    // ---- Fitnix plan -----------------------------------------------------
    // monthly_fee / trial_months set by the super admin for this gym; null follows the platform defaults.

    /** The flat monthly fee this gym pays (its own, else the platform default), or null when billed per active member. */
    public function monthlyFee(): ?float
    {
        if ($this->monthly_fee !== null) {
            return (float) $this->monthly_fee;
        }

        $default = PlatformSetting::get('default_monthly_fee');

        return $default === null || $default === '' ? null : (float) $default;
    }

    public function hasFlatFee(): bool
    {
        return $this->monthlyFee() !== null;
    }

    /** Free trial months from registration: the gym's own, else the platform default. */
    public function trialMonths(): int
    {
        return $this->trial_months ?? (int) PlatformSetting::get('default_trial_months', 0);
    }

    /** True when the super admin gave this gym its own fee or trial instead of the platform defaults. */
    public function hasCustomPlan(): bool
    {
        return $this->monthly_fee !== null || $this->trial_months !== null;
    }

    /** Last day of the free trial (counted from registration), or null without a trial. */
    public function trialEndsOn(): ?Carbon
    {
        $months = $this->trialMonths();

        return $months > 0
            ? $this->created_at->copy()->startOfDay()->addMonthsNoOverflow($months)->subDay()
            : null;
    }

    /** First day Fitnix bills this gym: the day after the trial, or the registration date. */
    public function paidPlanStartsOn(): Carbon
    {
        return $this->trialEndsOn()?->copy()->addDay() ?? $this->created_at->copy()->startOfDay();
    }

    public function isOnTrial(?Carbon $date = null): bool
    {
        $trialEnd = $this->trialEndsOn();

        return $trialEnd !== null && ($date ?? Carbon::today())->lte($trialEnd);
    }

    // ---- Status ---------------------------------------------------------

    public function isOperational(): bool
    {
        return $this->status === GymStatus::Active;
    }

    public function scopeOperational($query)
    {
        return $query->where('status', GymStatus::Active->value);
    }

    // ---- Identifiers ----------------------------------------------------

    public static function generateUniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'gym';
        $base = Str::limit($base, 50, '');
        $reserved = config('gymai.reserved_slugs', []);
        $slug = $base;
        $i = 2;

        while (in_array($slug, $reserved, true)
            || static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    public static function generateJoinToken(): string
    {
        do {
            // 40 chars of URL-safe randomness (~238 bits) — unguessable.
            $token = Str::random(40);
        } while (static::where('join_token', $token)->exists());

        return $token;
    }

    /** Separate secret for the desk self-registration QR, so the public join link cannot create members. */
    public static function generateRegisterToken(): string
    {
        do {
            $token = Str::random(40);
        } while (static::where('register_token', $token)->exists());

        return $token;
    }

    /** Secret for the check-in QR that members scan at the gym. */
    public static function generateCheckinToken(): string
    {
        do {
            $token = Str::random(40);
        } while (static::where('checkin_token', $token)->exists());

        return $token;
    }
}
