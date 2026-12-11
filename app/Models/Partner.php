<?php

namespace App\Models;

use Database\Factories\PartnerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Referral partner who onboards gyms through a registration link and manages their free trial and monthly fee
 * within the limits set by the super admin. Not tenant-scoped: read by the platform and partner panels only.
 */
class Partner extends Model
{
    /** @use HasFactory<PartnerFactory> */
    use HasFactory;

    public const DEFAULT_COMMISSION_PERCENT = 30;

    protected $fillable = ['name', 'commission_percent', 'max_trial_months', 'min_monthly_fee', 'notes'];

    protected function casts(): array
    {
        return [
            'commission_percent' => 'decimal:2',
            'max_trial_months' => 'integer',
            'min_monthly_fee' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function gyms(): HasMany
    {
        return $this->hasMany(Gym::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public static function findActiveByCode(?string $code): ?self
    {
        $code = Str::upper(trim((string) $code));

        return $code === '' ? null : static::active()->where('code', $code)->first();
    }

    public static function generateCode(): string
    {
        do {
            $code = Str::upper(Str::random(8));
        } while (! preg_match('/^[A-Z0-9]{8}$/', $code) || static::where('code', $code)->exists());

        return $code;
    }

    /** Gym registration link that credits new gyms to this partner. */
    public function referralUrl(): string
    {
        return route('register.gym', ['ref' => $this->code]);
    }

    public function commissionOn(float $amount): float
    {
        return round($amount * (float) $this->commission_percent / 100, 2);
    }
}
